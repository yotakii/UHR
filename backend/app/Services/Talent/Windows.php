<?php

namespace App\Services\Talent;

use App\Exceptions\ApiException;
use App\Models\Company;
use App\Models\TalentAssessment;
use App\Models\TalentCohort;
use App\Models\TalentCohortMember;
use App\Models\TalentFee;
use App\Models\TalentIntro;
use App\Models\TalentPlacement;
use App\Models\TalentProfile;
use App\Models\TalentVerification;
use App\Models\TalentWindow;
use App\Models\User;
use App\Services\Codes\CodeCatalog;
use App\Support\Audit;
use App\Support\L;
use App\Support\Notify;
use App\Support\Tenant;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * UHR TALENT (29e): نوافذ التوظيف (حملة لدفعات المؤسسة بتواريخ وقطاعات، ووصول مبكر معلن لشركاء)،
 * تقييمات الكفاءة V3، لوحة نتائج المؤسسة لكل دفعة، وتقارير المنصة المجمّعة بلا بيانات فردية (k ≥ حد الإعداد).
 */
class Windows
{
    // ─── المؤسسة (داخل Tenant) ───

    public function save(?TalentWindow $w, User $u, array $in): TalentWindow
    {
        $d = Validator::make($in, ['title' => ['required', 'string', 'min:5', 'max:160'], 'description' => ['nullable', 'string', 'max:2000'],
            'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after_or_equal:starts_on'], 'cohort_ids' => ['required', 'array', 'min:1'], 'cohort_ids.*' => ['integer'],
            'sectors' => ['present', 'array'], 'sectors.*' => [Rule::in(Employers::SECTORS)], 'early_days' => ['required', 'integer', 'between:0,30'],
            'partner_ids' => ['present', 'array', 'max:50'], 'partner_ids.*' => ['integer']])->validate();
        if (TalentCohort::whereIn('id', $d['cohort_ids'])->count() !== count(array_unique($d['cohort_ids']))) throw ApiException::field('cohort_ids', L::t('اختر دفعات من مؤسستك.', 'Choose cohorts of your institution.'), 'cohorts');
        $d['partner_ids'] = Company::whereIn('id', $d['partner_ids'])->where('status', 'active')->where('plan', '!=', 'institute')->pluck('id')->all();
        if ($d['early_days'] > 0 && ! $d['partner_ids']) throw ApiException::field('partner_ids', L::t('الوصول المبكر يحتاج جهة شريكة واحدة على الأقل.', 'Early access needs at least one partner employer.'), 'partners');
        if ($w) {
            if ($w->status === 'closed') throw new ApiException(L::t('النافذة مغلقة.', 'The window is closed.'), 'closed', 409);
            $w->update($d); return $w->refresh();
        }
        $w = TalentWindow::create($d + ['status' => 'draft', 'created_by' => $u->id]);
        Audit::record('talent.window_created', $w);
        return $w;
    }

    public function status(TalentWindow $w, string $to): TalentWindow
    {
        if (! in_array($to, ['published', 'closed', 'draft'], true)) throw new ApiException('', 'status', 422);
        if ($to === 'published' && $w->ends_on->lt(now()->startOfDay())) throw new ApiException(L::t('تاريخ انتهاء النافذة مضى.', 'The window end date has passed.'), 'ended', 409);
        $w->update(['status' => $to]);
        Audit::record('talent.window_'.$to, $w);
        if ($to === 'published') $this->notify($w->refresh());
        return $w->refresh();
    }

    /** خريجو النافذة: أعضاء دفعاتها الذين أنشؤوا ملفاتهم ونشروها */
    public static function profileIds(TalentWindow $w): array
    {
        return TalentCohortMember::allCompanies()->where('company_id', $w->company_id)->whereIn('talent_cohort_id', $w->cohort_ids ?? [])->whereNotNull('talent_profile_id')->pluck('talent_profile_id')->unique()->values()->all();
    }

    /** يُرى للجهة: منشورة وجارية (أو قادمة خلال الوصول المبكر لشريك) */
    public static function visibleFor(int $companyId): array
    {
        $today = now()->toDateString();
        return TalentWindow::allCompanies()->where('status', 'published')->where('ends_on', '>=', $today)->get()
            ->filter(fn ($w) => $w->starts_on->toDateString() <= $today || (in_array($companyId, $w->partner_ids ?? [], true) && $w->starts_on->copy()->subDays($w->early_days)->toDateString() <= $today))
            ->values()->all();
    }

    /** إشعار الجهات: الشركاء عند بدء الوصول المبكر، والجميع عند الافتتاح (أمر talent:sweep) */
    public function notify(TalentWindow $w): void
    {
        $today = now()->toDateString();
        $inst = Company::find($w->company_id);
        if ($w->status !== 'published' || $w->ends_on->toDateString() < $today) return;
        if ($w->early_days > 0 && ! $w->early_notified_at && $w->starts_on->copy()->subDays($w->early_days)->toDateString() <= $today && $w->starts_on->toDateString() > $today) {
            foreach ($w->partner_ids ?? [] as $cid) Tenant::run($cid, fn () => Notify::hr("وصول مبكر لجهتكم: نافذة توظيف «{$w->title}» من {$inst->name_ar} — تبدأ للجميع في {$w->starts_on->toDateString()}", "Early access: hiring window «{$w->title}» by {$inst->name_en}", 'talent-window'));
            $w->update(['early_notified_at' => now()]);
        }
        if (! $w->opened_notified_at && $w->starts_on->toDateString() <= $today) {
            $n = count(self::profileIds($w));
            foreach (Company::where('status', 'active')->where('plan', '!=', 'institute')->pluck('id') as $cid) {
                Tenant::run($cid, fn () => Notify::hr("افتُتحت نافذة توظيف «{$w->title}» من {$inst->name_ar} حتى {$w->ends_on->toDateString()}".($n ? " — {$n} خريجاً بملفات منشورة" : ''), "Hiring window «{$w->title}» by {$inst->name_en} is open until {$w->ends_on->toDateString()}", 'talent-window'));
            }
            $w->update(['opened_notified_at' => now()]);
        }
    }

    public function sweep(): int
    {
        $n = 0;
        foreach (TalentWindow::allCompanies()->where('status', 'published')->get() as $w) {
            if ($w->ends_on->lt(now()->startOfDay())) { $w->update(['status' => 'closed']); $n++; continue; }
            $this->notify($w);
        }
        return $n;
    }

    public static function row(TalentWindow $w, bool $owner = false): array
    {
        $inst = Company::find($w->company_id);
        $partners = Company::whereIn('id', $w->partner_ids ?? [])->get(['id', 'name_ar', 'name_en']);
        $today = now()->toDateString();
        $out = ['id' => $w->id, 'title' => $w->title, 'description' => $w->description, 'starts_on' => $w->starts_on->toDateString(), 'ends_on' => $w->ends_on->toDateString(),
            'status' => $w->status, 'phase' => $w->status !== 'published' ? $w->status : ($today < $w->starts_on->toDateString() ? 'upcoming' : ($today > $w->ends_on->toDateString() ? 'ended' : 'open')),
            'sectors' => $w->sectors ?? [], 'early_days' => $w->early_days, 'partners' => $partners->map(fn ($c) => ['id' => $c->id, 'ar' => $c->name_ar, 'en' => $c->name_en])->values(),
            'institution' => ['ar' => $inst?->name_ar, 'en' => $inst?->name_en], 'graduates' => count(self::profileIds($w))];
        if ($owner) $out += ['cohort_ids' => $w->cohort_ids ?? [], 'partner_ids' => $w->partner_ids ?? []];
        return $out;
    }

    /** التقييم V3: لخريج وثّقت المؤسسة مؤهله */
    public function assess(User $u, array $in): TalentAssessment
    {
        $d = Validator::make($in, ['profile_id' => ['required', 'integer'], 'skill' => ['required', 'string', 'min:2', 'max:80'], 'score' => ['required', 'integer', 'between:0,100'],
            'passed' => ['required', 'boolean'], 'assessed_on' => ['required', 'date', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:300']])->validate();
        if (! TalentVerification::where('talent_profile_id', $d['profile_id'])->where('status', 'verified')->exists()) throw ApiException::field('profile_id', L::t('يُقيَّم الخريجون الذين وثّقتم مؤهلاتهم فقط.', 'Only graduates whose qualification you verified can be assessed.'), 'not_verified');
        $a = TalentAssessment::create(['talent_profile_id' => $d['profile_id'], 'skill' => trim($d['skill']), 'score' => $d['score'], 'passed' => (bool) $d['passed'],
            'assessed_on' => $d['assessed_on'], 'note' => trim((string) ($d['note'] ?? '')) ?: null, 'status' => 'valid', 'created_by' => $u->id]);
        Audit::record('talent.assessed', $a, null, ['profile' => $a->talent_profile_id, 'skill' => $a->skill, 'score' => $a->score]);
        $p = TalentProfile::find($a->talent_profile_id);
        $inst = Company::find($a->company_id);
        if ($p) Tenant::run(null, fn () => Notify::user($p->user_id, "سجّلت {$inst->name_ar} تقييم كفاءة لك: {$a->skill} — {$a->score}/100", "{$inst->name_en} recorded an assessment: {$a->skill} — {$a->score}/100", 'talent'));
        return $a;
    }

    public function revokeAssessment(TalentAssessment $a): void { $a->update(['status' => 'revoked']); Audit::record('talent.assessment_revoked', $a); }

    /** شارات V3 السارية لملف */
    public static function assessments(TalentProfile $p): array
    {
        $rows = TalentAssessment::allCompanies()->where('talent_profile_id', $p->id)->where('status', 'valid')->where('passed', true)->latest('assessed_on')->get();
        if ($rows->isEmpty()) return [];
        $names = Company::whereIn('id', $rows->pluck('company_id'))->get(['id', 'name_ar', 'name_en'])->keyBy('id');
        return $rows->map(fn ($a) => ['level' => 'V3', 'skill' => $a->skill, 'score' => $a->score, 'on' => $a->assessed_on->toDateString(), 'by' => ['ar' => $names[$a->company_id]->name_ar ?? '', 'en' => $names[$a->company_id]->name_en ?? '']])->values()->all();
    }

    /** لوحة نتائج المؤسسة: لكل دفعة من القائمة حتى الاستمرار 90 يوماً — أرقام مجمّعة */
    public static function outcomes(): array
    {
        $out = [];
        foreach (TalentCohort::withCount('members')->orderByDesc('year')->get() as $c) {
            $ids = TalentCohortMember::where('talent_cohort_id', $c->id)->whereNotNull('talent_profile_id')->pluck('talent_profile_id')->all();
            $ver = TalentVerification::whereIn('talent_profile_id', $ids)->where('status', 'verified')->distinct()->count('talent_profile_id');
            $pub = TalentProfile::whereIn('id', $ids)->where('status', 'published')->count();
            $intros = TalentIntro::allCompanies()->whereIn('talent_profile_id', $ids);
            $pl = TalentPlacement::allCompanies()->whereIn('talent_profile_id', $ids)->get();
            $out[] = ['id' => $c->id, 'name' => $c->name, 'year' => $c->year, 'members' => $c->members_count, 'claimed' => count($ids), 'verified' => $ver, 'published' => $pub,
                'intros' => (clone $intros)->count(), 'accepted' => (clone $intros)->where('status', 'accepted')->count(), 'hired' => $pl->count(),
                'retained_90' => $pl->filter(fn ($p) => $p->checkpoints['90']['active'] ?? false)->count()];
        }
        return $out;
    }

    /** تقرير المنصة المجمّع (للجهات الرسمية والمانحين): بلا بيانات فردية، والمجموعات الأصغر من k تُخفى */
    public static function report(string $by): array
    {
        $k = (int) (Passport::cfg()['reports']['k_min'] ?? 10);
        $profiles = TalentProfile::where('status', 'published')->get(['id', 'governorate', 'education']);
        $key = fn ($p) => $by === 'governorate' ? ($p->governorate ?: '—') : (collect($p->education ?? [])->sortByDesc(fn ($e) => Discovery::DEGREE_RANK[$e['degree']] ?? 0)->first()['major'] ?? '—');
        $groups = $profiles->groupBy($key);
        $intros = TalentIntro::allCompanies()->get(['talent_profile_id', 'status'])->groupBy('talent_profile_id');
        $hired = TalentPlacement::allCompanies()->pluck('talent_profile_id')->countBy();
        $rows = [];
        foreach ($groups as $g => $ps) {
            $ids = $ps->pluck('id');
            $n = $ps->count();
            $label = $by === 'governorate' ? (($x = CodeCatalog::GOVERNORATES[$g] ?? null) ? ['ar' => $x[0], 'en' => $x[1]] : ['ar' => '—', 'en' => '—']) : ['ar' => $g, 'en' => $g];
            if ($n < $k) { $rows[] = ['group' => $label, 'suppressed' => true]; continue; }
            $rows[] = ['group' => $label, 'suppressed' => false, 'profiles' => $n,
                'with_intro' => $ids->filter(fn ($id) => isset($intros[$id]))->count(),
                'accepted' => $ids->filter(fn ($id) => isset($intros[$id]) && $intros[$id]->contains('status', 'accepted'))->count(),
                'hired' => $ids->sum(fn ($id) => $hired[$id] ?? 0)];
        }
        usort($rows, fn ($a, $b) => ($b['profiles'] ?? -1) <=> ($a['profiles'] ?? -1));
        return ['k' => $k, 'rows' => $rows, 'total' => $profiles->count()];
    }
}
