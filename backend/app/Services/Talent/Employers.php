<?php

namespace App\Services\Talent;

use App\Exceptions\ApiException;
use App\Models\Department;
use App\Models\TalentEmployerRequest;
use App\Models\User;
use App\Notifications\TalentMail;
use App\Services\Codes\CodeCatalog;
use App\Services\Platform\CompanyProvisioner;
use App\Support\Audit;
use App\Support\L;
use App\Support\Notify;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * تسجيل جهات التوظيف من البوابة (29b): طلب بمستند السجل التجاري ← مراجعة المنصة ← إنشاء الجهة بخطة «talent»
 * (الوظائف، المتقدمون، اكتشاف المواهب، المستخدمون، الإعدادات) وحساب مديرها برابط تفعيل لاختيار كلمة المرور.
 */
class Employers
{
    public const SECTORS = ['hospitality', 'tourism', 'restaurants', 'retail', 'industry', 'technology', 'health', 'education', 'finance', 'construction', 'ngo', 'other'];

    public function register(array $in, ?UploadedFile $doc): TalentEmployerRequest
    {
        if (! Passport::cfg()['intro']['open_registration']) throw new ApiException(L::t('تسجيل جهات التوظيف متوقف حالياً.', 'Employer sign-up is currently closed.'), 'closed', 409);
        $d = Validator::make($in, [
            'type' => ['nullable', Rule::in(['employer', 'institution'])], 'inst_kind' => ['required_if:type,institution', 'nullable', Rule::in(Institutes::KINDS)],
            'name_ar' => ['required', 'string', 'min:3', 'max:160'], 'name_en' => ['nullable', 'string', 'max:160'], 'sector' => ['required_unless:type,institution', 'nullable', Rule::in(self::SECTORS)],
            'governorate' => ['required', Rule::in(array_keys(CodeCatalog::GOVERNORATES))], 'cr_no' => ['required', 'string', 'max:60'], 'website' => ['nullable', 'url', 'max:200'],
            'contact_name' => ['required', 'string', 'min:3', 'max:120'], 'contact_title' => ['nullable', 'string', 'max:120'], 'email' => ['required', 'email:rfc', 'max:160'],
            'phone' => ['required', 'string', 'regex:/^[+0-9 ()-]{7,30}$/'], 'note' => ['nullable', 'string', 'max:1000'], 'agree' => ['accepted'],
        ], [], ['agree' => L::t('الموافقة على شروط الاستخدام', 'agreement to the terms')])->validate();
        // صورة السجل التجاري أو الترخيص إلزامية: لا يُراجع طلب بلا مستند رسمي
        $inst = ($d['type'] ?? 'employer') === 'institution';
        Validator::make(['doc' => $doc], ['doc' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']], ['doc.required' => $inst
            ? L::t('أرفق صورة الترخيص أو قرار الإحداث (PDF أو صورة).', 'Attach the licence or founding decision (PDF or image).')
            : L::t('أرفق صورة السجل التجاري أو الترخيص (PDF أو صورة).', 'Attach the commercial register or licence (PDF or image).')])->validate();
        $email = mb_strtolower(trim($d['email']));
        if (User::whereRaw('lower(email) = ?', [$email])->exists()) throw ApiException::field('email', L::t('هذا البريد مستخدم لحساب آخر — استخدم بريد العمل لمسؤول التوظيف.', 'This email already has an account — use the recruiter’s work email.'), 'email_taken');
        if ($open = TalentEmployerRequest::whereRaw('lower(email) = ?', [$email])->whereIn('status', TalentEmployerRequest::OPEN)->first()) {
            throw new ApiException(L::t("لديكم طلب تسجيل قيد المراجعة بهذا البريد برقم {$open->ref} — تابعوه من صفحة «متابعة طلب التسجيل».", "A sign-up request with this email is already under review ({$open->ref}) — follow it from the «Track your sign-up» page."), 'request_pending', 409, [], ['ref' => $open->ref]);
        }
        $d['type'] = $d['type'] ?? 'employer';
        if ($d['type'] === 'institution') $d['sector'] = 'education';
        $r = TalentEmployerRequest::create(collect($d)->except('agree')->map(fn ($v) => is_string($v) ? trim($v) : $v)->all() + ['email' => $email,
            'doc_file_id' => Passport::store($doc, 'talent/employers', null), 'status' => 'pending']);
        $r->update(['ref' => sprintf('REG-%d-%05d', now()->year, $r->id)]);   // رقم مرجعي فريد من المعرّف
        Audit::record('talent.employer_requested', $r, null, ['name' => $r->name_ar, 'ref' => $r->ref]);
        self::mail($r, ['title' => "استلمنا طلب تسجيل «{$r->name_ar}» — الرقم المرجعي {$r->ref}", 'body' => "احتفظوا بالرقم {$r->ref}. يمكنكم متابعة مرحلة الطلب في أي وقت بهذا الرقم وبريدكم من صفحة «متابعة طلب التسجيل». سنراسلكم عند أي تحديث."],
            ['title' => "We received the sign-up for «".($r->name_en ?: $r->name_ar)."» — reference {$r->ref}", 'body' => "Keep the reference {$r->ref}. You can follow the request at any time with this reference and your email on the «Track your sign-up» page. We will email you on every update."]);
        $what = $r->type === 'institution' ? ['مؤسسة تعليمية', 'institution'] : ['جهة توظيف', 'employer'];
        foreach (self::admins() as $uid) Notify::user($uid, "طلب تسجيل {$what[0]} جديد: {$r->name_ar}", "New {$what[1]} sign-up: ".($r->name_en ?: $r->name_ar), "talent-employer:{$r->id}");
        return $r;
    }

    /** بدء المراجعة: تظهر للجهة مرحلة «قيد المراجعة» */
    public function review(TalentEmployerRequest $r, User $admin): TalentEmployerRequest
    {
        if (! in_array($r->status, ['pending', 'info'], true)) throw new ApiException(L::t('لا يمكن بدء مراجعة هذا الطلب في مرحلته الحالية.', 'This request cannot move to review at its current stage.'), 'state', 409);
        $r->update(['status' => 'reviewing', 'reviewing_at' => now()]);
        Audit::record('talent.employer_reviewing', $r);
        return $r->refresh();
    }

    /** طلب معلومات أو مستند إضافي: يصل إلى بريد الجهة، وترد من صفحة المتابعة */
    public function askInfo(TalentEmployerRequest $r, User $admin, string $note): TalentEmployerRequest
    {
        if (! in_array($r->status, ['pending', 'reviewing'], true)) throw new ApiException(L::t('لا يمكن طلب معلومات في مرحلة هذا الطلب.', 'Information cannot be requested at this stage.'), 'state', 409);
        if (mb_strlen(trim($note)) < 10) throw ApiException::field('note', L::t('اكتب المطلوب بوضوح (10 أحرف على الأقل).', 'Describe what is needed (at least 10 characters).'), 'reason_required');
        $r->update(['status' => 'info', 'info_note' => trim($note), 'info_requested_at' => now(), 'info_reply' => null, 'info_replied_at' => null, 'reviewing_at' => $r->reviewing_at ?? now()]);
        Audit::record('talent.employer_info_requested', $r, null, ['note' => $r->info_note]);
        self::mail($r, ['title' => "نحتاج معلومات إضافية لطلب {$r->ref}", 'body' => "لإكمال مراجعة طلب «{$r->name_ar}»: {$r->info_note} — ردّوا من صفحة «متابعة طلب التسجيل» بالرقم {$r->ref} وبريدكم."],
            ['title' => "We need more information for {$r->ref}", 'body' => "To complete the review of «".($r->name_en ?: $r->name_ar)."»: {$r->info_note} — reply from the «Track your sign-up» page with {$r->ref} and your email."]);
        return $r->refresh();
    }

    /** رد الجهة على طلب المعلومات (من صفحة المتابعة العامة) — يعود الطلب إلى «قيد المراجعة» */
    public function reply(TalentEmployerRequest $r, string $text, ?UploadedFile $doc): TalentEmployerRequest
    {
        if ($r->status !== 'info') throw new ApiException(L::t('لا يوجد طلب معلومات بانتظار ردكم.', 'There is no information request awaiting your reply.'), 'state', 409);
        if (mb_strlen(trim($text)) < 5) throw ApiException::field('reply', L::t('اكتب ردكم (5 أحرف على الأقل).', 'Write your reply (at least 5 characters).'), 'reply');
        if ($doc) Validator::make(['doc' => $doc], ['doc' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']])->validate();
        $r->update(['status' => 'reviewing', 'info_reply' => mb_substr(trim($text), 0, 2000), 'info_replied_at' => now(),
            'info_file_id' => $doc ? Passport::store($doc, 'talent/employers', null) : $r->info_file_id]);
        Audit::record('talent.employer_info_replied', $r, null, ['file' => (bool) $doc]);
        foreach (self::admins() as $uid) Notify::user($uid, "ردّت «{$r->name_ar}» على طلب المعلومات ({$r->ref})", ($r->name_en ?: $r->name_ar)." replied to the information request ({$r->ref})", "talent-employer:{$r->id}");
        return $r->refresh();
    }

    /** متابعة عامة بالرقم المرجعي + البريد معاً (رد عام عند عدم التطابق) */
    public static function track(string $ref, string $email): ?TalentEmployerRequest
    {
        return TalentEmployerRequest::where('ref', strtoupper(trim($ref)))->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
    }

    /** مراحل الطلب كما تراها الجهة: الاستلام ← المراجعة ← (معلومات إضافية) ← القرار */
    public static function trackRow(TalentEmployerRequest $r): array
    {
        $done = in_array($r->status, ['approved', 'rejected'], true);
        $steps = [
            ['key' => 'received', 'ar' => 'استلام الطلب', 'en' => 'Request received', 'state' => 'done', 'at' => $r->created_at?->toIso8601String()],
            ['key' => 'reviewing', 'ar' => 'مراجعة البيانات والمستندات', 'en' => 'Reviewing details and documents', 'state' => $done ? 'done' : (in_array($r->status, ['reviewing', 'info'], true) ? 'current' : 'next'), 'at' => $r->reviewing_at?->toIso8601String()],
        ];
        if ($r->info_requested_at) $steps[] = ['key' => 'info', 'ar' => 'معلومات إضافية', 'en' => 'Additional information', 'state' => $r->status === 'info' ? 'action' : 'done', 'at' => $r->info_replied_at?->toIso8601String() ?? $r->info_requested_at->toIso8601String()];
        $steps[] = ['key' => 'decision', 'ar' => $r->status === 'approved' ? 'اعتُمد الطلب' : ($r->status === 'rejected' ? 'لم يُعتمد الطلب' : 'القرار'), 'en' => $r->status === 'approved' ? 'Approved' : ($r->status === 'rejected' ? 'Not approved' : 'Decision'),
            'state' => $r->status === 'approved' ? 'done' : ($r->status === 'rejected' ? 'failed' : 'next'), 'at' => $r->decided_at?->toIso8601String()];
        return ['ref' => $r->ref, 'type' => $r->type, 'name' => ['ar' => $r->name_ar, 'en' => $r->name_en ?: $r->name_ar], 'status' => $r->status, 'steps' => $steps,
            'info_note' => $r->status === 'info' ? $r->info_note : null, 'decision_note' => $r->status === 'rejected' ? $r->decision_note : null,
            'created_at' => $r->created_at?->toIso8601String(), 'decided_at' => $r->decided_at?->toIso8601String()];
    }

    /** بريد ثنائي اللغة لمسؤول الجهة برابط صفحة المتابعة */
    private static function mail(TalentEmployerRequest $r, array $ar, array $en): void
    {
        Notification::route('mail', $r->email)->notify(new TalentMail("طلب التسجيل {$r->ref} · Sign-up {$r->ref}", $ar + ['action' => 'متابعة الطلب'], $en + ['action' => 'Track the request'], '/talent/track?ref='.urlencode((string) $r->ref)));
    }

    /** اعتماد الطلب: تُنشأ الجهة (خطة talent) وإدارة «التوظيف» الافتراضية، ويُرسل لمسؤولها رابط التفعيل */
    public function approve(TalentEmployerRequest $r, User $admin, array $in, CompanyProvisioner $prov): array
    {
        if (! in_array($r->status, ['pending', 'reviewing'], true)) throw new ApiException(L::t($r->status === 'info' ? 'الطلب بانتظار رد الجهة على طلب المعلومات.' : 'تمت مراجعة هذا الطلب سابقاً.', $r->status === 'info' ? 'The request is awaiting the organisation’s reply.' : 'This request was already reviewed.'), 'state', 409);
        $d = Validator::make($in, ['slug' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z][a-z0-9-]*$/', Rule::unique('companies', 'slug')], 'name_en' => ['required', 'string', 'max:150']],
            ['slug.unique' => L::t('هذا الاسم مستخدم — جرّب اسماً آخر', 'This name is taken — try another'), 'slug.regex' => L::t('أحرف إنكليزية صغيرة وأرقام وشرطة، ويبدأ بحرف', 'Lowercase letters, digits and dashes, starting with a letter')])->validate();
        if (User::whereRaw('lower(email) = ?', [$r->email])->exists()) throw new ApiException(L::t('بريد مسؤول الجهة صار مستخدماً لحساب آخر.', 'The contact email is now used by another account.'), 'email_taken', 409);
        [$company, $link] = $prov->create(['slug' => $d['slug'], 'name_ar' => $r->name_ar, 'name_en' => $d['name_en'], 'short_ar' => Str::limit($r->name_ar, 78, ''), 'short_en' => Str::limit($d['name_en'], 78, ''),
            'website' => $r->website, 'status' => 'active', 'plan' => $r->type === 'institution' ? 'institute' : 'talent', 'portal_enabled' => $r->type !== 'institution', 'portal_review' => true], $r->email);
        if ($r->type === 'institution') \App\Models\TalentInstitution::create(['company_id' => $company->id, 'kind' => $r->inst_kind ?: 'institute_private', 'governorate' => $r->governorate, 'active' => true]);
        else Tenant::run($company->id, function () use ($company) {
            Department::firstOrCreate(['code' => 'REC'], ['name_ar' => 'التوظيف', 'name_en' => 'Recruitment', 'active' => true, 'sort' => 1, 'color' => 'brand']);
            \App\Support\Settings::put('codes', [...\App\Support\Settings::get('codes'), 'gate' => false]);
        });
        User::where('company_id', $company->id)->whereRaw('lower(email) = ?', [$r->email])->update(['name' => $r->contact_name]);
        $r->update(['status' => 'approved', 'company_id' => $company->id, 'decided_by' => $admin->id, 'decided_at' => now()]);
        Audit::record('talent.employer_approved', $r, null, ['company' => $company->slug]);
        return ['company' => $company, 'link' => $link];
    }

    public function reject(TalentEmployerRequest $r, User $admin, string $note): TalentEmployerRequest
    {
        if (! in_array($r->status, TalentEmployerRequest::OPEN, true)) throw new ApiException(L::t('تمت مراجعة هذا الطلب سابقاً.', 'This request was already reviewed.'), 'state', 409);
        if (mb_strlen(trim($note)) < 10) throw ApiException::field('note', L::t('اكتب السبب (10 أحرف على الأقل).', 'Write the reason (at least 10 characters).'), 'reason_required');
        $r->update(['status' => 'rejected', 'decision_note' => trim($note), 'decided_by' => $admin->id, 'decided_at' => now()]);
        Audit::record('talent.employer_rejected', $r, null, ['note' => $r->decision_note]);
        self::mail($r, ['title' => "لم يُعتمد طلب التسجيل {$r->ref}", 'body' => "راجعنا طلب تسجيل «{$r->name_ar}» ولم نتمكن من اعتماده: {$r->decision_note}"],
            ['title' => "Sign-up {$r->ref} was not approved", 'body' => "We reviewed the sign-up for «".($r->name_en ?: $r->name_ar)."» and could not approve it: {$r->decision_note}"]);
        return $r->refresh();
    }

    public static function admins(): array
    {
        return User::whereNull('company_id')->where('active', true)->whereHas('roles', fn ($q) => $q->where('key', 'platform_admin'))->pluck('id')->all();
    }

    public static function row(TalentEmployerRequest $r): array
    {
        $g = CodeCatalog::GOVERNORATES[$r->governorate] ?? null;
        return ['id' => $r->id, 'ref' => $r->ref, 'type' => $r->type, 'inst_kind' => $r->inst_kind, 'name_ar' => $r->name_ar, 'name_en' => $r->name_en, 'sector' => $r->sector, 'governorate' => $g ? ['ar' => $g[0], 'en' => $g[1]] : null,
            'cr_no' => $r->cr_no, 'website' => $r->website, 'contact_name' => $r->contact_name, 'contact_title' => $r->contact_title, 'email' => $r->email, 'phone' => $r->phone,
            'doc_file_id' => $r->doc_file_id, 'note' => $r->note, 'status' => $r->status, 'decision_note' => $r->decision_note,
            'info_note' => $r->info_note, 'info_requested_at' => $r->info_requested_at?->toIso8601String(), 'info_reply' => $r->info_reply, 'info_file_id' => $r->info_file_id,
            'info_replied_at' => $r->info_replied_at?->toIso8601String(), 'reviewing_at' => $r->reviewing_at?->toIso8601String(), 'company' => $r->company ? ['slug' => $r->company->slug, 'id' => $r->company->id] : null,
            'created_at' => $r->created_at?->toIso8601String(), 'decided_at' => $r->decided_at?->toIso8601String(),
            'suggest_slug' => Str::slug($r->name_en ?: '') ?: null];
    }
}
