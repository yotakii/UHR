<?php

namespace App\Services\Talent;

use App\Exceptions\ApiException;
use App\Models\Candidate;
use App\Models\Company;
use App\Models\Employee;
use App\Models\ExchangeRate;
use App\Models\Offer;
use App\Models\TalentAgreement;
use App\Models\TalentFee;
use App\Models\TalentIntro;
use App\Models\TalentPlacement;
use App\Models\User;
use App\Support\Audit;
use App\Support\L;
use App\Support\Notify;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * التوظيف والعمولات (UHR TALENT 29d): عند اكتمال قرار التعيين F-31 لمتقدم جاء من تعارف مقبول يُسجَّل «توظيف» تلقائياً
 * بدليله (توقيع العرض + رقم القرار + قيد السجل)، ويُحتسب الرسم على الجهة حسب اتفاقيتها إن تم داخل فترة الحماية.
 * متابعة الاستمرار 30/90/180 من ملف الموظف نفسه؛ ترك العمل قبل نهاية الضمان يُلغي الرسم (ضمان الاستبدال).
 * لا يُحصَّل أي مبلغ من صاحب الملف (BR-03).
 */
class Placements
{
    public const CHECKPOINTS = [30, 90, 180];

    /** الاتفاقية السارية للجهة: المحفوظة أو الافتراضية من إعداد المنصة */
    public static function agreement(int $companyId): array
    {
        $d = Passport::cfg()['commission'];
        $a = TalentAgreement::where('company_id', $companyId)->first();
        return $a ? ['fee_model' => $a->fee_model, 'fee_value' => $a->fee_value, 'cap' => (float) $a->cap, 'currency' => $a->currency, 'protection_days' => $a->protection_days,
            'guarantee_days' => $a->guarantee_days, 'payment_days' => (int) $d['payment_days'], 'custom' => true, 'note' => $a->note]
            : ['fee_model' => $d['fee_model'], 'fee_value' => (float) $d['fee_value'], 'cap' => (float) $d['cap'], 'currency' => $d['currency'], 'protection_days' => (int) $d['protection_days'],
            'guarantee_days' => (int) $d['guarantee_days'], 'payment_days' => (int) $d['payment_days'], 'custom' => false, 'note' => null];
    }

    public function saveAgreement(int $companyId, User $admin, array $in): array
    {
        $d = Validator::make($in, ['fee_model' => ['required', Rule::in(['percent', 'fixed'])], 'fee_value' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'cap' => ['nullable', 'numeric', 'min:0'], 'currency' => ['required', 'regex:/^[A-Z]{3}$/'], 'protection_days' => ['required', 'integer', 'between:0,730'],
            'guarantee_days' => ['required', 'integer', 'between:0,365'], 'note' => ['nullable', 'string', 'max:500']])->validate();
        if ($d['fee_model'] === 'percent' && $d['fee_value'] > 100) throw ApiException::field('fee_value', L::t('النسبة لا تتجاوز 100%.', 'The percentage cannot exceed 100%.'), 'percent');
        Company::findOrFail($companyId);
        $before = self::agreement($companyId);
        TalentAgreement::updateOrCreate(['company_id' => $companyId], $d + ['cap' => $d['cap'] ?? 0, 'updated_by' => $admin->id]);
        Audit::record('talent.agreement', null, $before, ['company' => $companyId] + $d);
        return self::agreement($companyId);
    }

    /** يُستدعى من AppointmentFlow::hire داخل Tenant الجهة */
    public static function onHire(Candidate $c, Employee $emp, ?Offer $o): ?TalentPlacement
    {
        $i = TalentIntro::where('candidate_id', $c->id)->where('status', 'accepted')->latest('id')->first();
        if (! $i || TalentPlacement::where('talent_intro_id', $i->id)->exists()) return null;
        return app(self::class)->record($i, [
            'source' => 'hire', 'monthly_salary' => (float) ($o?->total() ?? $emp->salary ?? 0), 'salary_currency' => trim((string) ($o?->currency ?? $emp->currency ?? 'USD')),
            'start_date' => $emp->hire_date instanceof \DateTimeInterface ? $emp->hire_date->format('Y-m-d') : (string) $emp->hire_date, 'employee_id' => $emp->id,
            'evidence' => ['offer_signed_at' => $o?->responded_at?->toIso8601String(), 'decision_no' => $c->appointment?->decision_no, 'employee_code' => $emp->code],
        ], auth()->user());
    }

    /** توظيف سجّلته المنصة يدوياً (جهة أبلغت أو ثبت التوظيف خارج النظام) لتعارف مقبول */
    public function manual(TalentIntro $i, User $admin, array $in): TalentPlacement
    {
        if ($i->status !== 'accepted') throw new ApiException(L::t('يُسجَّل التوظيف لتعارف مقبول فقط.', 'Placements are recorded for accepted introductions only.'), 'intro_state', 409);
        if (TalentPlacement::allCompanies()->where('talent_intro_id', $i->id)->exists()) throw new ApiException(L::t('سُجّل توظيف لهذا التعارف سابقاً.', 'A placement already exists for this introduction.'), 'placement_exists', 409);
        $d = Validator::make($in, ['monthly_salary' => ['required', 'numeric', 'min:1'], 'salary_currency' => ['required', 'regex:/^[A-Z]{3}$/'], 'start_date' => ['required', 'date'],
            'note' => ['required', 'string', 'min:10', 'max:500']])->validate();
        return Tenant::run($i->company_id, fn () => $this->record($i, ['source' => 'manual', 'monthly_salary' => (float) $d['monthly_salary'], 'salary_currency' => $d['salary_currency'],
            'start_date' => $d['start_date'], 'evidence' => ['note' => trim($d['note'])]], $admin));
    }

    private function record(TalentIntro $i, array $x, ?User $by): TalentPlacement
    {
        $ag = self::agreement($i->company_id);
        $start = \Illuminate\Support\Carbon::parse($x['start_date']);
        $protected = $i->responded_at && $start->lte($i->responded_at->copy()->addDays($ag['protection_days']));
        return DB::transaction(function () use ($i, $x, $by, $ag, $protected) {
            $p = TalentPlacement::create(['company_id' => $i->company_id, 'talent_intro_id' => $i->id, 'talent_profile_id' => $i->talent_profile_id, 'candidate_id' => $i->candidate_id,
                'employee_id' => $x['employee_id'] ?? null, 'source' => $x['source'], 'monthly_salary' => $x['monthly_salary'], 'salary_currency' => $x['salary_currency'], 'start_date' => $x['start_date'],
                'protected' => $protected, 'agreement' => $ag, 'evidence' => $x['evidence'], 'status' => 'active', 'checkpoints' => [], 'created_by' => $by?->id]);
            Intros::ledger($i, 'hired', $by?->id, ['source' => $x['source'], 'start' => $x['start_date'], 'protected' => $protected]);
            $fee = $protected ? $this->fee($p) : null;
            Audit::record('talent.placement', $p, null, ['intro' => $i->ref, 'protected' => $protected, 'fee' => $fee?->amount]);
            $co = Company::find($i->company_id);
            foreach (Employers::admins() as $uid) Tenant::run(null, fn () => Notify::user($uid, "توظيف عبر UHR TALENT: {$co->name_ar} — {$i->ref}".($protected ? ' (رسوم مستحقة)' : ' (خارج فترة الحماية)'), "Placement via UHR TALENT: {$co->name_en} — {$i->ref}", 'talent-fees'));
            if ($fee && $fee->amount !== null) Notify::hr("سُجّل توظيف عبر UHR TALENT ({$i->ref}) — رسم التوظيف {$fee->amount} {$fee->currency} حسب اتفاقيتكم، يُستحق في {$fee->due_on?->toDateString()}", "Placement via UHR TALENT ({$i->ref}) — fee {$fee->amount} {$fee->currency} due {$fee->due_on?->toDateString()}", 'talent');
            return $p;
        });
    }

    /** الرسم: الراتب السنوي محوَّلاً لعملة الاتفاقية بسعر صرف الجهة (يوم المباشرة) × النسبة، أو مبلغ ثابت، بحد السقف */
    private function fee(TalentPlacement $p): TalentFee
    {
        $ag = $p->agreement;
        $f = TalentFee::create(['company_id' => $p->company_id, 'talent_placement_id' => $p->id, 'ref' => 'TMP-'.bin2hex(random_bytes(6)), 'currency' => $ag['currency'], 'status' => 'needs_rate']);
        $f->update(['ref' => sprintf('FEE-%d-%05d', now()->year, $f->id)]);
        return $this->compute($f, null);
    }

    public function compute(TalentFee $f, ?float $manualRate): TalentFee
    {
        $p = $f->placement; $ag = $p->agreement;
        $annual = $p->monthly_salary * 12;
        $fx = $p->salary_currency === $ag['currency'] ? ['rate' => 1.0, 'date' => $p->start_date->toDateString(), 'from' => $p->salary_currency, 'source' => 'same']
            : ($manualRate ? ['rate' => $manualRate, 'date' => now()->toDateString(), 'from' => $p->salary_currency, 'source' => 'platform']
            : (($r = Tenant::run($p->company_id, fn () => ExchangeRate::lookup($p->salary_currency, $ag['currency'], $p->start_date->toDateString()))) ? $r + ['from' => $p->salary_currency, 'source' => 'company'] : null));
        if (! $fx && $ag['fee_model'] === 'percent') { $f->update(['status' => 'needs_rate', 'basis' => null, 'amount' => null, 'fx' => null]); return $f->refresh(); }
        $basis = $fx ? round($annual * (float) $fx['rate'], 2) : null;
        $amount = $ag['fee_model'] === 'percent' ? round($basis * $ag['fee_value'] / 100, 2) : (float) $ag['fee_value'];
        if (! empty($ag['cap']) && $ag['cap'] > 0) $amount = min($amount, (float) $ag['cap']);
        $f->update(['basis' => $basis, 'amount' => $amount, 'fx' => $fx, 'status' => in_array($f->status, ['needs_rate', 'due'], true) ? 'due' : $f->status,
            'due_on' => $f->due_on ?? now()->addDays((int) ($ag['payment_days'] ?? 30))->toDateString()]);
        return $f->refresh();
    }

    /** إجراءات المنصة على الرسم: فاتورة صادرة، سداد (يدوي)، إعفاء أو إلغاء بسبب، سعر صرف يدوي */
    public function act(TalentFee $f, User $admin, array $in): TalentFee
    {
        $d = Validator::make($in, ['action' => ['required', Rule::in(['invoice', 'paid', 'waive', 'rate'])], 'invoice_no' => ['required_if:action,invoice', 'nullable', 'string', 'max:60'],
            'paid_amount' => ['required_if:action,paid', 'nullable', 'numeric', 'min:0.01'], 'paid_reference' => ['required_if:action,paid', 'nullable', 'string', 'max:80'],
            'paid_on' => ['required_if:action,paid', 'nullable', 'date', 'before_or_equal:today'], 'note' => ['required_if:action,waive', 'nullable', 'string', 'min:10', 'max:500'],
            'rate' => ['required_if:action,rate', 'nullable', 'numeric', 'gt:0']])->validate();
        $before = $f->only(['status', 'amount', 'invoice_no', 'paid_amount']);
        $ok = ['invoice' => ['due'], 'paid' => ['due', 'invoiced'], 'waive' => ['needs_rate', 'due', 'invoiced'], 'rate' => ['needs_rate', 'due']][$d['action']];
        if (! in_array($f->status, $ok, true)) throw new ApiException(L::t('حالة الرسم لا تسمح بهذا الإجراء.', 'The fee state does not allow this.'), 'fee_state', 409);
        match ($d['action']) {
            'invoice' => $f->update(['status' => 'invoiced', 'invoice_no' => trim($d['invoice_no']), 'updated_by' => $admin->id]),
            'paid' => $f->update(['status' => 'paid', 'paid_amount' => (float) $d['paid_amount'], 'paid_reference' => trim($d['paid_reference']), 'paid_on' => $d['paid_on'], 'updated_by' => $admin->id]),
            'waive' => $f->update(['status' => 'waived', 'note' => trim($d['note']), 'updated_by' => $admin->id]),
            'rate' => $this->compute($f, (float) $d['rate']),
        };
        Audit::record('talent.fee_'.$d['action'], $f, $before, $f->refresh()->only(['status', 'amount', 'invoice_no', 'paid_amount']));
        return $f->refresh();
    }

    /** متابعة الاستمرار يومياً: نقاط 30/90/180 من حالة الموظف؛ الترك قبل نهاية الضمان ← الرسم يُلغى (ضمان الاستبدال) */
    public function sweep(): int
    {
        $n = 0;
        foreach (TalentPlacement::allCompanies()->with(['fee', 'employee' => fn ($q) => $q->withoutGlobalScopes()])->where('status', 'active')->get() as $p) {
            $days = (int) $p->start_date->diffInDays(now(), false);
            if ($days < 0) continue;
            $e = $p->employee;
            $left = $e && ($e->status === 'terminated' || ($e->end_date && $e->end_date->lte(now())));
            $cp = $p->checkpoints ?? [];
            foreach (self::CHECKPOINTS as $k) if ($days >= $k && ! isset($cp[(string) $k])) $cp[(string) $k] = ['at' => now()->toDateString(), 'active' => ! $left && (bool) $e];
            $upd = ['checkpoints' => $cp];
            if ($left) {
                $leftOn = $e->end_date?->toDateString() ?? now()->toDateString();
                $within = $p->start_date->copy()->addDays((int) ($p->agreement['guarantee_days'] ?? 0))->gte($leftOn);
                $upd += ['status' => 'left_early', 'left_on' => $leftOn];
                if ($within && $p->fee && ! in_array($p->fee->status, ['credited', 'waived'], true)) {
                    $wasPaid = $p->fee->status === 'paid';
                    $p->fee->update(['status' => 'credited', 'note' => 'ضمان الاستبدال: ترك العمل في '.$leftOn.' قبل نهاية فترة الضمان'.($wasPaid ? ' — يُرد المبلغ أو يُقدَّم مرشح بديل' : '')]);
                    Tenant::run($p->company_id, fn () => Notify::hr("أُلغي رسم التوظيف {$p->fee->ref} وفق ضمان الاستبدال (ترك العمل قبل نهاية الضمان)", "Fee {$p->fee->ref} credited under the replacement guarantee", 'talent'));
                }
                if (! $within && $days >= 180) $upd['status'] = 'completed';
            } elseif ($days >= max(self::CHECKPOINTS)) $upd['status'] = 'completed';
            $p->update($upd); $n++;
        }
        return $n;
    }

    public static function row(TalentPlacement $p, bool $platform = true): array
    {
        $i = $p->intro; $f = $p->fee;
        $out = ['id' => $p->id, 'intro' => $i?->ref, 'source' => $p->source, 'start_date' => $p->start_date->toDateString(), 'protected' => $p->protected, 'status' => $p->status,
            'checkpoints' => $p->checkpoints ?? [], 'left_on' => $p->left_on?->toDateString(), 'agreement' => $p->agreement,
            'fee' => $f ? ['id' => $f->id, 'ref' => $f->ref, 'amount' => $f->amount, 'currency' => $f->currency, 'status' => $f->status, 'due_on' => $f->due_on?->toDateString(),
                'invoice_no' => $f->invoice_no, 'paid_amount' => $f->paid_amount, 'paid_on' => $f->paid_on?->toDateString(), 'note' => $f->note] : null];
        if ($platform) $out += ['monthly_salary' => $p->monthly_salary, 'salary_currency' => $p->salary_currency, 'evidence' => $p->evidence,
            'basis' => $f?->basis, 'fx' => $f?->fx, 'alias' => 'TAL-'.str_pad((string) $p->talent_profile_id, 5, '0', STR_PAD_LEFT)];
        return $out;
    }

    /** مؤشرات المنصة: المؤشر الأعلى = توظيفات استمرت 90 يوماً */
    public static function kpis(): array
    {
        $profiles = \App\Models\TalentProfile::query();
        $published = (clone $profiles)->where('status', 'published')->count();
        $verified = \App\Models\TalentVerification::allCompanies()->where('status', 'verified')->distinct()->count('talent_profile_id');
        $intros = TalentIntro::allCompanies();
        $sent = (clone $intros)->count(); $answered = (clone $intros)->whereIn('status', ['accepted', 'declined'])->count(); $accepted = (clone $intros)->where('status', 'accepted')->count();
        $pl = TalentPlacement::allCompanies()->with("intro")->get();
        $ret90 = $pl->filter(fn ($p) => ($p->checkpoints['90']['active'] ?? false))->count();
        $reached90 = $pl->filter(fn ($p) => isset($p->checkpoints['90']))->count();
        $firstIntro = DB::table('talent_intros')->join('talent_profiles', 'talent_profiles.id', '=', 'talent_intros.talent_profile_id')->whereNotNull('talent_profiles.published_at')
            ->selectRaw('talent_intros.talent_profile_id, min(talent_intros.created_at) as first, min(talent_profiles.published_at) as pub')->groupBy('talent_intros.talent_profile_id')->get();
        $toHire = $pl->map(fn ($p) => $p->intro && $p->intro->responded_at ? max(0, (int) floor($p->intro->responded_at->copy()->startOfDay()->diffInDays($p->start_date, false))) : null)->filter(fn ($x) => $x !== null);
        $fees = TalentFee::allCompanies()->get();
        return ['profiles' => (clone $profiles)->count(), 'published' => $published, 'verified' => $verified, 'verified_pct' => $published ? round(100 * $verified / max(1, $published)) : 0,
            'employers' => TalentIntro::allCompanies()->distinct()->count('company_id'), 'intros' => $sent, 'accept_pct' => $answered ? round(100 * $accepted / $answered) : 0,
            'days_to_first_intro' => $firstIntro->count() ? round($firstIntro->avg(fn ($r) => max(0, (strtotime($r->first) - strtotime($r->pub)) / 86400)), 1) : null,
            'placements' => $pl->count(), 'days_to_hire' => $toHire->count() ? round($toHire->avg(), 1) : null,
            'retained_90' => $ret90, 'retention_90_pct' => $reached90 ? round(100 * $ret90 / $reached90) : null,
            'fees' => $fees->groupBy('currency')->map(fn ($g) => ['due' => round($g->whereIn('status', ['due', 'invoiced'])->sum('amount'), 2), 'paid' => round($g->where('status', 'paid')->sum('paid_amount'), 2)])->all(),
            'needs_rate' => $fees->where('status', 'needs_rate')->count()];
    }
}
