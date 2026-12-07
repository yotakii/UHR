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
        $out['verify'] = array_merge($d['verify'], array_intersect_key($s['verify'] ?? [], $d['verify']));
        $out['premium']['bank'] = array_merge($d['premium']['bank'], array_intersect_key($s['premium']['bank'] ?? [], $d['premium']['bank']));
        return $out;
    }

    /** اقتراحات المهارات {ar, en} — الإعدادات القديمة (نصوص فقط) تُفهم: اللاتيني إنكليزي والعربي بلا ترجمة */
    public static function skillSuggestions(): array
    {
        $out = [];
        foreach (self::cfg()['skills'] ?? [] as $s) {
            $x = is_array($s) ? ['ar' => trim((string) ($s['ar'] ?? '')), 'en' => trim((string) ($s['en'] ?? ''))] : (Terms::latin($s) ? ['ar' => trim($s), 'en' => trim($s)] : ['ar' => trim($s), 'en' => '']);
            if ($x['ar'] !== '' || $x['en'] !== '') $out[] = ['ar' => $x['ar'] ?: $x['en'], 'en' => $x['en']];
        }
        return $out;
    }

    /** يمنع وسائل التواصل في نص يظهر للجهات (إن كان المنع مفعّلاً في إعداد المنصة) */
    public static function guard(?string $text, string $field): void
    {
        if (self::cfg()['intro']['block_contacts']) \App\Support\ContactGuard::check($text, $field, 'talent');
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
            'name' => ['required', 'string', 'min:2', 'max:60'], 'family_name' => ['required', 'string', 'min:2', 'max:60'], 'name_en' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:160'], 'password' => ['required', 'string', 'confirmed', PasswordPolicy::rule(null)],
            'agree' => ['accepted'], 'adult' => ['accepted'],
        ], PasswordPolicy::messages(null), ['agree' => L::t('الموافقة على إنشاء الملف', 'consent to create the profile'), 'adult' => L::t('إقرار العمر', 'age confirmation')])->validate();
        self::latin($d['name_en'] ?? null, 'name_en');
        $email = mb_strtolower(trim($d['email']));
        if (User::whereRaw('lower(email) = ?', [$email])->exists()) throw ApiException::field('email', L::t('هذا البريد مسجّل مسبقاً — سجّل الدخول ثم أنشئ ملفك من حسابك.', 'This email is already registered — sign in and create your profile from your account.'), 'email_taken');
        $after = self::safeAfter($in['after'] ?? null);
        $u = DB::transaction(function () use ($d, $email) {
            $u = User::create(['email' => $email, 'password' => $d['password'], 'name' => self::fullName($d['name'], $d['family_name']), 'name_en' => trim((string) ($d['name_en'] ?? '')) ?: null,
                'company_id' => null, 'locale' => app()->getLocale(), 'active' => true]);
            $u->roles()->attach(Role::where('key', 'candidate')->value('id'));
            $this->start($u)->update(['family_name' => self::fullName('', $d['family_name'])]);
            return $u;
        });
        if ($cfg['verify']['required']) $this->sendVerification($u, $after);
        else $u->forceFill(['email_verified_at' => now()])->save();
        return $u;
    }

    /** الاسم الكامل = الاسم + الكنية */
    public static function fullName(string $first, string $family): string
    {
        return trim(preg_replace('/\s+/u', ' ', trim($first).' '.trim($family)));
    }

    /** الاسم دون الكنية (للتعديل) — الملفات القديمة بلا كنية تعيد الاسم كاملاً */
    public static function firstName(TalentProfile $p): string
    {
        $f = trim((string) $p->family_name);
        return $f !== '' && str_ends_with($p->name, ' '.$f) ? mb_substr($p->name, 0, mb_strlen($p->name) - mb_strlen($f) - 1) : (string) $p->name;
    }

    /** المعدل نسبة مئوية 0–100 تُحفظ نصاً بلا أصفار زائدة (85.50 → 85.5) */
    public static function grade(mixed $v): ?string
    {
        if ($v === null || trim((string) $v) === '') return null;
        return rtrim(rtrim(number_format(round((float) $v, 2), 2, '.', ''), '0'), '.');
    }

    public static function gradeText(mixed $g): string
    {
        $g = trim((string) $g);
        return is_numeric($g) ? $g.'%' : $g;   // القيم القديمة النصية كما هي
    }

    /** الحقول الإنكليزية لا تقبل حروفاً عربية (ملاحظة العميل: الاسم بالإنكليزية امتلأ بالكنية العربية من الإكمال التلقائي) */
    public static function latin(?string $v, string $field): void
    {
        if ($v !== null && preg_match('/\p{Arabic}/u', $v)) {
            throw ApiException::field($field, L::t('اكتب هذا الحقل بالأحرف الإنكليزية.', 'Write this field in English letters.'), 'english_only');
        }
    }

    /** مسار داخلي آمن للعودة بعد التأكيد (مثل /my/passport?cohort=…) */
    public static function safeAfter(?string $after): ?string
    {
        $after = trim((string) $after);
        return $after !== '' && str_starts_with($after, '/') && ! str_starts_with($after, '//') && strlen($after) <= 200 && ! preg_match('/[\s\\\\]/', $after) ? $after : null;
    }

    /** رابط تأكيد البريد (لمرة واحدة، صالح ساعات الإعداد) — الحساب لا يدخل قبل فتحه */
    public function sendVerification(User $u, ?string $after = null): void
    {
        $token = Str::random(48);
        $hours = max(1, (int) self::cfg()['verify']['hours']);
        $u->forceFill(['email_verify_hash' => hash('sha256', $token), 'email_verify_expires_at' => now()->addHours($hours), 'email_verify_after' => $after ?? $u->email_verify_after])->save();
        $u->notify(new \App\Notifications\TalentVerifyEmail("/talent/verify/{$token}", $hours));
        Audit::record('talent.verify_sent', $u, null, ['hours' => $hours]);
    }

    /** فتح رابط التأكيد: يؤكد البريد ويعيد الحساب ليُسجَّل دخوله ومسار العودة */
    public function verify(string $token): array
    {
        $u = User::where('email_verify_hash', hash('sha256', $token))->first();
        if (! $u) throw new ApiException(L::t('رابط التأكيد غير صالح أو استُخدم من قبل. سجّل الدخول، أو اطلب رابطاً جديداً.', 'This confirmation link is invalid or already used. Sign in, or request a new link.'), 'verify_invalid', 410);
        if ($u->email_verify_expires_at && $u->email_verify_expires_at->isPast()) throw new ApiException(L::t('انتهت صلاحية رابط التأكيد. اطلب رابطاً جديداً.', 'The confirmation link has expired. Request a new one.'), 'verify_expired', 410, [], ['email' => $u->email]);
        $after = $u->email_verify_after;
        $u->forceFill(['email_verified_at' => now(), 'email_verify_hash' => null, 'email_verify_expires_at' => null, 'email_verify_after' => null])->save();
        Audit::record('talent.email_verified', $u);
        return [$u, $after];
    }

    /** إعادة الإرسال: رد عام دائماً (لا يكشف وجود الحساب) */
    public function resend(string $email): void
    {
        $u = User::whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->whereNotNull('email_verify_hash')->first();
        if ($u) $this->sendVerification($u);
    }

    /** حذف التسجيلات التي لم تؤكد بريدها خلال المدة (ولا طلبات توظيف لها) — أمر talent:sweep */
    public function purgeUnverified(): int
    {
        $days = max(1, (int) self::cfg()['verify']['purge_days']);
        $n = 0;
        foreach (User::whereNull('company_id')->whereNotNull('email_verify_hash')->where('created_at', '<', now()->subDays($days))->get() as $u) {
            if (\App\Models\Candidate::allCompanies()->where('user_id', $u->id)->exists()) continue;
            DB::transaction(function () use ($u) {
                if ($p = TalentProfile::where('user_id', $u->id)->first()) {
                    $files = array_filter([$p->photo_file_id, $p->cv_file_id]);
                    $p->delete();
                    foreach (StoredFile::whereIn('id', $files)->get() as $f) { \Illuminate\Support\Facades\Storage::disk($f->disk)->delete($f->path); $f->delete(); }
                }
                Audit::record('talent.unverified_purged', $u, ['email' => $u->email], null);
                $u->roles()->detach();
                $u->delete();
            });
            $n++;
        }
        return $n;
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
        $data = $this->{'validate'.Str::studly($section)}($in, $p);
        if ($step) $data['step'] = max(1, min(9, $step));
        $p->fill($data);
        CvTranslate::reviewed($p, $section);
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
            'name' => ['required', 'string', 'min:2', 'max:60'], 'family_name' => ['required', 'string', 'min:2', 'max:60'], 'name_en' => ['nullable', 'string', 'max:120'],
            'headline' => ['nullable', 'string', 'max:160'], 'headline_en' => ['nullable', 'string', 'max:160'], 'about' => ['nullable', 'string', 'max:1500'], 'about_en' => ['nullable', 'string', 'max:1500'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[+0-9 ()-]{7,30}$/'],
            'dob' => ['nullable', 'date', 'before_or_equal:'.now()->subYears($min)->toDateString()],
            'governorate' => ['nullable', Rule::in(array_keys(CodeCatalog::GOVERNORATES))], 'city' => ['nullable', 'string', 'max:80'],
            'linkedin' => ['nullable', 'url', 'max:200'],
        ], ['dob.before_or_equal' => L::t("يجب ألا يقل العمر عن {$min} سنة.", "You must be at least {$min} years old.")])->validate();
        foreach (['headline', 'headline_en'] as $k) self::guard($d[$k] ?? null, $k);   // العنوان المهني يظهر للجهات قبل القبول
        foreach (['name_en', 'headline_en', 'about_en'] as $k) self::latin($d[$k] ?? null, $k);
        return ['name' => self::fullName($d['name'], $d['family_name']), 'family_name' => self::fullName('', $d['family_name'])] + array_map(fn ($v) => is_string($v) ? (trim($v) ?: null) : $v, $d);
    }

    private function validateEducation(array $in): array
    {
        $d = Validator::make($in, ['education' => ['present', 'array', 'max:6'],
            'education.*.degree' => ['required', Rule::in(self::DEGREES)], 'education.*.institution' => ['required', 'string', 'max:160'],
            'education.*.major' => ['required', 'string', 'max:120'], 'education.*.year' => ['nullable', 'integer', 'between:1970,'.now()->year],
            'education.*.grade' => ['nullable', 'numeric', 'between:0,100'], 'education.*.ongoing' => ['boolean'],
            'education.*.major_en' => ['nullable', 'string', 'max:120'], 'education.*.institution_en' => ['nullable', 'string', 'max:160']], [
            'education.*.grade.*' => L::t('المعدل نسبة مئوية من 0 إلى 100.', 'The grade is a percentage from 0 to 100.'),
            'education.*.year.*' => L::t('سنة التخرج بين 1970 والسنة الحالية — إن كنت ما زلت تدرس فاختر «ما زلت أدرس» بدلاً منها.', 'Graduation year must be between 1970 and this year — if you are still studying, tick «Still studying» instead.'),
        ])->validate();
        foreach ($d['education'] as $i => $e) foreach (['major', 'major_en', 'institution', 'institution_en'] as $k) self::guard($e[$k] ?? null, "education.{$i}.{$k}");
        return ['education' => array_map(function ($e) {
            $major = trim($e['major']); $known = Terms::major($major);
            return ['degree' => $e['degree'], 'institution' => trim($e['institution']), 'institution_en' => trim((string) ($e['institution_en'] ?? '')) ?: (Terms::latin($e['institution']) ? trim($e['institution']) : null),
                'major' => $known[0] ?? $major, 'major_en' => trim((string) ($e['major_en'] ?? '')) ?: ($known[1] ?? (Terms::latin($major) ? $major : null)),
                'year' => isset($e['year']) ? (int) $e['year'] : null, 'grade' => self::grade($e['grade'] ?? null),
                // سنة التخرج و«ما زلت أدرس» لا يجتمعان
                'ongoing' => ! isset($e['year']) && (bool) ($e['ongoing'] ?? false)];
        }, $d['education'])];
    }

    private function validateExperience(array $in, ?TalentProfile $p = null): array
    {
        $d = Validator::make($in, ['experience' => ['present', 'array', 'max:12'],
            'experience.*.type' => ['required', Rule::in(self::EXP_TYPES)], 'experience.*.org' => ['required', 'string', 'max:160'],
            'experience.*.role' => ['required', 'string', 'max:120'], 'experience.*.from' => ['nullable', 'date_format:Y-m'],
            'experience.*.to' => ['nullable', 'date_format:Y-m'], 'experience.*.current' => ['boolean'], 'experience.*.description' => ['nullable', 'string', 'max:800'],
            'experience.*.role_en' => ['nullable', 'string', 'max:120'], 'experience.*.org_en' => ['nullable', 'string', 'max:160'], 'experience.*.description_en' => ['nullable', 'string', 'max:800'], 'experience.*.cert_file_id' => ['nullable', 'integer']])->validate();
        // شهادة الخبرة: ملف رفعه صاحب الملف نفسه فقط
        $certs = self::certs($d['experience'], 'experience', $p);
        foreach ($d['experience'] as $i => $e) foreach (['role', 'role_en', 'description', 'description_en'] as $k) self::guard($e[$k] ?? null, "experience.{$i}.{$k}");
        foreach ($d['experience'] as $i => $e) if (! empty($e['from']) && ! empty($e['to']) && $e['to'] < $e['from']) throw ApiException::field("experience.{$i}.to", L::t('تاريخ النهاية قبل البداية.', 'The end is before the start.'), 'dates');
        $en = fn ($e, $k) => trim((string) ($e["{$k}_en"] ?? '')) ?: (Terms::latin($e[$k] ?? '') ? trim((string) $e[$k]) : null);
        return ['experience' => array_map(fn ($e) => ['type' => $e['type'], 'org' => trim($e['org']), 'org_en' => $en($e, 'org'), 'role' => trim($e['role']), 'role_en' => $en($e, 'role'), 'from' => $e['from'] ?? null,
            'to' => ! empty($e['current']) ? null : ($e['to'] ?? null), 'current' => (bool) ($e['current'] ?? false), 'description' => trim((string) ($e['description'] ?? '')) ?: null,
            'description_en' => $en($e, 'description'),
            'cert_file_id' => ! empty($e['cert_file_id']) ? (int) $e['cert_file_id'] : null, 'cert_name' => ! empty($e['cert_file_id']) ? $certs[$e['cert_file_id']] : null], $d['experience'])];
    }

    private function validateSkills(array $in): array
    {
        $d = Validator::make($in, ['skills' => ['present', 'array', 'max:30'], 'skills.*.name' => ['required', 'string', 'max:60'], 'skills.*.name_en' => ['nullable', 'string', 'max:60'], 'skills.*.level' => ['required', 'integer', 'between:1,3']])->validate();
        $seen = []; $out = [];
        foreach ($d['skills'] as $i => $s) {
            self::guard($s['name'], "skills.{$i}.name"); self::guard($s['name_en'] ?? null, "skills.{$i}.name_en");
            $x = Terms::skill($s['name'], $s['name_en'] ?? null);
            $k = mb_strtolower($x['name']); if ($k === '' || isset($seen[$k])) continue; $seen[$k] = 1;
            $out[] = $x + ['level' => (int) $s['level']];
        }
        return ['skills' => $out];
    }

    private function validateLanguages(array $in): array
    {
        $d = Validator::make($in, ['languages' => ['present', 'array', 'max:8'], 'languages.*.code' => ['nullable', Rule::in(array_keys(Terms::LANGS))],
            'languages.*.lang' => ['required_without:languages.*.code', 'nullable', 'string', 'max:40'], 'languages.*.level' => ['required', Rule::in(self::LANG_LEVELS)]],
            ['languages.*.lang.required_without' => L::t('اختر اللغة أو اكتب اسمها.', 'Choose the language or type its name.')])->validate();
        $out = []; $seen = [];
        foreach ($d['languages'] as $i => $l) {
            self::guard($l['lang'] ?? null, "languages.{$i}.lang");
            $code = ($l['code'] ?? null) ?: Terms::langCode($l['lang'] ?? null);
            $name = $code ? Terms::LANGS[$code][0] : trim((string) $l['lang']);
            if (isset($seen[$code ?? $name])) continue; $seen[$code ?? $name] = 1;
            $out[] = ['code' => $code, 'lang' => $name, 'level' => $l['level']];
        }
        return ['languages' => $out];
    }

    private function validateCourses(array $in, ?TalentProfile $p = null): array
    {
        $d = Validator::make($in, ['courses' => ['present', 'array', 'max:15'], 'courses.*.title' => ['required', 'string', 'max:160'],
            'courses.*.org' => ['nullable', 'string', 'max:120'], 'courses.*.year' => ['nullable', 'integer', 'between:1970,'.now()->year], 'courses.*.title_en' => ['nullable', 'string', 'max:160'], 'courses.*.cert_file_id' => ['nullable', 'integer']])->validate();
        $certs = self::certs($d['courses'], 'courses', $p);
        foreach ($d['courses'] as $i => $c) foreach (['title', 'title_en', 'org'] as $k) self::guard($c[$k] ?? null, "courses.{$i}.{$k}");
        return ['courses' => array_map(fn ($c) => ['title' => trim($c['title']), 'title_en' => trim((string) ($c['title_en'] ?? '')) ?: (Terms::latin($c['title']) ? trim($c['title']) : null),
            'org' => trim((string) ($c['org'] ?? '')) ?: null, 'year' => isset($c['year']) ? (int) $c['year'] : null,
            'cert_file_id' => ! empty($c['cert_file_id']) ? (int) $c['cert_file_id'] : null, 'cert_name' => ! empty($c['cert_file_id']) ? $certs[$c['cert_file_id']] : null], $d['courses'])];
    }

    private function validateProjects(array $in): array
    {
        $d = Validator::make($in, ['projects' => ['present', 'array', 'max:10'], 'projects.*.title' => ['required', 'string', 'max:160'],
            'projects.*.description' => ['nullable', 'string', 'max:800'], 'projects.*.link' => ['nullable', 'url', 'max:300'],
            'projects.*.title_en' => ['nullable', 'string', 'max:160'], 'projects.*.description_en' => ['nullable', 'string', 'max:800']])->validate();
        foreach ($d['projects'] as $i => $x) foreach (['title', 'title_en', 'description', 'description_en'] as $k) self::guard($x[$k] ?? null, "projects.{$i}.{$k}");
        $en = fn ($x, $k) => trim((string) ($x["{$k}_en"] ?? '')) ?: (Terms::latin($x[$k] ?? '') ? trim((string) $x[$k]) : null);
        return ['projects' => array_map(fn ($x) => ['title' => trim($x['title']), 'title_en' => $en($x, 'title'), 'description' => trim((string) ($x['description'] ?? '')) ?: null,
            'description_en' => $en($x, 'description'), 'link' => $x['link'] ?? null], $d['projects'])];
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
        foreach ($d['roles'] as $i => $r) self::guard($r, "preferences.roles.{$i}");
        return ['preferences' => ['roles' => array_values(array_filter(array_map('trim', $d['roles']))), 'governorates' => array_values(array_unique($d['governorates'])),
            'relocate' => (bool) ($d['relocate'] ?? false), 'contracts' => array_values(array_unique($d['contracts'])),
            'salary' => isset($d['salary']) ? (float) $d['salary'] : null, 'currency' => $d['currency'] ?? 'USD', 'available_from' => $d['available_from'] ?? null]];
    }

    /** نسبة الاكتمال: الأقسام بأوزانها (المجموع 100) */
    public static function completeness(TalentProfile $p): int
    {
        return min(100, array_sum(array_column(self::parts($p), 'points')));
    }

    /** بنود نسبة الاكتمال (تُعرض لصاحب الملف: ما احتُسب وما ينقصه ورابط الخطوة) — المجموع 100 */
    public static function parts(TalentProfile $p): array
    {
        $pref = $p->preferences ?? [];
        $personal = ['name' => ['الاسم', 'Name'], 'phone' => ['الجوال', 'Mobile'], 'governorate' => ['المحافظة', 'Governorate'], 'dob' => ['تاريخ الميلاد', 'Date of birth'], 'headline' => ['العنوان المهني', 'Headline']];
        $lack = array_values(array_map(fn ($k) => ['ar' => $personal[$k][0], 'en' => $personal[$k][1]], array_filter(array_keys($personal), fn ($k) => empty($p->{$k}))));
        $skills = count($p->skills ?? []);
        $row = fn (string $key, int $step, array $label, int $points, int $max, array $hint) => ['key' => $key, 'step' => $step, 'label' => ['ar' => $label[0], 'en' => $label[1]],
            'points' => $points, 'max' => $max, 'done' => $points >= $max, 'hint' => $points >= $max ? null : ['ar' => $hint[0], 'en' => $hint[1]], 'missing' => $key === 'personal' ? $lack : []];
        return [
            $row('personal', 1, ['البيانات الشخصية', 'Personal details'], 4 * (5 - count($lack)), 20, ['4 نقاط لكل حقل: الاسم، الجوال، المحافظة، تاريخ الميلاد، العنوان المهني.', '4 points per field: name, mobile, governorate, date of birth, headline.']),
            $row('education', 2, ['التعليم', 'Education'], empty($p->education) ? 0 : 20, 20, ['أضف مؤهلاً واحداً على الأقل.', 'Add at least one qualification.']),
            $row('experience', 3, ['الخبرة أو المشاريع', 'Experience or projects'], empty($p->experience) && empty($p->projects) ? 0 : 15, 15, ['أضف خبرة أو تدريباً أو تطوعاً أو مشروعاً واحداً.', 'Add one job, internship, volunteering or project.']),
            $row('skills', 4, ['المهارات', 'Skills'], min(15, 5 * $skills), 15, [$skills ? 'أضف '.(3 - $skills).' مهارة أخرى (5 نقاط لكل مهارة حتى 3).' : 'أضف 3 مهارات (5 نقاط لكل مهارة).', $skills ? 'Add '.(3 - $skills).' more skill(s) (5 points each, up to 3).' : 'Add 3 skills (5 points each).']),
            $row('languages', 5, ['اللغات', 'Languages'], empty($p->languages) ? 0 : 10, 10, ['أضف لغة واحدة على الأقل.', 'Add at least one language.']),
            $row('preferences', 8, ['تطلعاتي', 'What I want'], ! empty($pref['roles']) && ! empty($pref['contracts']) ? 10 : 0, 10, ['حدّد الأدوار التي تبحث عنها ونوع العقد معاً.', 'Set both the roles you want and the contract type.']),
            $row('about', 1, ['النبذة', 'About me'], mb_strlen((string) $p->about) >= 40 ? 10 : 0, 10, ['اكتب نبذة عنك من 40 حرفاً على الأقل (الآن '.mb_strlen((string) $p->about).').', 'Write an about text of at least 40 characters (now '.mb_strlen((string) $p->about).').']),
        ];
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

    /** شهادات البنود (خبرة/دورة): ملفات رفعها صاحب الملف نفسه فقط → [id => name] */
    private static function certs(array $rows, string $key, ?TalentProfile $p): \Illuminate\Support\Collection
    {
        $certs = StoredFile::whereIn('id', array_filter(array_column($rows, 'cert_file_id')))->where('uploaded_by', $p?->user_id ?? 0)->pluck('name', 'id');
        foreach ($rows as $i => $r) if (! empty($r['cert_file_id']) && ! isset($certs[$r['cert_file_id']])) {
            throw ApiException::field("{$key}.{$i}.cert_file_id", L::t('ملف الشهادة غير صالح — ارفعه من جديد.', 'The certificate file is not valid — upload it again.'), 'cert_file');
        }
        return $certs;
    }

    /** شهادة خبرة لبند من الخبرات (ملاحظة العميل): يُرفع الملف أولاً ثم يُربط بالبند عند حفظ القسم */
    public function certificate(TalentProfile $p, UploadedFile $f): array
    {
        Validator::make(['file' => $f], ['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,docx', 'max:5120']])->validate();
        $id = self::store($f, 'talent/certificates', $p->user_id);
        return ['id' => $id, 'name' => $f->getClientOriginalName()];
    }

    public static function store(UploadedFile $f, string $dir, ?int $userId): int
    {
        $path = $f->storeAs($dir.'/'.now()->format('Y/m'), Str::uuid().'.'.strtolower($f->getClientOriginalExtension() ?: $f->extension()), 'local');
        return StoredFile::create(['disk' => 'local', 'path' => $path, 'name' => $f->getClientOriginalName(), 'size' => $f->getSize(), 'mime' => $f->getMimeType(), 'uploaded_by' => $userId])->id;
    }

    /** حذف الملف المهني كاملاً بكلمة مرور الحساب (يبقى الحساب وطلبات التوظيف) — سجل المدفوعات يبقى لدى المنصة مجهّلاً */
    public function destroy(TalentProfile $p, User $u, string $password, ?string $reason = null, ?string $note = null): void
    {
        $keys = array_column(self::cfg()['delete_reasons'], 'key');
        if (! in_array($reason, $keys, true)) throw ApiException::field('reason', L::t('اختر سبب الحذف.', 'Choose the reason for deleting.'), 'reason_required');
        $note = trim((string) $note) ?: null;
        if ($reason === 'other' && mb_strlen((string) $note) < 5) throw ApiException::field('note', L::t('اكتب السبب باختصار (5 أحرف على الأقل).', 'Briefly write the reason (at least 5 characters).'), 'note_required');
        if (! Hash::check($password, $u->password)) throw ApiException::field('password', L::t('كلمة المرور غير صحيحة.', 'Incorrect password.'), 'wrong_password');
        DB::transaction(function () use ($p, $reason, $note) {
            $files = array_filter([$p->photo_file_id, $p->cv_file_id, ...array_column($p->experience ?? [], 'cert_file_id'), ...array_column($p->courses ?? [], 'cert_file_id'), ...$p->premiumRequests()->pluck('receipt_file_id')->all()]);
            Audit::record('talent.deleted', $p, ['completeness' => $p->completeness], ['reason' => $reason, 'note' => $note ? mb_substr($note, 0, 500) : null]);
            $p->premiumRequests()->update(['receipt_file_id' => null]);
            $p->delete();
            foreach (StoredFile::whereIn('id', $files)->get() as $f) { \Illuminate\Support\Facades\Storage::disk($f->disk)->delete($f->path); $f->delete(); }
        });
    }

    /** تصدير بياناتي (قابلية النقل) */
    public static function export(TalentProfile $p): array
    {
        return ['exported_at' => now()->toIso8601String()] + collect($p->only(['name', 'name_en', 'headline', 'headline_en', 'about', 'about_en', 'phone', 'dob', 'governorate', 'city', 'linkedin',
            'education', 'experience', 'skills', 'languages', 'courses', 'projects', 'preferences', 'consents', 'status', 'published_at', 'premium_until']))
            ->map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v)->all()
            + ['premium_requests' => $p->premiumRequests()->get()->map(fn ($r) => ['package' => $r->package_label, 'amount' => $r->amount, 'currency' => $r->currency, 'status' => $r->status, 'at' => $r->created_at?->toIso8601String()])->all()];
    }

    /** الملف لصاحبه */
    public static function row(TalentProfile $p): array
    {
        $gov = CodeCatalog::GOVERNORATES[$p->governorate] ?? null;
        return ['id' => $p->id, 'status' => $p->status, 'step' => $p->step, 'completeness' => $p->completeness, 'completeness_parts' => self::parts($p), 'publish_min' => (int) self::cfg()['publish_min'],
            'en' => ['status' => $p->en_status, 'at' => $p->en_at?->toIso8601String(), 'auto' => $p->en_auto ?? [], 'missing' => count(CvTranslate::missing($p))],
            'name' => $p->name, 'first_name' => self::firstName($p), 'family_name' => $p->family_name, 'name_en' => $p->name_en, 'headline' => $p->headline, 'headline_en' => $p->headline_en, 'about' => $p->about, 'about_en' => $p->about_en, 'phone' => $p->phone,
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
