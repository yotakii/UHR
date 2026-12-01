<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\TalentPremiumRequest;
use App\Models\TalentProfile;
use App\Services\Talent\Passport;
use App\Services\Talent\Premium;
use App\Support\Audit;
use App\Support\L;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** UHR TALENT (29a): الصفحة العامة /talent، التسجيل، و«جواز الموهبة» لصاحبه مع طلبات «الظهور المميّز» */
class TalentController extends Controller
{
    public function __construct(private Passport $passport, private Premium $premium) {}

    /** أرقام مجمّعة للصفحة العامة (بلا بيانات فردية) */
    public function landing(): JsonResponse
    {
        $cfg = Passport::cfg();
        return response()->json(['data' => [
            'enabled' => (bool) $cfg['enabled'], 'min_age' => (int) $cfg['min_age'],
            'stats' => ['published' => TalentProfile::where('status', 'published')->count(), 'governorates' => TalentProfile::where('status', 'published')->whereNotNull('governorate')->distinct()->count('governorate')],
            'premium' => Premium::ready($cfg), 'employers' => (bool) $cfg['intro']['open_registration'], 'sectors' => \App\Services\Talent\Employers::SECTORS,
            'governorates' => Passport::governorates(),
        ]]);
    }

    public function register(Request $request): JsonResponse
    {
        $u = $this->passport->register($request->all());
        Auth::login($u);
        $request->session()->regenerate();
        Audit::record('auth.login', $u);
        return response()->json(['user' => $u->refresh()->sessionPayload()], 201);
    }

    public function show(Request $request): JsonResponse
    {
        $u = $request->user();
        $p = $this->passport->forUser($u)?->load('user');
        $cfg = Passport::cfg();
        return response()->json(['data' => $p ? Passport::row($p) : null, 'premium' => $p ? Premium::client($p) : null,
            'options' => ['governorates' => Passport::governorates(), 'skills' => $cfg['skills'], 'degrees' => Passport::DEGREES, 'contracts' => Passport::CONTRACTS,
                'currencies' => Passport::SALARY_CURRENCIES, 'min_age' => (int) $cfg['min_age'], 'publish_min' => (int) $cfg['publish_min']],
            'account' => ['name' => $u->name, 'name_en' => $u->name_en, 'email' => $u->email]]);
    }

    public function start(Request $request): JsonResponse
    {
        $request->validate(['agree' => ['accepted'], 'adult' => ['accepted']]);
        $this->passport->start($request->user());
        return $this->show($request);
    }

    public function save(Request $request): JsonResponse
    {
        $v = $request->validate(['section' => ['required', 'string'], 'step' => ['nullable', 'integer', 'between:1,9'], 'data' => ['required', 'array']]);
        $this->passport->save($this->mine($request), $v['section'], $v['data'], $v['step'] ?? null);
        return $this->show($request);
    }

    public function step(Request $request): JsonResponse
    {
        $v = $request->validate(['step' => ['required', 'integer', 'between:1,9']]);
        $this->mine($request)->update(['step' => $v['step']]);
        return response()->json(['ok' => true]);
    }

    public function consents(Request $request): JsonResponse
    {
        $this->passport->consents($this->mine($request), $request->all());
        return $this->show($request);
    }

    public function publish(Request $request): JsonResponse
    {
        $v = $request->validate(['publish' => ['required', 'boolean']]);
        $this->passport->publish($this->mine($request), (bool) $v['publish']);
        return $this->show($request);
    }

    public function photo(Request $request): JsonResponse
    {
        $p = $this->mine($request);
        if ($request->hasFile('photo')) $this->passport->photo($p, $request->file('photo')); else $p->update(['photo_file_id' => null]);
        return $this->show($request);
    }

    public function cv(Request $request): JsonResponse
    {
        $this->passport->cv($this->mine($request), $request->file('cv'));
        return $this->show($request);
    }

    /** «تصدير بياناتي»: ملف Excel مقروء (ورقة لكل قسم) — لا ملف بيانات تقني */
    public function export(Request $request): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $p = $this->mine($request);
        Audit::record('talent.exported', $p);
        return response()->download(\App\Services\Talent\ProfileExport::file($p), 'UHR-my-profile.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    public function destroy(Request $request): JsonResponse
    {
        $v = $request->validate(['password' => ['required', 'string']]);
        $this->passport->destroy($this->mine($request), $request->user(), $v['password']);
        return response()->json(['ok' => true]);
    }

    public function requestPremium(Request $request): JsonResponse
    {
        $this->premium->request($this->mine($request), $request->user(), $request->only(['package', 'note']), $request->file('receipt'));
        return $this->show($request);
    }

    public function attachReceipt(Request $request, int $id): JsonResponse
    {
        $request->validate(['receipt' => ['required', 'file']]);
        $this->premium->attach($this->myRequest($request, $id), $request->file('receipt'), $request->input('note'));
        return $this->show($request);
    }

    public function cancelPremium(Request $request, int $id): JsonResponse
    {
        $this->premium->cancel($this->myRequest($request, $id));
        return $this->show($request);
    }

    // 29b — طلبات التعارف لصاحب الملف
    public function intros(Request $request, \App\Services\Talent\Intros $intros): JsonResponse
    {
        return response()->json(['data' => $intros->inbox($this->mine($request))]);
    }

    public function accept(Request $request, \App\Services\Talent\Intros $intros, int $id): JsonResponse
    {
        $p = $this->mine($request);
        $intros->accept($p, $this->myIntro($p, $id), $request->all());
        return response()->json(['data' => $intros->inbox($p->refresh())]);
    }

    public function decline(Request $request, \App\Services\Talent\Intros $intros, int $id): JsonResponse
    {
        $p = $this->mine($request);
        $intros->decline($p, $this->myIntro($p, $id), $request->all());
        return response()->json(['data' => $intros->inbox($p)]);
    }

    public function block(Request $request, \App\Services\Talent\Intros $intros): JsonResponse
    {
        $v = $request->validate(['company_id' => ['required', 'integer'], 'block' => ['required', 'boolean']]);
        $p = $this->mine($request);
        $intros->block($p, (int) $v['company_id'], (bool) $v['block']);
        return response()->json(['data' => $intros->inbox($p)]);
    }

    /** تسجيل جهة توظيف من البوابة (عام) */
    public function employer(Request $request, \App\Services\Talent\Employers $employers): JsonResponse
    {
        $employers->register($request->except('doc'), $request->file('doc'));
        return response()->json(['ok' => true], 201);
    }

    // 29c — توثيق المؤهل
    public function institutions(): JsonResponse
    {
        return response()->json(['data' => \App\Services\Talent\Institutes::directory()]);
    }

    public function verify(Request $request, \App\Services\Talent\Institutes $inst): JsonResponse
    {
        $inst->request($this->mine($request), $request->all());
        return $this->show($request);
    }

    public function cancelVerification(Request $request, \App\Services\Talent\Institutes $inst, int $id): JsonResponse
    {
        $inst->cancel($this->mine($request), $id);
        return $this->show($request);
    }

    /** نوافذ التوظيف المنشورة الجارية والقادمة (عام) — أرقام مجمّعة وقاعدة الوصول المبكر معلنة */
    public function windows(): JsonResponse
    {
        $rows = \App\Models\TalentWindow::allCompanies()->where('status', 'published')->where('ends_on', '>=', now()->toDateString())->orderBy('starts_on')->limit(20)->get();
        return response()->json(['data' => $rows->map(fn ($w) => \App\Services\Talent\Windows::row($w))->values()]);
    }

    /** رابط دعوة الدفعة: اسم المؤسسة والدفعة فقط */
    public function cohortInfo(string $token): JsonResponse
    {
        $c = \App\Services\Talent\Institutes::cohortByToken($token);
        if (! $c) return response()->json(['message' => \App\Support\L::t('رابط الدعوة غير صالح أو انتهى.', 'This invitation link is invalid or closed.'), 'code' => 'invalid'], 404);
        $co = \App\Models\Company::find($c->company_id);
        return response()->json(['data' => ['institution_id' => $c->company_id, 'institution' => ['ar' => $co->name_ar, 'en' => $co->name_en], 'cohort' => $c->name, 'program' => $c->program, 'year' => $c->year]]);
    }

    private function myIntro(TalentProfile $p, int $id): \App\Models\TalentIntro
    {
        return \App\Models\TalentIntro::allCompanies()->with('jobOpening')->where('talent_profile_id', $p->id)->findOrFail($id);
    }

    private function mine(Request $request): TalentProfile
    {
        $p = $this->passport->forUser($request->user());
        if (! $p) throw new ApiException(L::t('أنشئ ملفك المهني أولاً.', 'Create your profile first.'), 'no_profile', 404);
        return $p->load('user');
    }

    private function myRequest(Request $request, int $id): TalentPremiumRequest
    {
        return TalentPremiumRequest::where('user_id', $request->user()->id)->findOrFail($id);
    }
}
