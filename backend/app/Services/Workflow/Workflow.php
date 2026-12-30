<?php

namespace App\Services\Workflow;

use App\Exceptions\ApiException;
use App\Models\ApprovalChain;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\RequestStep;
use App\Models\User;
use App\Support\Audit;
use App\Support\L;
use App\Support\Notify;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * المسار الموحد للطلبات (SRS §10.1): بانتظار المدير المباشر ← بانتظار الموارد البشرية ← (المدير التنفيذي / الرئيس التنفيذي حسب النوع)
 * ← معتمد / مرفوض / ملغى. المستويات من «سلاسل الاعتماد»، وصاحب كل مستوى: المسمّى في السلسلة، أو المدير المباشر، أو أي حامل للدور.
 * - النائب: صاحب المستوى في إجازة معتمدة اليوم ← يُحوَّل الطلب لنائبه (delegate_id) ويُسجَّل التحويل.
 * - الإلغاء: من مقدّم الطلب فقط وهو «بانتظار المدير». الرفض بسبب إلزامي. لا يعتمد أحد طلبه.
 * - التذكير: طلب بلا قرار بعد reminder_hours يذكّر صاحبه ويتكرر.
 * الطلب (subject) يحمل status (pending_manager|pending_hr|pending_exec|approved|rejected|cancelled) و employee و requested_by.
 */
class Workflow
{
    /** أدوار الموارد البشرية متكافئة في مستوى «الموارد البشرية» */
    public const HR_ROLES = ['hr_director', 'hr_officer'];
    public const LEVEL = ['manager' => ['المدير المباشر', 'Direct manager'], 'hr_director' => ['الموارد البشرية', 'Human Resources'],
        'executive' => ['المدير التنفيذي', 'Executive Director'], 'ceo' => ['الرئيس التنفيذي', 'CEO']];

    /** اعتماد عرض العمل قبل إرساله للمتقدم (تقرير العميل 1.12) — تصدره الموارد البشرية ثم المالية ثم المدير العام */
    public const OFFER_CHAIN = [['role_key' => 'finance', 'role_ar' => 'الإدارة المالية', 'role_en' => 'Finance', 'user_id' => null], ['role_key' => 'ceo', 'role_ar' => 'المدير العام', 'role_en' => 'General manager', 'user_id' => null]];

    /** مستويات سلسلة (من approval_chains، وإلا الافتراضي: المدير ← الموارد البشرية) */
    public static function chain(string $type): array
    {
        $levels = ApprovalChain::where('type', $type)->value('levels');
        if (! $levels && $type === 'offer') return self::OFFER_CHAIN;
        return $levels ?: (in_array($type, ['penalty', 'offer_budget', 'salary_access', 'contract_exception'], true) ? [self::level('ceo')] : (in_array($type, ['overtime', 'service', 'advance'], true) ? [self::level('hr_director')] : [self::level('manager'), self::level('hr_director')]));
    }

    /**
     * سلسلة حسب السياق (FR-TM-008 / FR-TD BR-10): سلسلة خاصة بالنوع الفرعي «type:sub» إن وُجدت (مثل mission:MT-30)،
     * ثم السلسلة الأعلى «…_high» عند تحقق قاعدة النوع من إعداد chain_rules (مبلغ ≥ حد بعملته، أو درجة أو فرع من القائمة).
     * @param array{sub?: ?string, amount?: float|int|null, currency?: ?string, grade?: ?string, branch?: int|null} $ctx
     */
    public static function chainFor(string $type, array $ctx = []): array
    {
        return self::chain(self::chainKey($type, $ctx));
    }

    public static function chainKey(string $type, array $ctx = []): string
    {
        $base = ! empty($ctx['sub']) && ApprovalChain::where('type', "{$type}:{$ctx['sub']}")->exists() ? "{$type}:{$ctx['sub']}" : $type;
        $r = (\App\Support\Settings::get('chain_rules') ?? [])[$type] ?? null;
        if (! $r) return $base;
        $hit = false;
        if ((float) ($r['amount'] ?? 0) > 0 && isset($ctx['amount'])) {
            $amt = (float) $ctx['amount']; $cur = $ctx['currency'] ?? ($r['currency'] ?? null);
            if ($cur && ! empty($r['currency']) && $cur !== $r['currency']) { $rate = \App\Models\ExchangeRate::lookup($cur, $r['currency'], now()->toDateString()); $amt = $rate ? $amt * $rate : $amt; }
            $hit = $amt >= (float) $r['amount'];
        }
        if (! $hit && ! empty($ctx['grade']) && in_array($ctx['grade'], $r['grades'] ?? [], true)) $hit = true;
        if (! $hit && ! empty($ctx['branch']) && in_array((int) $ctx['branch'], array_map('intval', $r['branches'] ?? []), true)) $hit = true;
        if (! $hit) return $base;
        foreach (["{$base}_high", "{$type}_high"] as $k) if (ApprovalChain::where('type', $k)->exists()) return $k;
        return $base;
    }

    public static function level(string $role, ?int $userId = null): array
    {
        [$ar, $en] = self::LEVEL[$role] ?? [$role, $role];
        return ['role_key' => $role, 'role_ar' => $ar, 'role_en' => $en, 'user_id' => $userId];
    }

    /** بدء المسار: إنشاء الخطوات وتفعيل أول مستوى قابل للتنفيذ */
    public function start(Model $subject, ?Employee $for, array $levels, User $by): Model
    {
        foreach (array_values($levels) as $i => $lv) {
            RequestStep::create(['subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'level' => $i + 1, 'role_key' => $lv['role_key'],
                'role_ar' => $lv['role_ar'], 'role_en' => $lv['role_en'], 'user_id' => $lv['user_id'] ?? null, 'deputy_id' => $lv['deputy_id'] ?? null, 'status' => 'waiting']);
        }
        $this->advance($subject, $for);
        return $subject;
    }

    /** الخطوة الحالية (بانتظار القرار) */
    public static function current(Model $subject): ?RequestStep
    {
        return RequestStep::where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->where('status', 'pending')->orderBy('level')->first();
    }

    /** هل يستطيع المستخدم اتخاذ قرار الخطوة؟ (ليس مقدّم الطلب ولا صاحب الطلب) */
    public static function canAct(User $u, RequestStep $s, Model $subject): bool
    {
        if ($s->status !== 'pending' || $u->company_id !== $s->company_id) return false;
        if ($u->id === $subject->requested_by || ($u->employee_id && $u->employee_id === $subject->employee_id)) return false;
        if ($s->deputy_id && $s->deputy_id === $u->id) return true;   // نائب المستوى (M16)
        if ($s->user_id) return $s->user_id === $u->id;
        $u->loadMissing('roles');
        return self::byHr($s) ? $u->hasRole(...self::HR_ROLES) : $u->hasRole($s->role_key);
    }

    /** مستوى يقرره أي مسؤول موارد بشرية: مستوى HR، أو مستوى مدير لم يعد له صاحب */
    private static function byHr(RequestStep $s): bool { return $s->role_key === 'manager' || in_array($s->role_key, self::HR_ROLES, true); }

    /**
     * صاحب مستوى «المدير المباشر»: المدير المباشر إن كان له حساب فعّال، وإلا رئيس الإدارة (إعداد workflow.no_manager = head) — null = لا أحد.
     */
    public static function managerOf(?Employee $e): ?Employee
    {
        if (! $e) return null;
        $has = fn (?int $id) => $id && $id !== $e->id ? Employee::current()->whereKey($id)->whereHas('user', fn ($q) => $q->where('active', true))->first() : null;
        if ($m = $has($e->manager_id)) return $m;
        if ((Settings::merged('workflow')['no_manager'] ?? 'head') !== 'head') return null;
        return $has($e->department_id ? \App\Models\Department::whereKey($e->department_id)->value('head_id') : null);
    }

    /**
     * تغيّر المدير أو الإدارة (1.10): الطلبات بانتظار المدير السابق تنتقل للمدير الجديد مع إشعار الاثنين. لا يلمس خطوة حُوّلت يدوياً.
     */
    public function rerouteFor(Employee $e): int
    {
        $n = 0;
        $rows = RequestStep::with('subject')->where('role_key', 'manager')->where('status', 'pending')->whereNull('transferred_by')->get()
            ->filter(fn (RequestStep $s) => $s->subject && $s->subject->employee_id === $e->id);
        foreach ($rows as $s) DB::transaction(function () use ($s, $e, &$n) {
            $old = $s->delegate_for ?? $s->user_id;
            $to = $this->resolve($s, $e, $s->subject);
            if ($to !== false && ($to['delegate_for'] ?? $to['user_id']) === $old) return;
            $txt = [$this->label($s->subject, 'ar'), $this->label($s->subject, 'en')];
            $waiting = RequestStep::where('subject_type', $s->subject_type)->where('subject_id', $s->subject_id)->where('status', 'waiting')->exists();
            if ($to === false && $waiting) {
                $s->update(['status' => 'skipped', 'decided_at' => now(), 'note' => 'no manager']);
                $this->advance($s->subject, $e);
            } else {
                if ($to === false && ! $old) return;   // بلا صاحب من قبل: عند الموارد البشرية أصلاً
                $s->update(($to ?: ['user_id' => null]) + ['delegate_for' => null, 'transferred_from' => $old, 'activated_at' => now(), 'reminded_at' => null]);
                foreach ($this->actors($s->refresh(), $s->subject) as $uid) Notify::user($uid, "{$txt[0]} من {$e->name} انتقل إليك بعد تغيير تبعيته — بانتظار اعتمادك", "{$txt[1]} from {$e->name_en} moved to you after a reporting change — awaiting your approval", 'approvals');
            }
            Notify::user($old, "{$txt[0]} من {$e->name} لم يعد بانتظارك — تغيّرت تبعية الموظف", "{$txt[1]} from {$e->name_en} no longer awaits you — the employee's reporting changed", null);
            $e->log("تحويل اعتماد {$txt[0]} بعد تغيير المدير المباشر", "{$txt[1]} approval moved after the direct manager changed", 'info');
            Audit::record('request.rerouted', $s->subject, ['user_id' => $old], ['user_id' => $s->user_id, 'status' => $s->status]);
            $n++;
        });
        return $n;
    }

    /** طلبات علقت عند مدير سابق قبل هذه الميزة، أو عند حساب أُوقف — تُصحَّح مع التذكير كل ساعة */
    public function rerouteStale(): int
    {
        $ids = RequestStep::with('subject')->where('role_key', 'manager')->where('status', 'pending')->whereNull('transferred_by')->get()->map(fn ($s) => $s->subject?->employee_id)->filter()->unique();
        return (int) Employee::whereIn('id', $ids)->get()->sum(fn ($e) => $this->rerouteFor($e));
    }

    /** من يحوّل خطوة عالقة: مستوى المدير ← الموارد البشرية (نطاق الكل)؛ المستويات الأخرى ← من يعدّل الإعدادات */
    public static function canTransfer(?User $u, RequestStep $s): bool
    {
        if (! $u || $s->status !== 'pending' || $u->company_id !== $s->company_id || $u->portal() !== 'hr') return false;
        if ($s->role_key === 'manager' && \App\Support\Perm::can($u, 'employees', 'edit') && \App\Support\Perm::scope($u, 'employees') === 'all') return true;
        return \App\Support\Perm::can($u, 'settings', 'edit');
    }

    /** من يصلح لاستلام الخطوة: حساب فعّال غير صاحب الطلب ومقدّمه ومن يحوّل؛ ولغير مستوى المدير يجب أن يحمل دور المستوى */
    public static function transferTargets(RequestStep $s, User $by): Collection
    {
        $x = $s->subject;
        $q = User::with('employee')->where('company_id', $s->company_id)->where('active', true)->whereNotIn('id', array_filter([$by->id, $s->user_id, $x->requested_by]))
            ->whereHas('employee', fn ($e) => $e->whereNotIn('status', ['terminated', 'resigning'])->when($x->employee_id, fn ($w) => $w->where('id', '!=', $x->employee_id)));
        if ($s->role_key !== 'manager') $q->whereHas('roles', fn ($r) => $r->whereIn('key', self::byHr($s) ? self::HR_ROLES : [$s->role_key]));
        return $q->get();
    }

    public function transfer(RequestStep $s, User $to, User $by, string $note): RequestStep
    {
        if (! self::canTransfer($by, $s)) throw new ApiException(L::t('لا يمكنك تحويل هذا الاعتماد.', 'You cannot transfer this approval.'), 'forbidden', 403);
        $min = (int) Settings::policy('leave_rules')['reject_min'];
        if (mb_strlen(trim($note)) < $min) throw ApiException::field('note', L::t("اكتب سبب التحويل ({$min} أحرف على الأقل).", "Write the reason for the transfer (at least {$min} characters)."), 'reason_required');
        if (! self::transferTargets($s, $by)->contains('id', $to->id)) throw ApiException::field('user_id', L::t('لا يمكن تحويل الاعتماد لهذا الحساب.', 'This account cannot receive the approval.'), 'invalid');
        return DB::transaction(function () use ($s, $to, $by, $note) {
            $old = $s->user_id; $x = $s->subject; $e = Employee::find($x->employee_id);
            $s->update(['user_id' => $to->id, 'delegate_for' => null, 'transferred_from' => $old, 'transferred_by' => $by->id, 'transfer_note' => trim($note), 'activated_at' => now(), 'reminded_at' => null]);
            $txt = [$this->label($x, 'ar'), $this->label($x, 'en')]; $who = [$e ? " من {$e->name}" : '', $e ? " from {$e->name_en}" : ''];
            Notify::user($to->id, "حُوّل إليك {$txt[0]}{$who[0]} لاعتماده ({$by->displayName('ar')}): ".trim($note), "{$txt[1]}{$who[1]} was transferred to you ({$by->displayName('en')}): ".trim($note), 'approvals');
            Notify::user($old, "حُوّل {$txt[0]}{$who[0]} من صندوقك إلى {$to->displayName('ar')}", "{$txt[1]}{$who[1]} moved from your inbox to {$to->displayName('en')}", null);
            $e?->log("تحويل اعتماد {$txt[0]} إلى {$to->displayName('ar')} ({$by->displayName('ar')}): ".trim($note), "{$txt[1]} approval transferred to {$to->displayName('en')} ({$by->displayName('en')}): ".trim($note), 'info');
            Audit::record('request.transferred', $x, ['user_id' => $old], ['user_id' => $to->id, 'level' => $s->level, 'note' => trim($note)]);
            return $s->refresh();
        });
    }

    /**
     * قرار على الخطوة الحالية. $needsNote = ملاحظة إلزامية عند الاعتماد (تجاوز الرصيد، تعارض في الإدارة…).
     * $onApproved يُستدعى عند الاعتماد النهائي داخل نفس المعاملة.
     */
    public function decide(Model $subject, User $u, bool $approve, ?string $note, bool $needsNote = false, ?callable $onApproved = null, ?callable $guard = null): Model
    {
        $note = trim((string) $note) ?: null;
        $min = (int) Settings::policy('leave_rules')['reject_min'];
        if (! $approve && mb_strlen((string) $note) < $min) throw ApiException::field('note', L::t("سبب الرفض إلزامي ({$min} أحرف على الأقل).", "A rejection reason is required (at least {$min} characters)."), 'reason_required');
        if ($approve && $needsNote && ! $note) throw ApiException::field('note', L::t('الاعتماد هنا يحتاج ملاحظة (تجاوز الرصيد أو تعارض في الإدارة) — تتحمل بها مسؤولية القرار.', 'Approving here needs a note (over balance or a clash in the department) — it records your responsibility.'), 'note_required');
        return DB::transaction(function () use ($subject, $u, $approve, $note, $onApproved, $guard) {
            $subject = $subject->newQuery()->lockForUpdate()->findOrFail($subject->getKey());
            $s = self::current($subject);
            if (! $s || ! self::canAct($u, $s, $subject)) throw new ApiException(L::t('الطلب ليس بانتظار قرارك.', 'This request is not awaiting your decision.'), 'not_your_turn', 403);
            if ($approve && $guard) $guard($subject, $s);
            $s->update(['status' => $approve ? 'approved' : 'rejected', 'acted_by' => $u->id, 'note' => $note, 'decided_at' => now()]);
            $e = Employee::find($subject->employee_id);
            $name = [$this->label($subject, 'ar'), $this->label($subject, 'en')];
            if (! $approve) {
                RequestStep::where('subject_type', $s->subject_type)->where('subject_id', $s->subject_id)->where('status', 'waiting')->update(['status' => 'cancelled']);
                $subject->update(['status' => 'rejected', 'decided_at' => now()]);
                $e?->log("رفض {$name[0]} — {$s->role_ar}: {$note}", "{$name[1]} rejected — {$s->role_en}: {$note}", 'danger');
                Notify::user($this->userOf($subject), "لم تتم الموافقة على {$name[0]} ({$u->displayName('ar')}): {$note}", "Your {$name[1]} was declined ({$u->displayName('en')}): {$note}", 'requests');
            } else {
                $e?->log("اعتماد {$name[0]} — {$s->role_ar} ({$u->displayName('ar')})", "{$name[1]} approved — {$s->role_en} ({$u->displayName('en')})", 'ok');
                $this->advance($subject, $e, $onApproved);
            }
            Audit::record('request.'.($approve ? 'approved' : 'rejected'), $subject, null, ['level' => $s->level, 'role' => $s->role_key, 'note' => $note]);
            return $subject->refresh();
        });
    }

    /** إلغاء من مقدّم الطلب — فقط وهو بانتظار المستوى الأول */
    public function cancel(Model $subject, User $u): Model
    {
        $s = self::current($subject);
        if ($subject->requested_by !== $u->id && $u->employee_id !== $subject->employee_id) throw new ApiException(L::t('لا يمكنك إلغاء هذا الطلب.', 'You cannot cancel this request.'), 'forbidden', 403);
        if (! $s || $s->level !== self::firstLevel($subject)) throw new ApiException(L::t('يُلغى الطلب فقط قبل قرار المستوى الأول — بعد أي قرار قدّم طلباً جديداً.', 'A request can be cancelled only before the first decision — after that, submit a new one.'), 'cancel_locked', 409);
        RequestStep::where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->whereIn('status', ['pending', 'waiting'])->update(['status' => 'cancelled']);
        $subject->update(['status' => 'cancelled', 'decided_at' => now()]);
        Employee::find($subject->employee_id)?->log('إلغاء '.$this->label($subject, 'ar').' من مقدّمه', $this->label($subject, 'en').' cancelled by the requester', 'warn');
        return $subject;
    }

    /** الطلبات بانتظار قرار المستخدم (صندوقه) */
    public static function inbox(User $u): Collection
    {
        return RequestStep::with('subject')->where('status', 'pending')->orderBy('activated_at')->get()
            ->filter(fn (RequestStep $s) => $s->subject && self::canAct($u, $s, $s->subject))->values();
    }

    /** تذكير أصحاب الخطوات المتأخرة (يُشغَّل كل ساعة) — يعيد عدد التذكيرات */
    public function remind(): int
    {
        $h = (int) Settings::policy('leave_rules')['reminder_hours'];
        $n = 0;
        $this->rerouteStale();
        RequestStep::with('subject')->where('status', 'pending')->where('activated_at', '<=', now()->subHours($h))
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<=', now()->subHours($h)))->get()
            ->each(function (RequestStep $s) use (&$n, $h) {
                if (! $s->subject) return;
                $txt = [$this->label($s->subject, 'ar'), $this->label($s->subject, 'en')];
                $who = Employee::find($s->subject->employee_id);
                foreach ($this->actors($s, $s->subject) as $uid) Notify::user($uid, "تذكير: {$txt[0]} من {$who?->name} بانتظار قرارك منذ أكثر من {$h} ساعة", "Reminder: {$txt[1]} from {$who?->name_en} has waited more than {$h} hours for your decision", 'approvals');
                $s->update(['reminded_at' => now()]);
                $n++;
            });
        return $n;
    }

    /** تفعيل المستوى التالي (أو الاعتماد النهائي) — يتخطى المدير غير الموجود ويحوّل لنائب صاحب المستوى إن كان في إجازة */
    private function advance(Model $subject, ?Employee $e, ?callable $onApproved = null): void
    {
        $steps = RequestStep::where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->where('status', 'waiting')->orderBy('level')->get();
        foreach ($steps as $s) {
            $owner = $this->resolve($s, $e, $subject);
            if ($owner === false) { $s->update(['status' => 'skipped', 'decided_at' => now(), 'note' => 'no manager']); continue; }
            $s->update(['status' => 'pending', 'activated_at' => now()] + ($owner ?? []));
            $subject->update(['status' => self::statusFor($s->role_key)]);
            $txt = [$this->label($subject, 'ar'), $this->label($subject, 'en')];
            $who = [$e ? " من {$e->name}" : '', $e ? " from {$e->name_en}" : ''];
            foreach ($this->actors($s->refresh(), $subject) as $uid) Notify::user($uid, "{$txt[0]}{$who[0]} بانتظار اعتمادك ({$s->role_ar})", "{$txt[1]}{$who[1]} awaits your approval ({$s->role_en})", 'approvals');
            if ($s->level > self::firstLevel($subject)) Notify::user($this->userOf($subject), "{$txt[0]}: اعتُمد المستوى السابق — بانتظار {$s->role_ar}", "{$txt[1]}: previous level approved — awaiting {$s->role_en}", 'requests');
            return;
        }
        $subject->update(['status' => 'approved', 'decided_at' => now()]);
        if ($onApproved) $onApproved($subject);
        Notify::user($this->userOf($subject), 'تمت الموافقة النهائية على '.$this->label($subject, 'ar'), 'Your '.$this->label($subject, 'en').' is approved', 'requests');
    }

    /** صاحب المستوى: ['user_id' => …, 'delegate_for' => …] أو null (بالدور) أو false (يُتخطى) */
    private function resolve(RequestStep $s, ?Employee $e, Model $subject): array|null|false
    {
        $uid = $s->user_id;
        if ($s->role_key === 'manager') {
            $mgr = self::managerOf($e);
            $uid = $mgr ? User::where('employee_id', $mgr->id)->value('id') : null;
            if (! $uid || $uid === $subject->requested_by) return false;
        }
        if (! $uid) return null;
        $owner = User::with('employee')->find($uid);
        if ($owner?->employee && self::onLeaveToday($owner->employee) && $owner->employee->delegate_id) {
            $d = User::where('employee_id', $owner->employee->delegate_id)->value('id');
            if ($d) return ['user_id' => $d, 'delegate_for' => $uid];
        }
        return ['user_id' => $uid];
    }

    public static function onLeaveToday(Employee $e): bool
    {
        $t = now()->toDateString();
        return LeaveRequest::where('employee_id', $e->id)->where('status', 'approved')->whereNotIn('type', ['hourly', 'justify'])->where('from', '<=', $t)->where('to', '>=', $t)->exists();
    }

    /** المستخدمون الذين يُشعَرون بخطوة */
    private function actors(RequestStep $s, Model $subject): array
    {
        $deputy = $s->deputy_id && $s->deputy_id !== $subject->requested_by ? [$s->deputy_id] : [];
        if ($s->user_id) return array_values(array_unique([$s->user_id, ...$deputy]));
        $roles = self::byHr($s) ? self::HR_ROLES : [$s->role_key];
        return User::whereHas('roles', fn ($q) => $q->whereIn('key', $roles))->where('company_id', $s->company_id)->where('active', true)
            ->where(fn ($q) => $q->whereNull('employee_id')->orWhere('employee_id', '!=', $subject->employee_id))->pluck('id')->merge($deputy)->unique()->values()->all();
    }

    public static function statusFor(string $role): string
    {
        return $role === 'manager' ? 'pending_manager' : (in_array($role, self::HR_ROLES, true) ? 'pending_hr' : 'pending_exec');
    }

    private static function firstLevel(Model $subject): int
    {
        return (int) RequestStep::where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->whereNotIn('status', ['skipped'])->min('level');
    }

    private function userOf(Model $subject): ?int
    {
        return User::where('employee_id', $subject->employee_id)->value('id') ?? $subject->requested_by;
    }

    /** اسم الطلب للإشعارات والسجل */
    public function label(Model $subject, string $lang): string
    {
        return method_exists($subject, 'workflowLabel') ? $subject->workflowLabel($lang) : class_basename($subject);
    }

    /** خطوات طلب للعرض */
    public static function steps(Model $subject): array
    {
        $rows = $subject->relationLoaded('steps') ? $subject->steps : RequestStep::with(['actor.employee', 'user.employee', 'delegator.employee', 'transferor.employee'])->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->orderBy('level')->get();
        $rows->loadMissing(['actor.employee', 'user.employee', 'delegator.employee', 'transferor.employee']);
        $viewer = auth()->user();
        return $rows->map(fn (RequestStep $s) => ['id' => $s->id, 'level' => $s->level, 'role' => ['ar' => $s->role_ar, 'en' => $s->role_en], 'status' => $s->status,
            'by' => $s->actor ? ['ar' => $s->actor->displayName('ar'), 'en' => $s->actor->displayName('en')] : null,
            'owner' => $s->user ? ['ar' => $s->user->displayName('ar'), 'en' => $s->user->displayName('en')] : null,
            'delegate_for' => $s->delegator ? ['ar' => $s->delegator->displayName('ar'), 'en' => $s->delegator->displayName('en')] : null,
            'moved_from' => $s->transferor ? ['ar' => $s->transferor->displayName('ar'), 'en' => $s->transferor->displayName('en')] : null, 'can_transfer' => $viewer instanceof User && self::canTransfer($viewer, $s),
            'note' => $s->note === 'no manager' ? null : $s->note, 'at' => ($s->decided_at ?? $s->activated_at)?->toIso8601String(),
            'overdue' => self::overdue($s)])->all();
    }

    /** خطوة تنتظر أطول من مهلة التذكير */
    public static function overdue(?RequestStep $s): bool
    {
        return $s && $s->status === 'pending' && $s->activated_at && $s->activated_at->lte(now()->subHours((int) Settings::policy('leave_rules')['reminder_hours']));
    }

    /** طلبات قديمة بمسار jsonb (بيانات الديمو) ← خطوات */
    public static function backfill(LeaveRequest $l): void
    {
        if (! $l->chain || RequestStep::where('subject_type', $l->getMorphClass())->where('subject_id', $l->id)->exists()) return;
        $pendingSeen = false;
        foreach ($l->chain as $i => $c) {
            $role = $c['role_key'] ?? ($i === 0 ? 'manager' : 'hr_director');
            $decision = $c['decision'] ?? null;
            $status = $decision ? ($decision === 'approved' ? 'approved' : 'rejected') : (str_starts_with($l->status, 'pending') && ! $pendingSeen ? 'pending' : (in_array($l->status, ['rejected', 'cancelled'], true) ? 'cancelled' : 'waiting'));
            if ($status === 'pending') $pendingSeen = true;
            $actor = isset($c['by']) ? User::whereHas('employee', fn ($q) => $q->where('name', $c['by']))->value('id') : null;
            $mgr = $role === 'manager' ? User::where('employee_id', Employee::whereKey($l->employee_id)->value('manager_id'))->value('id') : null;
            RequestStep::create(['subject_type' => $l->getMorphClass(), 'subject_id' => $l->id, 'level' => $i + 1, 'role_key' => $role, 'user_id' => $mgr,
                'role_ar' => $c['role_ar'] ?? self::LEVEL[$role][0], 'role_en' => $c['role_en'] ?? self::LEVEL[$role][1], 'status' => $status, 'acted_by' => $actor,
                'activated_at' => $status === 'pending' ? $l->created_at : null, 'decided_at' => isset($c['at']) ? $c['at'] : null]);
        }
    }
}
