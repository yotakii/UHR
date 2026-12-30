<?php

namespace App\Services\People;

use App\Exceptions\ApiException;
use App\Models\Asset;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Onboarding;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounts\Invites;
use App\Services\Onboarding\F19;
use App\Support\Audit;
use App\Support\Counters;
use App\Support\L;
use App\Support\Notify;
use App\Support\Settings;
use App\Support\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * إنشاء ملف موظف بلا مسار توظيف: معالج «إضافة موظف» (M06 — addEmployee في الديمو) واستيراد الموظفين الحاليين من Excel.
 * المعالج: حالة «قيد المباشرة» بالبندين 1 و14 من F-19 وعهد بانتظار التوقيع. الاستيراد: حالة active بلا F-19.
 * لكل موظف حساب دخول بكلمة مرور مؤقتة تُرسل بالبريد ويُلزم بتغييرها أول دخول.
 */
class NewEmployee
{
    public const CURRENCIES = ['USD', 'SYP', 'EUR'];

    /**
     * تحقق وتطبيع سطر واحد (من المعالج أو من ملف الاستيراد). $codes/$emails/$ids = قيم سبقت في نفس الملف.
     * @return array{0: array, 1: array<string, string>} [القيم المطبّعة، الأخطاء حسب الحقل]
     */
    public static function check(array $r, bool $import, array $seen = []): array
    {
        $err = []; $v = [];
        // رموز الدليل (الدفعة 18): المسمى من قائمة المسميات يملأ العنوانين إن تُركا فارغين
        $codeFields = ['grade' => ['grades', 'الدرجة', 'Grade'], 'job' => ['jobs', 'المسمى الوظيفي', 'Job title'], 'worker_category' => ['worker_categories', 'فئة العامل', 'Worker category'],
            'contract_type' => ['contract_types', 'نوع العقد', 'Contract type'], 'cost_center' => ['cost_centers', 'مركز الكلفة', 'Cost centre']];
        foreach ($codeFields as $k => [$list, $ar, $en]) {
            $raw = $r["{$k}_id"] ?? ($r[$k] ?? null);
            if ($k === 'contract_type' && ($raw === null || $raw === '')) $raw = $r['contract'] ?? null;   // الحقل القديم fixed/open/project
            $item = \App\Services\Codes\Codes::resolve($list, is_string($raw) ? trim($raw) : $raw);
            if ($raw !== null && $raw !== '' && ! $item) $err[$k === 'contract_type' && isset($r['contract']) && ! isset($r['contract_type']) && ! isset($r['contract_type_id']) ? 'contract' : "{$k}_id"] = L::t("{$ar}: رمز غير موجود في الدليل", "{$en}: code not in the codebook");
            $v["{$k}_id"] = $item?->id;
            if ($k === 'job' && $item) { if (trim((string) ($r['title_ar'] ?? '')) === '') $r['title_ar'] = $item->name_ar; if (trim((string) ($r['title_en'] ?? '')) === '') $r['title_en'] = $item->name_en; }
            if ($k === 'contract_type' && $item) $v['contract'] = $item->legacy_code ?: $item->code;
        }
        if (! $v['worker_category_id']) $v['worker_category_id'] = \App\Services\Codes\Codes::resolve('worker_categories', 'EMP')?->id;

        $txt = fn ($k) => trim((string) ($r[$k] ?? ''));
        $need = fn ($k, $ar, $en) => $txt($k) === '' ? $err[$k] = L::t("{$ar} مطلوب", "{$en} is required") : null;

        foreach (['name' => ['الاسم', 'Name'], 'name_en' => ['الاسم بالإنكليزية', 'English name'], 'title_ar' => ['المسمى الوظيفي', 'Job title'], 'title_en' => ['المسمى بالإنكليزية', 'English title'], 'email' => ['البريد', 'Email']] as $k => [$ar, $en]) {
            $need($k, $ar, $en); $v[$k] = mb_substr($txt($k), 0, 190);
        }
        $v['email'] = mb_strtolower($v['email']);
        if ($v['email'] !== '' && ! filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $err['email'] = L::t('صيغة البريد غير صحيحة', 'Invalid email');
        elseif ($v['email'] !== '' && (in_array($v['email'], $seen['emails'] ?? [], true) || Employee::where('email', $v['email'])->exists() || User::where('email', $v['email'])->exists())) $err['email'] = L::t('البريد مستخدم لحساب آخر', 'This email is already used');
        elseif ($v['email'] !== '' && ! \App\Support\AccountEmail::allowed($v['email'])) $err['email'] = \App\Support\AccountEmail::message();

        $g = mb_strtolower($txt('gender'));
        $v['gender'] = in_array($g, ['m', 'ذكر', 'male'], true) ? 'M' : (in_array($g, ['f', 'أنثى', 'انثى', 'female'], true) ? 'F' : null);
        if (! $v['gender']) $err['gender'] = L::t('الجنس: M أو F', 'Gender: M or F');

        $v['national_id'] = preg_replace('/\s+/', '', $txt('national_id')) ?: null;
        if (! $import && ! $v['national_id']) $err['national_id'] = L::t('الرقم الوطني مطلوب', 'National ID is required');
        elseif ($v['national_id'] && (! preg_match('/^\d{6,20}$/', $v['national_id']))) $err['national_id'] = L::t('الرقم الوطني أرقام فقط', 'National ID must be digits');
        elseif ($v['national_id'] && (in_array($v['national_id'], $seen['ids'] ?? [], true) || Employee::where('national_id', $v['national_id'])->exists())) $err['national_id'] = L::t('الرقم الوطني مسجّل لموظف آخر', 'National ID belongs to another employee');

        $v['phone'] = mb_substr($txt('phone'), 0, 40) ?: null;
        if (! $import && (! $v['phone'] || strlen(preg_replace('/\D/', '', $v['phone'])) < 9)) $err['phone'] = L::t('رقم الجوال مطلوب', 'Mobile number is required');

        foreach (['dob' => [! $import, 'تاريخ الولادة', 'Birth date'], 'hire_date' => [true, 'تاريخ المباشرة', 'Start date']] as $k => [$req, $ar, $en]) {
            $v[$k] = self::date($r[$k] ?? null);
            if ($v[$k] === false || ($req && ! $v[$k])) $err[$k] = $v[$k] === false ? L::t("{$ar}: صيغة غير صحيحة (YYYY-MM-DD)", "{$en}: invalid date (YYYY-MM-DD)") : L::t("{$ar} مطلوب", "{$en} is required");
        }
        $min = (int) \App\Support\Settings::rule('min_age');
        if ($v['dob'] && Carbon::parse($v['dob'])->diffInYears(now()) < $min) $err['dob'] = L::t("العمر أقل من {$min} سنة", "Younger than {$min}");

        $dept = $r['department_id'] ?? null ? Department::find((int) $r['department_id']) : self::byCodeOrName(Department::class, $txt('department'));
        $loc = $r['location_id'] ?? null ? Location::where('active', true)->find((int) $r['location_id']) : self::byCodeOrName(Location::class, $txt('location'));
        if (! $dept) $err['department_id'] = L::t('الإدارة غير موجودة', 'Unknown department');
        if (! $loc) $err['location_id'] = L::t('مقر العمل غير موجود', 'Unknown location');
        $v['department_id'] = $dept?->id; $v['location_id'] = $loc?->id;

        $v['manager_id'] = null; $v['manager_code'] = null;
        if ($r['manager_id'] ?? null) {
            $v['manager_id'] = Employee::current()->find((int) $r['manager_id'])?->id;
            if (! $v['manager_id']) $err['manager_id'] = L::t('المدير غير موجود', 'Unknown manager');
        } elseif ($mc = $txt('manager_code')) {
            $v['manager_id'] = Employee::current()->where('code', $mc)->value('id');
            if (! $v['manager_id'] && in_array($mc, $seen['codes'] ?? [], true)) $v['manager_code'] = $mc;   // مدير من سطر سابق في نفس الملف
            elseif (! $v['manager_id']) $err['manager_code'] = L::t('رقم المدير غير موجود', 'Unknown manager code');
        }
        $v['manager_id'] ??= $v['manager_code'] ? null : $dept?->head_id;

        // تفاصيل الراتب كما في عرض العمل (ملاحظة الاختبار 59): الأساسي والبدلات ← الراتب الشامل = مجموعها؛ وإلا راتب إجمالي واحد
        $num = function (string $k) use ($txt) { $x = str_replace([',', ' '], '', $txt($k)); return $x === '' ? null : (is_numeric($x) ? round((float) $x, 2) : false); };
        $parts = ['basic' => $num('basic'), 'housing' => $num('housing'), 'transport' => $num('transport'), 'fuel' => $num('fuel')];
        foreach ($parts as $k => $x) if ($x === false || ($x !== null && $x < 0)) $err[$k === 'basic' ? 'basic' : $k] = L::t('أدخل مبلغاً صحيحاً', 'Enter a valid amount');
        $v['pay'] = null;
        if ($parts['basic'] !== null && $parts['basic'] !== false) {
            $v['pay'] = array_map(fn ($x) => is_float($x) ? $x : 0.0, $parts);
            $v['salary'] = round(array_sum($v['pay']), 2);
        } else {
            $sal = str_replace([',', ' '], '', $txt('salary'));
            $v['salary'] = is_numeric($sal) ? round((float) $sal, 2) : null;
            if ($v['salary'] === null || $v['salary'] < 0) $err['salary'] = L::t('الراتب رقم مطلوب', 'Salary must be a number');
        }
        $v['contract'] ??= null;
        $v['currency'] = strtoupper($txt('currency') ?: 'USD');
        if (! in_array($v['currency'], self::CURRENCIES, true)) $err['currency'] = L::t('العملة: USD أو SYP أو EUR', 'Currency: USD, SYP or EUR');

        $v['code'] = $import ? ($txt('code') ?: null) : null;
        if ($v['code'] && (in_array($v['code'], $seen['codes'] ?? [], true) || Employee::where('code', $v['code'])->exists())) $err['code'] = L::t('الرقم الوظيفي مستخدم', 'Employee ID already used');
        $v['bank_name'] = mb_substr($txt('bank_name'), 0, 120) ?: null;
        $v['bank_account'] = strtoupper(preg_replace('/\s+/', '', $txt('bank_account'))) ?: null;
        if ($v['bank_account'] && ! preg_match('/^[A-Z0-9-]{4,40}$/', $v['bank_account'])) $err['bank_account'] = L::t('رقم الحساب: حروف لاتينية وأرقام (4–40)', 'Account number: Latin letters and digits (4–40)');
        $v['nfc_uid'] = $import ? (strtoupper($txt('nfc_uid')) ?: null) : null;
        if ($v['nfc_uid'] && Employee::allCompanies()->where('nfc_uid', $v['nfc_uid'])->exists()) $err['nfc_uid'] = L::t('رقم البطاقة مسجّل لموظف آخر', 'Card UID belongs to another employee');
        return [$v, $err];
    }

    /** معالج إضافة موظف: ملف «قيد المباشرة» + حساب + عهد بانتظار التوقيع */
    public function create(array $input, array $assetIds, User $by): Employee
    {
        \App\Services\Codes\Codebook::requireLive();
        [$v, $err] = self::check($input, false);
        if ($err) throw ValidationException::withMessages(array_map(fn ($m) => [$m], $err));
        $titleOk = \App\Support\TitleCheck::guard($v['title_ar'], $v['title_en'], $input['confirm_title'] ?? false, $v['job_id'] ?? null);   // 1.4
        return DB::transaction(function () use ($v, $assetIds, $by, $titleOk) {
            $assets = Asset::whereIn('id', $assetIds)->lockForUpdate()->get();
            if ($assets->count() !== count(array_unique($assetIds)) || $assets->contains(fn ($a) => $a->status !== 'available')) throw ApiException::field('asset_ids', L::t('بعض العهد المختارة لم تعد متاحة — حدّث القائمة.', 'Some selected assets are no longer available — refresh the list.'), 'asset_unavailable');
            $e = $this->make($v, 'onboarding', Counters::employeeCode(self::codeCtx($v)), Employee::newNfcUid());
            if ($titleOk) $e->update(['title_ok' => $titleOk]);
            Onboarding::create(['employee_id' => $e->id, 'checklist' => F19::blank(0, 13)]);
            \App\Services\Training\Records::qualify($e);   // WF-05: برنامج تأهيل الموظف الجديد F-01
            \App\Services\Contracts\Contracts::forNewEmployee($e, $by);   // عقد بانتظار التواقيع (الجزء D)
            $e->log("إنشاء ملف موظف مباشرة (معالج إضافة موظف) — {$e->code} ({$by->displayName('ar')})", "Employee file created via the wizard — {$e->code} ({$by->displayName('en')})", 'ok');
            foreach ($assets as $a) {
                $a->update(['employee_id' => $e->id, 'status' => 'pending_ack', 'assigned_at' => now()]);
                $e->log("تسليم عهدة: {$a->name_ar} ({$a->tag}) — بانتظار توقيع الاستلام", "Custody issued: {$a->name_en} ({$a->tag}) — awaiting signature");
            }
            $this->account($e, true);
            Notify::hr("أُضيف الموظف {$e->name} — بدأت إجراءات المباشرة", "{$e->name_en} added — onboarding started", "onboard:{$e->id}");
            Audit::record('employee.added', $e, null, ['via' => 'wizard', 'assets' => $assets->pluck('tag')]);
            return $e;
        });
    }

    /** استيراد سطر جاهز (بعد المعاينة): موظف active بلا F-19 */
    public function import(array $v, bool $invite, User $by, array &$codes): Employee
    {
        $code = $v['code'] ?: Counters::employeeCode(self::codeCtx($v));
        if ($v['manager_code']) $v['manager_id'] = $codes[$v['manager_code']] ?? null;
        $e = $this->make($v, 'active', $code, $v['nfc_uid']);
        $e->log("استيراد ملف الموظف من Excel — {$e->code} ({$by->displayName('ar')})", "Employee imported from Excel — {$e->code} ({$by->displayName('en')})", 'ok');
        $this->account($e, $invite);
        \App\Services\Contracts\Contracts::forNewEmployee($e, $by, true);
        $codes[$code] = $e->id;
        if (preg_match('/^'.preg_quote(Settings::prefix('employee'), '/').'-(\d+)$/', $code, $m)) Counters::atLeast('employee', (int) $m[1]);
        return $e;
    }

    /** سياق قالب الرقم الوظيفي: {BR} رمز الفرع و{DEPT} رمز الإدارة */
    public static function codeCtx(array $v): array
    {
        return ['br' => Location::whereKey($v['location_id'] ?? 0)->value('code'), 'dept' => Department::whereKey($v['department_id'] ?? 0)->value('code')];
    }

    private function make(array $v, string $status, string $code, ?string $nfc): Employee
    {
        \App\Services\Codes\Codes::markUsed($v['grade_id'] ?? null, $v['job_id'] ?? null, $v['worker_category_id'] ?? null, $v['contract_type_id'] ?? null, $v['cost_center_id'] ?? null);
        return Employee::create([
            'grade_id' => $v['grade_id'] ?? null, 'job_id' => $v['job_id'] ?? null, 'worker_category_id' => $v['worker_category_id'] ?? null, 'contract_type_id' => $v['contract_type_id'] ?? null, 'cost_center_id' => $v['cost_center_id'] ?? null,
            'code' => $code, 'name' => $v['name'], 'name_en' => $v['name_en'], 'gender' => $v['gender'], 'title_ar' => $v['title_ar'], 'title_en' => $v['title_en'],
            'department_id' => $v['department_id'], 'location_id' => $v['location_id'], 'email' => $v['email'], 'phone' => $v['phone'], 'hire_date' => $v['hire_date'],
            'dob' => $v['dob'], 'national_id' => $v['national_id'], 'salary' => $v['salary'], 'currency' => $v['currency'], 'contract' => $v['contract'] ?? null, 'pay' => $v['pay'] ?? null, 'bank_name' => $v['bank_name'] ?? null, 'bank_account' => $v['bank_account'] ?? null, 'status' => $status, 'nfc_uid' => $nfc, 'manager_id' => $v['manager_id'],
        ]);
    }

    /** حساب الدخول بانتظار التفعيل: يصل الموظف رابط يختار به كلمة مروره (11e) — بلا دعوة يرسلها المدير لاحقاً من «المستخدمون» */
    private function account(Employee $e, bool $invite): User
    {
        $u = User::create(['name' => $e->name, 'name_en' => $e->name_en, 'email' => $e->email, 'password' => Invites::unusable(), 'must_change_password' => false, 'active' => true, 'invited_at' => now(),
            'employee_id' => $e->id, 'company_id' => Tenant::id()]);
        $u->roles()->sync(Role::where('key', 'employee')->pluck('id'));
        if ($invite) app(Invites::class)->issue($u, 'employee', $e->code);
        return $u;
    }

    /** تاريخ من خلية Excel (تاريخ، رقم تسلسلي، أو نص) — null فارغ، false غير صالح */
    public static function date(mixed $x): string|false|null
    {
        if ($x instanceof \DateTimeInterface) return Carbon::instance($x)->toDateString();
        $s = trim((string) $x);
        if ($s === '') return null;
        if (is_numeric($s) && (float) $s > 20000 && (float) $s < 80000) return Carbon::create(1899, 12, 30)->addDays((int) $s)->toDateString();
        foreach (['Y-m-d', 'd-m-Y', 'd/m/Y', 'Y/m/d'] as $f) {
            $d = \DateTime::createFromFormat("!{$f}", $s);
            if ($d && $d->format($f) === $s) return $d->format('Y-m-d');
        }
        return false;
    }

    private static function byCodeOrName(string $model, string $s): mixed
    {
        if ($s === '') return null;
        $l = mb_strtolower($s);
        return $model::where(fn ($q) => $q->whereRaw('lower(code) = ?', [$l])->orWhere('name_ar', $s)->orWhereRaw('lower(name_en) = ?', [$l]))->first();
    }
}
