<?php

namespace App\Services\Talent;

use App\Exceptions\ApiException;
use App\Models\Role;
use App\Models\StoredFile;
use App\Models\TalentProfile;
use App\Models\User;
use App\Services\Codes\CodeCatalog;
use App\Support\Audit;
use App\Support\L;
use App\Support\PasswordPolicy;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * UHR TALENT — «جواز الموهبة» (29a): ملف مهني يملكه صاحبه ويُبنى بمعالج تسع خطوات.
 * الخطوط الحمراء: الجنس والعمر والجنسية والصورة لا تدخل أي مطابقة؛ تاريخ الميلاد للتحقق من العمر فقط؛ الراتب المتوقع خاص.
 * مستويات الظهور: draft (خاص) · published (يظهر مجهولاً للجهات بعد موافقة «العرض») · paused.
 */
class Passport
{
    public const SECTIONS = ['personal', 'education', 'experience', 'skills', 'languages', 'courses', 'projects', 'preferences'];
    public const DEGREES = ['secondary', 'diploma', 'bachelor', 'master', 'phd', 'other'];
    public const EXP_TYPES = ['work', 'intern', 'volunteer'];
    public const LANG_LEVELS = ['basic', 'good', 'fluent', 'native'];
    public const CONTRACTS = ['full_time', 'part_time', 'seasonal', 'internship', 'remote'];
    public const SALARY_CURRENCIES = ['SYP', 'USD', 'EUR'];

    /** إعدادات المنصة بالقيم الافتراضية مفتاحاً بمفتاح (jsonb لا يحفظ الترتيب) */
    public static function cfg(): array
    {
        $d = Settings::PLATFORM_DEFAULTS['talent'];
        $s = Settings::platform('talent') ?? [];
        $out = array_merge($d, array_intersect_key($s, $d));
        $out['premium'] = array_merge($d['premium'], array_intersect_key($s['premium'] ?? [], $d['premium']));
        $out['commission'] = array_merge($d['commission'], array_intersect_key($s['commission'] ?? [], $d['commission']));
        $out['reports'] = array_merge($d['reports'], array_intersect_key($s['reports'] ?? [], $d['reports']));
        $out['match'] = array_merge($d['match'], array_intersect_key($s['match'] ?? [], $d['match']));
        $out['intro'] = array_merge($d['intro'], array_intersect_key($s['intro'] ?? [], $d['intro']));
        $out['premium']['bank'] = array_merge($d['premium']['bank'], array_intersect_key($s['premium']['bank'] ?? [], $d['premium']['bank']));
        return $out;
    }

    public static function governorates(): array
    {
        return array_map(fn ($k, $v) => ['code' => $k, 'ar' => $v[0], 'en' => $v[1]], array_keys(CodeCatalog::GOVERNORATES), CodeCatalog::GOVERNORATES);
    }

    /** إنشاء حساب عام + ملف من صفحة /talent (بلا تقديم على وظيفة) */
    public function register(array $in): User
    {
        $cfg = self::cfg();
        if (! $cfg['enabled']) throw new ApiException(L::t('التسجيل في UHR TALENT متوقف حالياً.', 'UHR TALENT sign-up is currently closed.'), 'talent_closed', 409);
        $d = Validator::make($in, [
            'name' => ['required', 'string', 'min:3', 'max:120'], 'name_en' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:160'], 'password' => ['required', 'string', 'confirmed', PasswordPolicy::rule(null)],
            'agree' => ['accepted'], 'adult' => ['accepted'],
        ], PasswordPolicy::messages(null), ['agree' => L::t('الموافقة على إنشاء الملف', 'consent to create the profile'), 'adult' => L::t('إقرار العمر', 'age confirmation')])->validate();
        $email = mb_strtolower(trim($d['email']));
        if (User::whereRaw('lower(email) = ?', [$email])->exists()) throw ApiException::field('email', L::t('هذا البريد مسجّل مسبقاً — سجّل الدخول ثم أنشئ ملفك من حسابك.', 'This email is already registered — sign in and create your profile from your account.'), 'email_taken');
        return DB::transaction(function () use ($d, $email) {
            $u = User::create(['email' => $email, 'password' => $d['password'], 'name' => trim($d['name']), 'name_en' => trim((string) ($d['name_en'] ?? '')) ?: null,
                'company_id' => null, 'locale' => app()->getLocale(), 'active' => true]);
            $u->roles()->attach(Role::where('key', 'candidate')->value('id'));
            $this->start($u);
            return $u;
        });
    }

    /** بدء الملف لحساب موجود (موافقة «إنشاء الملف» مؤرخة بنسختها) */
    public function start(User $u): TalentProfile
    {
        if ($u->portal() !== 'candidate') throw new ApiException(L::t('جواز الموهبة متاح لحسابات الباحثين عن عمل فقط.', 'The talent passport is for job-seeker accounts only.'), 'staff_account', 409);
        $p = TalentProfile::firstOrCreate(['user_id' => $u->id], ['name' => $u->name ?: $u->email, 'name_en' => $u->name_en, 'status' => 'draft',
            'consents' => ['profile' => ['at' => now()->toIso8601String(), 'version' => self::cfg()['consent_version']], 'showcase' => null, 'marketing' => null]]);
        if ($p->wasRecentlyCreated) { $p->update(['completeness' => self::completeness($p)]); Audit::record('talent.created', $p); }
        return $p;
    }

    public function forUser(User $u): ?TalentProfile { return TalentProfile::where('user_id', $u->id)->first(); }

    /** حفظ قسم من المعالج (حفظ تلقائي) — يُعاد حساب نسبة الاكتمال */
    public function save(TalentProfile $p, string $section, array $in, ?int $step = null): TalentProfile
    {
        if (! in_array($section, self::SECTIONS, true)) throw new ApiException(L::t('قسم غير معروف.', 'Unknown section.'), 'section', 422);
        $data = $this->{'validate'.Str::studly($section)}($in);
        if ($step) $data['step'] = max(1, min(9, $step));
        $p->fill($data);
        $p->completeness = self::completeness($p);
        // ملف منشور نزل تحت حد النشر يعود خاصاً حتى يكتمل
        if ($p->status === 'published' && $p->completeness < self::cfg()['publish_min']) $p->status = 'draft';
        $p->save();
        return $p->refresh();
    }

    private function validatePersonal(array $in): array
    {
        $min = (int) self::cfg()['min_age'];
        $d = Validator::make($in, [
            'name' => ['required', 'string', 'min:3', 'max:120'], 'name_en' => ['nullable', 'string', 'max:120'],
            'headline' => ['nullable', 'string', 'max:160'], 'headline_en' => ['nullable', 'string', 'max:160'], 'about' => ['nullable', 'string', 'max:1500'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[+0-9 ()-]{7,30}$/'],
            'dob' => ['nullable', 'date', 'before_or_equal:'.now()->subYears($min)->toDateString()],
            'governorate' => ['nullable', Rule::in(array_keys(CodeCatalog::GOVERNORATES))], 'city' => ['nullable', 'string', 'max:80'],
            'linkedin' => ['nullable', 'url', 'max:200'],
        ], ['dob.before_or_equal' => L::t("يجب ألا يقل العمر عن {$min} سنة.", "You must be at least {$min} years old.")])->validate();
        return array_map(fn ($v) => is_string($v) ? (trim($v) ?: null) : $v, $d) + ['name' => trim($d['name'])];
    }

    private function validateEducation(array $in): array
    {
        $d = Validator::make($in, ['education' => ['present', 'array', 'max:6'],
            'education.*.degree' => ['required', Rule::in(self::DEGREES)], 'education.*.institution' => ['required', 'string', 'max:160'],
            'education.*.major' => ['required', 'string', 'max:120'], 'education.*.year' => ['nullable', 'integer', 'between:1970,'.(now()->year + 6)],
            'education.*.grade' => ['nullable', 'string', 'max:40'], 'education.*.ongoing' => ['boolean']])->validate();
        return ['education' => array_map(fn ($e) => ['degree' => $e['degree'], 'institution' => trim($e['institution']), 'major' => trim($e['major']),
            'year' => isset($e['year']) ? (int) $e['year'] : null, 'grade' => trim((string) ($e['grade'] ?? '')) ?: null, 'ongoing' => (bool) ($e['ongoing'] ?? false)], $d['education'])];
    }

    private function validateExperience(array $in): array
    {
        $d = Validator::make($in, ['experience' => ['present', 'array', 'max:12'],
            'experience.*.type' => ['required', Rule::in(self::EXP_TYPES)], 'experience.*.org' => ['required', 'string', 'max:160'],
            'experience.*.role' => ['required', 'string', 'max:120'], 'experience.*.from' => ['nullable', 'date_format:Y-m'],
            'experience.*.to' => ['nullable', 'date_format:Y-m'], 'experience.*.current' => ['boolean'], 'experience.*.description' => ['nullable', 'string', 'max:800']])->validate();
        foreach ($d['experience'] as $i => $e) if (! empty($e['from']) && ! empty($e['to']) && $e['to'] < $e['from']) throw ApiException::field("experience.{$i}.to", L::t('تاريخ النهاية قبل البداية.', 'The end is before the start.'), 'dates');
        return ['experience' => array_map(fn ($e) => ['type' => $e['type'], 'org' => trim($e['org']), 'role' => trim($e['role']), 'from' => $e['from'] ?? null,
            'to' => ! empty($e['current']) ? null : ($e['to'] ?? null), 'current' => (bool) ($e['current'] ?? false), 'description' => trim((string) ($e['description'] ?? '')) ?: null], $d['experience'])];
    }

    private function validateSkills(array $in): array
    {
        $d = Validator::make($in, ['skills' => ['present', 'array', 'max:30'], 'skills.*.name' => ['required', 'string', 'max:60'], 'skills.*.level' => ['required', 'integer', 'between:1,3']])->validate();
        $seen = []; $out = [];
        foreach ($d['skills'] as $s) { $k = mb_strtolower(trim($s['name'])); if ($k === '' || isset($seen[$k])) continue; $seen[$k] = 1; $out[] = ['name' => trim($s['name']), 'level' => (int) $s['level']]; }
        return ['skills' => $out];
    }

    private function validateLanguages(array $in): array
    {
        $d = Validator::make($in, ['languages' => ['present', 'array', 'max:8'], 'languages.*.lang' => ['required', 'string', 'max:40'], 'languages.*.level' => ['required', Rule::in(self::LANG_LEVELS)]])->validate();
        return ['languages' => array_map(fn ($l) => ['lang' => trim($l['lang']), 'level' => $l['level']], $d['languages'])];
    }

    private function validateCourses(array $in): array
    {
        $d = Validator::make($in, ['courses' => ['present', 'array', 'max:15'], 'courses.*.title' => ['required', 'string', 'max:160'],
            'courses.*.org' => ['nullable', 'string', 'max:120'], 'courses.*.year' => ['nullable', 'integer', 'between:1970,'.now()->year]])->validate();
        return ['courses' => array_map(fn ($c) => ['title' => trim($c['title']), 'org' => trim((string) ($c['org'] ?? '')) ?: null, 'year' => isset($c['year']) ? (int) $c['year'] : null], $d['courses'])];
    }

    private function validateProjects(array $in): array
    {
        $d = Validator::make($in, ['projects' => ['present', 'array', 'max:10'], 'projects.*.title' => ['required', 'string', 'max:160'],
            'projects.*.description' => ['nullable', 'string', 'max:800'], 'projects.*.link' => ['nullable', 'url', 'max:300']])->validate();
        return ['projects' => array_map(fn ($x) => ['title' => trim($x['title']), 'description' => trim((string) ($x['description'] ?? '')) ?: null, 'link' => $x['link'] ?? null], $d['projects'])];
    }

    private function validatePreferences(array $in): array
    {
        $d = Validator::make($in, [
            'preferences' => ['required', 'array'], 'preferences.roles' => ['present', 'array', 'max:6'], 'preferences.roles.*' => ['string', 'max:80'],
            'preferences.governorates' => ['present', 'array', 'max:14'], 'preferences.governorates.*' => [Rule::in(array_keys(CodeCatalog::GOVERNORATES))],
            'preferences.relocate' => ['boolean'], 'preferences.contracts' => ['present', 'array'], 'preferences.contracts.*' => [Rule::in(self::CONTRACTS)],
            'preferences.salary' => ['nullable', 'numeric', 'min:0', 'max:1000000000'], 'preferences.currency' => ['nullable', Rule::in(self::SALARY_CURRENCIES)],
            'preferences.available_from' => ['nullable', 'date'],
        ])->validate()['preferences'];
        return ['preferences' => ['roles' => array_values(array_filter(array_map('trim', $d['roles']))), 'governorates' => array_values(array_unique($d['governorates'])),
            'relocate' => (bool) ($d['relocate'] ?? false), 'contracts' => array_values(array_unique($d['contracts'])),
            'salary' => isset($d['salary']) ? (float) $d['salary'] : null, 'currency' => $d['currency'] ?? 'USD', 'available_from' => $d['available_from'] ?? null]];
    }

    /** نسبة الاكتمال: الأقسام بأوزانها (المجموع 100) */
    public static function completeness(TalentProfile $p): int
    {
        $n = 0;
        $n += 4 * count(array_filter([$p->name, $p->phone, $p->governorate, $p->dob, $p->headline]));   // 20
        if (! empty($p->education)) $n += 20;
        if (! empty($p->experience) || ! empty($p->projects)) $n += 15;
        $n += min(15, 5 * count($p->skills ?? []));
        if (! empty($p->languages)) $n += 10;
        $pref = $p->preferences ?? [];
        if (! empty($pref['roles']) && ! empty($pref['contracts'])) $n += 10;
        if (mb_strlen((string) $p->about) >= 40) $n += 10;
        return min(100, $n);
    }

    /** الموافقات المنفصلة القابلة للسحب: العرض المجهول للجهات، والرسائل التسويقية */
    public function consents(TalentProfile $p, array $in): TalentProfile
    {
        $d = Validator::make($in, ['showcase' => ['required', 'boolean'], 'marketing' => ['required', 'boolean']])->validate();
        $c = $p->consents ?? [];
        $stamp = ['at' => now()->toIso8601String(), 'version' => self::cfg()['consent_version']];
        foreach (['showcase', 'marketing'] as $k) {
            $was = ! empty($c[$k]);
            if ($d[$k] && ! $was) $c[$k] = $stamp;
            if (! $d[$k] && $was) $c[$k] = null;
        }
        $p->consents = $c;
        if (empty($c['showcase']) && $p->status === 'published') $p->status = 'paused';   // سحب الموافقة يخفي الملف فوراً
        $p->save();
        Audit::record('talent.consents', $p, null, ['showcase' => (bool) $d['showcase'], 'marketing' => (bool) $d['marketing']]);
        return $p->refresh();
    }

    /** النشر (يظهر مجهولاً للجهات) أو الإيقاف المؤقت */
    public function publish(TalentProfile $p, bool $on): TalentProfile
    {
        if ($on) {
            $min = (int) self::cfg()['publish_min'];
            if (empty($p->consents['showcase'])) throw new ApiException(L::t('وافق أولاً على عرض ملفك للجهات دون اسمك ووسائل تواصلك.', 'First agree to show your profile to employers without your name and contacts.'), 'consent_required', 409);
            if ($p->completeness < $min) throw new ApiException(L::t("أكمل ملفك إلى {$min}% على الأقل قبل النشر (الآن {$p->completeness}%).", "Complete at least {$min}% of your profile before publishing (now {$p->completeness}%)."), 'incomplete', 409);
            if (! $p->dob) throw new ApiException(L::t('أدخل تاريخ ميلادك في البيانات الشخصية (للتحقق من العمر فقط، ولا يظهر لأحد).', 'Enter your date of birth in the personal details (age check only — never shown).'), 'dob_required', 409);
        }
        $p->update(['status' => $on ? 'published' : 'paused', 'published_at' => $on ? ($p->published_at ?? now()) : $p->published_at]);
        Audit::record($on ? 'talent.published' : 'talent.paused', $p);
        return $p->refresh();
    }

    public function photo(TalentProfile $p, UploadedFile $f): TalentProfile
    {
        Validator::make(['f' => $f], ['f' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:2048']])->validate();
        $p->update(['photo_file_id' => self::store($f, 'talent/photo', $p->user_id)]);
        return $p->refresh();
    }

    public function cv(TalentProfile $p, ?UploadedFile $f): TalentProfile
    {
        if ($f) Validator::make(['f' => $f], ['f' => ['file', 'mimes:pdf,docx', 'max:5120']])->validate();
        $p->update(['cv_file_id' => $f ? self::store($f, 'talent/cv', $p->user_id) : null]);
        return $p->refresh();
    }

    public static function store(UploadedFile $f, string $dir, ?int $userId): int
    {
        $path = $f->storeAs($dir.'/'.now()->format('Y/m'), Str::uuid().'.'.strtolower($f->getClientOriginalExtension() ?: $f->extension()), 'local');
        return StoredFile::create(['disk' => 'local', 'path' => $path, 'name' => $f->getClientOriginalName(), 'size' => $f->getSize(), 'mime' => $f->getMimeType(), 'uploaded_by' => $userId])->id;
    }

    /** حذف الملف المهني كاملاً بكلمة مرور الحساب (يبقى الحساب وطلبات التوظيف) — سجل المدفوعات يبقى لدى المنصة مجهّلاً */
    public function destroy(TalentProfile $p, User $u, string $password): void
    {
        if (! Hash::check($password, $u->password)) throw ApiException::field('password', L::t('كلمة المرور غير صحيحة.', 'Incorrect password.'), 'wrong_password');
        DB::transaction(function () use ($p) {
            $files = array_filter([$p->photo_file_id, $p->cv_file_id, ...$p->premiumRequests()->pluck('receipt_file_id')->all()]);
            Audit::record('talent.deleted', $p, ['completeness' => $p->completeness], null);
            $p->premiumRequests()->update(['receipt_file_id' => null]);
            $p->delete();
            foreach (StoredFile::whereIn('id', $files)->get() as $f) { \Illuminate\Support\Facades\Storage::disk($f->disk)->delete($f->path); $f->delete(); }
        });
    }

    /** تصدير بياناتي (قابلية النقل) */
    public static function export(TalentProfile $p): array
    {
        return ['exported_at' => now()->toIso8601String()] + collect($p->only(['name', 'name_en', 'headline', 'headline_en', 'about', 'phone', 'dob', 'governorate', 'city', 'linkedin',
            'education', 'experience', 'skills', 'languages', 'courses', 'projects', 'preferences', 'consents', 'status', 'published_at', 'premium_until']))
            ->map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v)->all()
            + ['premium_requests' => $p->premiumRequests()->get()->map(fn ($r) => ['package' => $r->package_label, 'amount' => $r->amount, 'currency' => $r->currency, 'status' => $r->status, 'at' => $r->created_at?->toIso8601String()])->all()];
    }

    /** الملف لصاحبه */
    public static function row(TalentProfile $p): array
    {
        $gov = CodeCatalog::GOVERNORATES[$p->governorate] ?? null;
        return ['id' => $p->id, 'status' => $p->status, 'step' => $p->step, 'completeness' => $p->completeness, 'publish_min' => (int) self::cfg()['publish_min'],
            'name' => $p->name, 'name_en' => $p->name_en, 'headline' => $p->headline, 'headline_en' => $p->headline_en, 'about' => $p->about, 'phone' => $p->phone,
            'dob' => $p->dob?->toDateString(), 'governorate' => $p->governorate, 'governorate_name' => $gov ? ['ar' => $gov[0], 'en' => $gov[1]] : null,
            'city' => $p->city, 'linkedin' => $p->linkedin, 'email' => $p->user?->email,
            'education' => $p->education ?? [], 'experience' => $p->experience ?? [], 'skills' => $p->skills ?? [], 'languages' => $p->languages ?? [],
            'courses' => $p->courses ?? [], 'projects' => $p->projects ?? [],
            'preferences' => ($p->preferences ?? []) + ['roles' => [], 'governorates' => [], 'relocate' => false, 'contracts' => [], 'salary' => null, 'currency' => 'USD', 'available_from' => null],
            'consents' => ['profile' => $p->consents['profile'] ?? null, 'showcase' => $p->consents['showcase'] ?? null, 'marketing' => $p->consents['marketing'] ?? null],
            'photo_file_id' => $p->photo_file_id, 'cv_file_id' => $p->cv_file_id,
            'published_at' => $p->published_at?->toIso8601String(),
            'premium' => ['active' => $p->isPremium(), 'until' => $p->premium_until?->toIso8601String()],
            'verified' => Institutes::badges($p), 'verifications' => Institutes::mine($p), 'assessments' => Windows::assessments($p),
            'updated_at' => $p->updated_at?->toIso8601String()];
    }
}
