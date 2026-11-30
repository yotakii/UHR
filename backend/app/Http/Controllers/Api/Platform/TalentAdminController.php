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
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('reference', 'ilike', "%{$q}%")->orWhereHas('profile', fn ($p) => $p->where('name', 'ilike', "%{$q}%")->orWhere('name_en', 'ilike', "%{$q}%")->orWhere('phone', 'ilike', "%{$q}%"))
                ->orWhereHas('user', fn ($u) => $u->where('email', 'ilike', "%{$q}%"))))
            ->latest('id')->limit(300)->get();
        // الملفات: المميّزون أولاً ثم الأحدث تحديثاً
        $profiles = TalentProfile::with('user')->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('name', 'ilike', "%{$q}%")->orWhere('name_en', 'ilike', "%{$q}%")
                ->orWhereHas('user', fn ($u) => $u->where('email', 'ilike', "%{$q}%"))))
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
        ]]);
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
        $s = $request->validate(['status' => ['nullable', 'in:pending,approved,rejected,all']])['status'] ?? 'pending';
        $rows = \App\Models\TalentEmployerRequest::with('company')->when($s !== 'all', fn ($q) => $q->where('status', $s))->latest('id')->limit(300)->get();
        return response()->json(['data' => $rows->map(fn ($r) => \App\Services\Talent\Employers::row($r))->values(), 'pending' => \App\Models\TalentEmployerRequest::where('status', 'pending')->count()]);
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
