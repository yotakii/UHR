<?php

namespace App\Services\People;

use App\Exceptions\ApiException;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Location;
use App\Models\User;
use App\Support\CardUid;
use App\Support\L;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;

/**
 * تعديل الملف الوظيفي (M07): البيانات الشخصية والوظيفية — الراتب خارجها (محمي بخطوتين، المهمة 10).
 * تغيير الإدارة أو المدير أو المسمى يُكتب في السجل الوظيفي، والتدقيق تلقائي على النموذج.
 */
class EmployeeProfile
{
    public function update(Employee $e, array $input, User $by): Employee
    {
        $d = Validator::make($input, [
            'name' => ['required', 'string', 'max:190'], 'name_en' => ['required', 'string', 'max:190'], 'gender' => ['required', Rule::in(['M', 'F'])],
            'title_ar' => ['required', 'string', 'max:190'], 'title_en' => ['required', 'string', 'max:190'],
            'department_id' => ['required', 'integer'], 'location_id' => ['required', 'integer'], 'manager_id' => ['nullable', 'integer'],
            'email' => ['required', 'email', 'max:190'], 'phone' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9\s()-]{6,39}$/'],
            'national_id' => ['nullable', 'regex:/^\d{6,20}$/'], 'dob' => ['nullable', 'date_format:Y-m-d', 'before:-16 years'],
            'bank_name' => ['sometimes', 'nullable', 'string', 'max:120'], 'bank_account' => ['sometimes', 'nullable', 'regex:/^[A-Za-z0-9 -]{4,40}$/'],
        ], [], ['bank_name' => L::t('البنك', 'Bank'), 'bank_account' => L::t('رقم الحساب / IBAN', 'Account / IBAN'),
            'name' => L::t('الاسم', 'Name'), 'name_en' => L::t('الاسم بالإنكليزية', 'English name'), 'title_ar' => L::t('المسمى الوظيفي', 'Job title'),
            'title_en' => L::t('المسمى بالإنكليزية', 'English title'), 'email' => L::t('البريد', 'Email'), 'phone' => L::t('الجوال', 'Mobile'), 'national_id' => L::t('الرقم الوطني', 'National ID'), 'dob' => L::t('تاريخ الولادة', 'Birth date'),
        ])->validate();
        $d['email'] = mb_strtolower(trim($d['email']));
        if (isset($d['bank_account'])) $d['bank_account'] = strtoupper(preg_replace('/\s+/', '', $d['bank_account'])) ?: null;

        if (! Department::whereKey($d['department_id'])->exists()) throw ApiException::field('department_id', L::t('الإدارة غير موجودة', 'Unknown department'), 'unknown');
        if (! Location::whereKey($d['location_id'])->exists()) throw ApiException::field('location_id', L::t('مقر العمل غير موجود', 'Unknown location'), 'unknown');
        if ($d['manager_id']) {
            if (! Employee::current()->whereKey($d['manager_id'])->exists()) throw ApiException::field('manager_id', L::t('المدير غير موجود', 'Unknown manager'), 'unknown');
            if ($this->loops($e->id, (int) $d['manager_id'])) throw ApiException::field('manager_id', L::t('لا يمكن أن يتبع الموظف لنفسه أو لأحد مرؤوسيه.', 'An employee cannot report to themselves or to someone in their own team.'), 'manager_loop');
        }
        if ($d['email'] !== $e->email) \App\Support\AccountEmail::check($d['email']);   // البريد الرسمي فقط (لا يُفرض على بريد قديم لم يتغير)
        if (Employee::where('email', $d['email'])->whereKeyNot($e->id)->exists() || User::where('email', $d['email'])->where(fn ($q) => $q->whereNull('employee_id')->orWhere('employee_id', '!=', $e->id))->exists()) {
            throw ApiException::field('email', L::t('البريد مستخدم لحساب آخر', 'This email is already used'), 'email_taken');
        }
        if ($d['national_id'] && Employee::where('national_id', $d['national_id'])->whereKeyNot($e->id)->exists()) {
            throw ApiException::field('national_id', L::t('الرقم الوطني مسجّل لموظف آخر', 'National ID belongs to another employee'), 'national_id_taken');
        }

        // رموز الدليل (الدفعة 18): تُرسل اختيارياً؛ المرسَل يجب أن يكون رمزاً فعالاً في قائمته (أو القيمة الحالية ولو عُطّلت لاحقاً)
        foreach (['grade_id' => 'grades', 'job_id' => 'jobs', 'worker_category_id' => 'worker_categories', 'contract_type_id' => 'contract_types', 'cost_center_id' => 'cost_centers'] as $col => $list) {
            if (! array_key_exists($col, $input)) continue;
            $val = $input[$col] ? (int) $input[$col] : null;
            if ($val && $val !== $e->{$col} && ! \App\Services\Codes\Codes::resolve($list, $val)) throw ApiException::field($col, L::t('رمز غير فعّال في دليل الترميز', 'Not an active codebook code'), 'unknown');
            $d[$col] = $val;
            if ($col === 'contract_type_id' && $val) $d['contract'] = \App\Models\CodeItem::whereKey($val)->value('legacy_code') ?: \App\Models\CodeItem::whereKey($val)->value('code');
        }
        \App\Services\Codes\Codes::markUsed($d['grade_id'] ?? null, $d['job_id'] ?? null, $d['worker_category_id'] ?? null, $d['contract_type_id'] ?? null, $d['cost_center_id'] ?? null);

        // 1.4: تطابق المسمى بين اللغتين ومع الدليل — عند تغيير المسمى أو رمزه فقط
        if (trim($d['title_ar']) !== $e->title_ar || trim($d['title_en']) !== $e->title_en || (array_key_exists('job_id', $d) && $d['job_id'] !== $e->job_id)) {
            $d['title_ok'] = \App\Support\TitleCheck::guard($d['title_ar'], $d['title_en'], $input['confirm_title'] ?? false, array_key_exists('job_id', $d) ? $d['job_id'] : $e->job_id);
        }

        $announce = filter_var($input['announce_promotion'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $e = DB::transaction(function () use ($e, $d, $by, &$oldTitle) {
            $old = ['dept' => $e->department_id, 'mgr' => $e->manager_id, 'title' => $e->title_ar];
            $oldTitle = $old['title'];
            $e->fill($d)->save();
            $e->user?->email !== $d['email'] && $e->user?->update(['email' => $d['email']]);   // البريد = اسم الدخول
            $e->load(['department', 'manager']);
            $who = fn ($l) => $by->displayName($l);
            if ($old['dept'] !== $e->department_id) $e->log("نقل إلى إدارة {$e->department->name_ar} — {$who('ar')}", "Moved to {$e->department->name_en} — {$who('en')}");
            if ($old['mgr'] !== $e->manager_id) $e->log('تغيير المدير المباشر: '.($e->manager?->name ?? '—')." — {$who('ar')}", 'Direct manager changed: '.($e->manager?->name_en ?? '—')." — {$who('en')}");
            if ($old['title'] !== $e->title_ar) $e->log("تغيير المسمى الوظيفي: {$e->title_ar} — {$who('ar')}", "Job title changed: {$e->title_en} — {$who('en')}");
            return $e;
        });
        // 12b: إعلان المسمى الجديد في الساحة عند اختياره
        if ($announce && $oldTitle !== $e->title_ar) app(\App\Services\Space\Celebrations::class)->promotion($e, (string) $oldTitle);
        return $e;
    }

    /** ربط/تغيير بطاقة NFC — الرقم يُقرأ من القارئ (لوحة مفاتيح USB، عشري أو ست عشري) أو يُكتب، وفريد على مستوى المنصة بكل صيغه */
    public function card(Employee $e, ?string $uid, User $by): Employee
    {
        $raw = $uid; $uid = $raw !== null && trim($raw) !== '' ? CardUid::format($raw) : null;
        if ($raw !== null && trim($raw) !== '' && ! $uid) throw ApiException::field('uid', L::t('رقم البطاقة غير صالح (مثال 04:A1:B2:C3:D4).', 'Invalid card UID (e.g. 04:A1:B2:C3:D4).'), 'card_invalid');
        // التفرّد داخل الشركة فقط: البطاقة نفسها قد تُسجَّل لدى شركتين (قابضة) — الجزء C.5
        if ($uid && CardUid::match(Employee::query(), $uid)->whereKeyNot($e->id)->exists()) throw ApiException::field('uid', L::t('البطاقة مربوطة بموظف آخر.', 'This card belongs to another employee.'), 'card_taken');
        $old = $e->nfc_uid;
        if ($old === $uid) return $e;
        if ($uid) \App\Services\Attendance\NfcGate::issue($e, 'nfc', $uid, $by);
        else \App\Models\Credential::where('employee_id', $e->id)->where('type', 'nfc')->where('status', 'active')->update(['status' => 'revoked', 'revoked_at' => now(), 'reason' => 'unlinked']);
        $e->update(['nfc_uid' => $uid]);
        $e->log($uid ? ($old ? "تغيير بطاقة الحضور: {$uid} (بدل {$old})" : "ربط بطاقة الحضور: {$uid}") : "إلغاء ربط بطاقة الحضور {$old}",
            $uid ? ($old ? "Attendance card changed: {$uid} (was {$old})" : "Attendance card linked: {$uid}") : "Attendance card {$old} unlinked", $uid ? 'ok' : 'warn');
        return $e;
    }

    /** هل يصبح $managerId (أو أحد مدرائه) هو الموظف نفسه؟ */
    private function loops(int $employeeId, int $managerId): bool
    {
        $seen = [];
        for ($m = $managerId; $m && ! isset($seen[$m]); $m = Employee::whereKey($m)->value('manager_id')) {
            if ($m === $employeeId) return true;
            $seen[$m] = true;
        }
        return false;
    }
}
