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
