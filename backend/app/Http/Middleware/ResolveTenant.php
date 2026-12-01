<?php

namespace App\Http\Middleware;

use App\Support\L;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * الشركة الحالية = شركة المستخدم المسجّل (موظف/HR). المتقدم ومدير المنصة والزائر بلا شركة،
 * والطلبات العامة تحدد الشركة من الشاغر أو slug صراحةً (SRS §10.3).
 * الحساب الموقوف (انتهت خدمته، عُطّل، أو عُلّقت شركته) تنتهي جلسته عند أول طلب (M11، D-14).
 * الشركة التجريبية: بعد نهاية المدة «قراءة فقط» (لا إضافة ولا تعديل)، ثم «مقفلة» (الدخول وشاشة القفل فقط) — البيانات لا تُحذف.
 */
class ResolveTenant
{
    /** طلبات تبقى متاحة في «قراءة فقط»: الدخول والخروج، القناة الحية، التحقق لعرض الرواتب، الطباعة، قراءة الإشعارات، تفضيلات الحساب */
    private const READ_ONLY_ALLOWED = ['api/auth/*', 'api/broadcasting/*', 'api/me/mfa*', 'api/print/*', 'api/notices*', 'api/me/account'];

    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if ($u && $u->loadMissing(['employee', 'company'])->blocked()) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) { $request->session()->invalidate(); $request->session()->regenerateToken(); }
            return response()->json(['message' => L::t('انتهت جلستك — هذا الحساب موقوف.', 'Your session has ended — this account is disabled.'), 'code' => 'blocked'], 401);
        }
        $trial = $u?->company?->trialStatus();
        if ($trial === 'locked' && ! $request->is('api/auth/*', 'api/broadcasting/*')) {
            return response()->json(['message' => L::t('انتهت الفترة التجريبية لهذه الشركة. بياناتكم محفوظة، وللاستمرار تواصلوا مع فريق UHR.', 'This company\'s trial has ended. Your data is kept; contact the UHR team to continue.'), 'code' => 'trial_locked'], 403);
        }
        if ($trial === 'read_only' && ! $request->isMethodSafe() && ! $request->is(...self::READ_ONLY_ALLOWED)) {
            return response()->json(['message' => L::t('انتهت الفترة التجريبية — النظام الآن للعرض فقط. للاستمرار تواصلوا مع فريق UHR.', 'The trial has ended — the system is now view-only. Contact the UHR team to continue.'), 'code' => 'trial_read_only'], 403);
        }
        return Tenant::run($u?->company_id, fn () => $next($request));
    }
}
