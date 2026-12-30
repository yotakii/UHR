<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Models\TalentPremiumRequest;
use App\Models\TalentProfile;
use App\Services\Talent\Passport;
use App\Services\Talent\Premium;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** لوحة المنصة «UHR TALENT»: طلبات الاشتراك المميّز وتثبيت الدفع يدوياً، الملفات، والإعدادات (الباقات، الحساب البنكي، QR) */
class TalentAdminController extends Controller
{
    public function __construct(private Premium $premium) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['status' => ['nullable', 'in:pending,paid,rejected,cancelled,all'], 'q' => ['nullable', 'string', 'max:80']]);
        $status = $f['status'] ?? 'pending';
        $q = trim((string) ($f['q'] ?? ''));
        $reqs = TalentPremiumRequest::with(['profile.user', 'decider.employee'])->when($status !== 'all', fn ($x) => $x->where('status', $status))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('reference', 'ilike', \App\Support\Like::of($q))->orWhereHas('profile', fn ($p) => $p->where('name', 'ilike', \App\Support\Like::of($q))->orWhere('name_en', 'ilike', \App\Support\Like::of($q))->orWhere('phone', 'ilike', \App\Support\Like::of($q)))
                ->orWhereHas('user', fn ($u) => $u->where('email', 'ilike', \App\Support\Like::of($q)))))
            ->latest('id')->limit(300)->get();
        // الملفات: المميّزون أولاً ثم الأحدث تحديثاً
        $profiles = TalentProfile::with('user')->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('name', 'ilike', \App\Support\Like::of($q))->orWhere('name_en', 'ilike', \App\Support\Like::of($q))
                ->orWhereHas('user', fn ($u) => $u->where('email', 'ilike', \App\Support\Like::of($q)))))
            ->orderByRaw('(premium_until is not null and premium_until > now()) desc')->latest('updated_at')->limit(300)->get();
        $month = now()->startOfMonth();
        return response()->json(['data' => [
            'requests' => $reqs->map(fn ($r) => Premium::row($r))->values(),
            'profiles' => $profiles->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'name_en' => $p->name_en, 'email' => $p->user?->email, 'headline' => $p->headline,
                'governorate' => $p->governorate, 'status' => $p->status, 'completeness' => $p->completeness, 'premium' => $p->isPremium(),
                'premium_until' => $p->premium_until?->toIso8601String(), 'updated_at' => $p->updated_at?->toIso8601String()])->values(),
            'counts' => ['pending' => TalentPremiumRequest::where('status', 'pending')->count(), 'profiles' => TalentProfile::count(),
                'published' => TalentProfile::where('status', 'published')->count(), 'premium' => TalentProfile::where('premium_until', '>', now())->count(),
                'paid_month' => TalentPremiumRequest::where('status', 'paid')->where('decided_at', '>=', $month)->selectRaw('currency, sum(paid_amount) as total')->groupBy('currency')->pluck('total', 'currency')],
            'governorates' => Passport::governorates(),
            // أسباب حذف الملفات خلال 90 يوماً (للمنصة فقط)
            'deletions' => self::deletions(),
        ]]);
    }

    private static function deletions(): array
    {
        $rows = \App\Models\AuditLog::where('action', 'talent.deleted')->where('at', '>=', now()->subDays(90))->latest('at')->get(['after', 'at']);
        $labels = collect(Passport::cfg()['delete_reasons'])->keyBy('key');
        $by = $rows->groupBy(fn ($r) => $r->after['reason'] ?? 'unknown')->map->count();
        return ['total' => $rows->count(),
            'reasons' => $by->map(fn ($n, $k) => ['key' => $k, 'ar' => $labels[$k]['ar'] ?? 'غير محدد', 'en' => $labels[$k]['en'] ?? 'Not given', 'count' => $n])->sortByDesc('count')->values(),
            'notes' => $rows->filter(fn ($r) => ! empty($r->after['note']))->take(10)->map(fn ($r) => ['reason' => $r->after['reason'] ?? null, 'note' => $r->after['note'], 'at' => $r->at?->toIso8601String()])->values()];
    }

    public function decide(Request $request, int $id): JsonResponse
    {
        $r = $this->premium->decide(TalentPremiumRequest::findOrFail($id), $request->user(), $request->all());
        return response()->json(['data' => Premium::row($r->load(['profile.user', 'decider.employee']))]);
    }

    public function revoke(Request $request, int $id): JsonResponse
    {
        $this->premium->revoke(TalentProfile::findOrFail($id), $request->user(), (string) $request->input('reason'));
        return response()->json(['ok' => true]);
    }

    // 29b — تسجيل جهات التوظيف وسجل التعارف
    public function employers(Request $request): JsonResponse
    {
        $v = $request->validate(['status' => ['nullable', 'in:open,pending,reviewing,info,approved,rejected,all'], 'q' => ['nullable', 'string', 'max:100']]);
        $s = $v['status'] ?? 'open';
        $q = trim((string) ($v['q'] ?? ''));
        $rows = \App\Models\TalentEmployerRequest::with('company')
            ->when($s === 'open', fn ($x) => $x->whereIn('status', \App\Models\TalentEmployerRequest::OPEN))
            ->when(! in_array($s, ['open', 'all'], true), fn ($x) => $x->where('status', $s))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('ref', 'ilike', \App\Support\Like::of($q))->orWhere('name_ar', 'ilike', \App\Support\Like::of($q))->orWhere('name_en', 'ilike', \App\Support\Like::of($q))->orWhere('email', 'ilike', \App\Support\Like::of($q))))
            ->latest('id')->limit(300)->get();
        return response()->json(['data' => $rows->map(fn ($r) => \App\Services\Talent\Employers::row($r))->values(),
            'pending' => \App\Models\TalentEmployerRequest::whereIn('status', ['pending', 'reviewing'])->count()]);
    }

    public function reviewEmployer(Request $request, \App\Services\Talent\Employers $employers, int $id): JsonResponse
    {
        return response()->json(['data' => \App\Services\Talent\Employers::row($employers->review(\App\Models\TalentEmployerRequest::findOrFail($id), $request->user()))]);
    }

    public function infoEmployer(Request $request, \App\Services\Talent\Employers $employers, int $id): JsonResponse
    {
        $v = $request->validate(['note' => ['required', 'string', 'max:1000']]);
        return response()->json(['data' => \App\Services\Talent\Employers::row($employers->askInfo(\App\Models\TalentEmployerRequest::findOrFail($id), $request->user(), $v['note']))]);
    }

    public function approveEmployer(Request $request, \App\Services\Talent\Employers $employers, \App\Services\Platform\CompanyProvisioner $prov, int $id): JsonResponse
    {
        $r = $employers->approve(\App\Models\TalentEmployerRequest::findOrFail($id), $request->user(), $request->all(), $prov);
        return response()->json(['data' => ['slug' => $r['company']->slug, 'link' => $r['link']]]);
    }

    public function rejectEmployer(Request $request, \App\Services\Talent\Employers $employers, int $id): JsonResponse
    {
        $employers->reject(\App\Models\TalentEmployerRequest::findOrFail($id), $request->user(), (string) $request->input('note'));
        return response()->json(['ok' => true]);
    }

    public function ledger(): JsonResponse
    {
        $rows = \App\Models\TalentLedger::latest('id')->limit(200)->get();
        $companies = \App\Models\Company::whereIn('id', $rows->pluck('company_id')->filter()->unique())->get(['id', 'name_ar', 'name_en'])->keyBy('id');
        return response()->json(['data' => $rows->map(fn ($r) => ['id' => $r->id, 'event' => $r->event, 'intro' => $r->payload['intro'] ?? null, 'at' => $r->at->toIso8601String(),
            'company' => ($c = $companies[$r->company_id] ?? null) ? ['ar' => $c->name_ar, 'en' => $c->name_en] : null, 'profile' => $r->talent_profile_id ? 'TAL-'.str_pad((string) $r->talent_profile_id, 5, '0', STR_PAD_LEFT) : null,
            'hash' => substr($r->hash, 0, 12)])->values(), 'verify' => \App\Services\Talent\Intros::verifyLedger(),
            'stats' => ['sent' => \App\Models\TalentIntro::allCompanies()->count(), 'accepted' => \App\Models\TalentIntro::allCompanies()->where('status', 'accepted')->count(),
                'declined' => \App\Models\TalentIntro::allCompanies()->where('status', 'declined')->count(), 'open' => \App\Models\TalentIntro::allCompanies()->whereIn('status', \App\Models\TalentIntro::OPEN)->count()]]);
    }

    // 29d — التوظيفات والرسوم والاتفاقيات والمؤشرات
    public function commissions(Request $request): JsonResponse
    {
        $s = $request->validate(['status' => ['nullable', 'in:open,needs_rate,due,invoiced,paid,credited,waived,all']])['status'] ?? 'open';
        $rows = \App\Models\TalentPlacement::allCompanies()->with(['intro', 'fee', 'company'])->latest('id')->limit(300)->get()
            ->filter(fn ($p) => $s === 'all' || ($s === 'open' ? in_array($p->fee?->status, ['needs_rate', 'due', 'invoiced'], true) || ! $p->fee && $p->status === 'active' : $p->fee?->status === $s));
        $pending = \App\Models\TalentIntro::allCompanies()->with(['company', 'jobOpening' => fn ($q) => $q->withoutGlobalScopes()])->where('status', 'accepted')
            ->whereNotIn('id', \App\Models\TalentPlacement::allCompanies()->select('talent_intro_id'))->latest('id')->limit(100)->get();
        return response()->json(['data' => $rows->map(fn ($p) => \App\Services\Talent\Placements::row($p) + ['company' => ['id' => $p->company_id, 'ar' => $p->company?->name_ar, 'en' => $p->company?->name_en]])->values(),
            'accepted' => $pending->map(fn ($i) => ['id' => $i->id, 'ref' => $i->ref, 'company' => ['ar' => $i->company?->name_ar, 'en' => $i->company?->name_en], 'job' => $i->jobOpening ? ['ar' => $i->jobOpening->title_ar, 'en' => $i->jobOpening->title_en] : null,
                'salary_min' => $i->salary_min, 'salary_max' => $i->salary_max, 'currency' => $i->currency, 'responded_at' => $i->responded_at?->toIso8601String()])->values(),
            'kpis' => \App\Services\Talent\Placements::kpis()]);
    }

    public function feeAction(Request $request, \App\Services\Talent\Placements $pl, int $id): JsonResponse
    {
        $f = $pl->act(\App\Models\TalentFee::allCompanies()->with('placement')->findOrFail($id), $request->user(), $request->all());
        return response()->json(['data' => ['status' => $f->status, 'amount' => $f->amount]]);
    }

    public function manualPlacement(Request $request, \App\Services\Talent\Placements $pl, int $id): JsonResponse
    {
        $p = $pl->manual(\App\Models\TalentIntro::allCompanies()->findOrFail($id), $request->user(), $request->all());
        return response()->json(['data' => ['id' => $p->id, 'protected' => $p->protected]], 201);
    }

    public function agreements(): JsonResponse
    {
        $ids = \App\Models\Company::where(fn ($q) => $q->where('plan', 'talent')->orWhereIn('id', \App\Models\TalentIntro::allCompanies()->select('company_id'))->orWhereIn('id', \App\Models\TalentAgreement::select('company_id')))->orderBy('name_ar')->get(['id', 'name_ar', 'name_en', 'plan']);
        return response()->json(['data' => $ids->map(fn ($c) => ['id' => $c->id, 'name' => ['ar' => $c->name_ar, 'en' => $c->name_en], 'plan' => $c->plan, 'agreement' => \App\Services\Talent\Placements::agreement($c->id)])->values(),
            'defaults' => \App\Services\Talent\Passport::cfg()['commission']]);
    }

    public function saveAgreement(Request $request, \App\Services\Talent\Placements $pl, int $id): JsonResponse
    {
        return response()->json(['data' => $pl->saveAgreement($id, $request->user(), $request->all())]);
    }

    // 29e — تقرير مجمّع بلا بيانات فردية (للجهات الرسمية والمانحين)
    public function reports(Request $request)
    {
        $by = $request->validate(['by' => ['nullable', 'in:governorate,major'], 'export' => ['nullable', 'boolean']])['by'] ?? 'governorate';
        $r = \App\Services\Talent\Windows::report($by);
        if (! $request->boolean('export')) return response()->json(['data' => $r]);
        \App\Support\Audit::record('platform.talent_report', null, null, ['by' => $by]);
        $path = storage_path('app/private/tmp/talent-report-'.\Illuminate\Support\Str::random(8).'.xlsx');
        @mkdir(dirname($path), 0775, true);
        $w = new \OpenSpout\Writer\XLSX\Writer(); $w->openToFile($path);
        $w->addRow(\OpenSpout\Common\Entity\Row::fromValues([$by === 'governorate' ? 'المحافظة' : 'التخصص', 'ملفات منشورة', 'وصلها طلب تعارف', 'قبلت تعارفاً', 'توظيفات']));
        foreach ($r['rows'] as $x) $w->addRow(\OpenSpout\Common\Entity\Row::fromValues($x['suppressed'] ? [$x['group']['ar'], '< '.$r['k'], '', '', ''] : [$x['group']['ar'], $x['profiles'], $x['with_intro'], $x['accepted'], $x['hired']]));
        $w->addRow(\OpenSpout\Common\Entity\Row::fromValues(["المجموعات الأصغر من {$r['k']} مخفية لحماية الخصوصية"]));
        $w->close();
        return response()->download($path, "uhr-talent-report-{$by}.xlsx")->deleteFileAfterSend();
    }

    public function settings(): JsonResponse
    {
        return response()->json(['data' => Passport::cfg(), 'defaults' => \App\Support\Settings::PLATFORM_DEFAULTS['talent'], 'ready' => Premium::ready()]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $this->premium->saveSettings($request->all());
        return $this->settings();
    }

    public function qr(Request $request): JsonResponse
    {
        $this->premium->setQr($request->file('qr'), $request->user());
        return $this->settings();
    }
}
