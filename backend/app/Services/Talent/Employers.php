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
        if ($doc) Validator::make(['doc' => $doc], ['doc' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']])->validate();
        $email = mb_strtolower(trim($d['email']));
        if (User::whereRaw('lower(email) = ?', [$email])->exists()) throw ApiException::field('email', L::t('هذا البريد مستخدم لحساب آخر — استخدم بريد العمل لمسؤول التوظيف.', 'This email already has an account — use the recruiter’s work email.'), 'email_taken');
        if (TalentEmployerRequest::whereRaw('lower(email) = ?', [$email])->where('status', 'pending')->exists()) throw new ApiException(L::t('لديكم طلب تسجيل قيد المراجعة بهذا البريد.', 'A sign-up request with this email is already under review.'), 'request_pending', 409);
        $d['type'] = $d['type'] ?? 'employer';
        if ($d['type'] === 'institution') $d['sector'] = 'education';
        $r = TalentEmployerRequest::create(collect($d)->except('agree')->map(fn ($v) => is_string($v) ? trim($v) : $v)->all() + ['email' => $email,
            'doc_file_id' => $doc ? Passport::store($doc, 'talent/employers', null) : null, 'status' => 'pending']);
        Audit::record('talent.employer_requested', $r, null, ['name' => $r->name_ar]);
        $what = $r->type === 'institution' ? ['مؤسسة تعليمية', 'institution'] : ['جهة توظيف', 'employer'];
        foreach (self::admins() as $uid) Notify::user($uid, "طلب تسجيل {$what[0]} جديد: {$r->name_ar}", "New {$what[1]} sign-up: ".($r->name_en ?: $r->name_ar), "talent-employer:{$r->id}");
        return $r;
    }

    /** اعتماد الطلب: تُنشأ الجهة (خطة talent) وإدارة «التوظيف» الافتراضية، ويُرسل لمسؤولها رابط التفعيل */
    public function approve(TalentEmployerRequest $r, User $admin, array $in, CompanyProvisioner $prov): array
    {
        if ($r->status !== 'pending') throw new ApiException(L::t('تمت مراجعة هذا الطلب سابقاً.', 'This request was already reviewed.'), 'state', 409);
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
        if ($r->status !== 'pending') throw new ApiException(L::t('تمت مراجعة هذا الطلب سابقاً.', 'This request was already reviewed.'), 'state', 409);
        if (mb_strlen(trim($note)) < 10) throw ApiException::field('note', L::t('اكتب السبب (10 أحرف على الأقل).', 'Write the reason (at least 10 characters).'), 'reason_required');
        $r->update(['status' => 'rejected', 'decision_note' => trim($note), 'decided_by' => $admin->id, 'decided_at' => now()]);
        Audit::record('talent.employer_rejected', $r, null, ['note' => $r->decision_note]);
        Notification::route('mail', $r->email)->notify(new TalentMail('طلب تسجيل الجهة · Employer sign-up',
            ['title' => 'لم يُعتمد طلب تسجيل جهتكم', 'body' => "راجعنا طلب تسجيل «{$r->name_ar}» ولم نتمكن من اعتماده: {$r->decision_note}"],
            ['title' => 'Your sign-up was not approved', 'body' => "We reviewed the sign-up for «".($r->name_en ?: $r->name_ar)."» and could not approve it: {$r->decision_note}"], '/talent'));
        return $r->refresh();
    }

    public static function admins(): array
    {
        return User::whereNull('company_id')->where('active', true)->whereHas('roles', fn ($q) => $q->where('key', 'platform_admin'))->pluck('id')->all();
    }

    public static function row(TalentEmployerRequest $r): array
    {
        $g = CodeCatalog::GOVERNORATES[$r->governorate] ?? null;
        return ['id' => $r->id, 'type' => $r->type, 'inst_kind' => $r->inst_kind, 'name_ar' => $r->name_ar, 'name_en' => $r->name_en, 'sector' => $r->sector, 'governorate' => $g ? ['ar' => $g[0], 'en' => $g[1]] : null,
            'cr_no' => $r->cr_no, 'website' => $r->website, 'contact_name' => $r->contact_name, 'contact_title' => $r->contact_title, 'email' => $r->email, 'phone' => $r->phone,
            'doc_file_id' => $r->doc_file_id, 'note' => $r->note, 'status' => $r->status, 'decision_note' => $r->decision_note, 'company' => $r->company ? ['slug' => $r->company->slug, 'id' => $r->company->id] : null,
            'created_at' => $r->created_at?->toIso8601String(), 'decided_at' => $r->decided_at?->toIso8601String(),
            'suggest_slug' => Str::slug($r->name_en ?: '') ?: null];
    }
}
