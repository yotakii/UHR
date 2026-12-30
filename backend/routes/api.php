<?php

use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Candidate\MyApplicationController;
use App\Http\Controllers\Api\Employee\ApprovalInboxController;
use App\Http\Controllers\Api\Employee\MyDocumentsController;
use App\Http\Controllers\Api\Employee\MyRequestsController;
use App\Http\Controllers\Api\Employee\MyServicesController;
use App\Http\Controllers\Api\Hr\PayrollController;
use App\Http\Controllers\Api\Hr\CustodyController;
use App\Http\Controllers\Api\Hr\DisciplineController;
use App\Http\Controllers\Api\Hr\OffboardingController;
use App\Http\Controllers\Api\Employee\MyExitController;
use App\Http\Controllers\Api\Employee\MyRewardsController;
use App\Http\Controllers\Api\Employee\MyReviewsController;
use App\Http\Controllers\Api\Employee\MyPortalController;
use App\Http\Controllers\Api\DevelopmentController;
use App\Http\Controllers\Api\Hr\ReferralsController;
use App\Http\Controllers\Api\Hr\AnnouncementController;
use App\Http\Controllers\Api\Hr\AnalyticsController;
use App\Http\Controllers\Api\Hr\PerformanceController;
use App\Http\Controllers\Api\Employee\MyDisciplineController;
use App\Http\Controllers\Api\Hr\LeaveAdminController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\FileController;
use App\Http\Controllers\Api\FormController;
use App\Http\Controllers\Api\Hr\ApprovalController;
use App\Http\Controllers\Api\Hr\CandidateController;
use App\Http\Controllers\Api\Hr\CvController;
use App\Http\Controllers\Api\Device\TerminalController;
use App\Http\Controllers\Api\Hr\AttendanceController;
use App\Http\Controllers\Api\Hr\DashboardController;
use App\Http\Controllers\Api\Hr\DeviceController;
use App\Http\Controllers\Api\Hr\PolicyController;
use App\Http\Controllers\Api\Hr\DirectoryController;
use App\Http\Controllers\Api\Hr\EmployeeDocController;
use App\Http\Controllers\Api\Hr\EmployeeController;
use App\Http\Controllers\Api\Hr\JobController;
use App\Http\Controllers\Api\Hr\JobTestController;
use App\Http\Controllers\Api\Hr\OnboardingController;
use App\Http\Controllers\Api\Hr\PermissionController;
use App\Http\Controllers\Api\Hr\RulesController;
use App\Http\Controllers\Api\Hr\SearchController;
use App\Http\Controllers\Api\NoticeController;
use App\Http\Controllers\Api\Platform\PlatformController;
use App\Http\Controllers\Api\PublicController;
use App\Http\Controllers\Api\PublicTestController;
use App\Http\Controllers\Api\Security\VaultController;
use App\Http\Controllers\Api\Hr\Admin\ChainController as AdminChainController;
use App\Http\Controllers\Api\Hr\Admin\AuditController as AdminAuditController;
use App\Http\Controllers\Api\Hr\Admin\BackupController as AdminBackupController;
use App\Http\Controllers\Api\Hr\Admin\ChannelController as AdminChannelController;
use App\Http\Controllers\Api\PolicyLibraryController;
use App\Http\Controllers\Api\Hr\Admin\CompanyController as AdminCompanyController;
use App\Http\Controllers\Api\Hr\Admin\DepartmentController as AdminDepartmentController;
use App\Http\Controllers\Api\Hr\Admin\UserController as AdminUserController;
use Illuminate\Support\Facades\Route;

// كل المسارات هنا تحت البادئة /api
Route::get('/health', HealthController::class)->name('health');
// التحديث اللحظي (Reverb): إعداد الاتصال لصاحب الجلسة
Route::get('/realtime', \App\Http\Controllers\Api\RealtimeController::class)->middleware('auth');

// بوابة فرص العمل العامة (SRS §10.15) + صفحات الشركات والشواغر + التقديم F-28
Route::prefix('public')->group(function () {
    // كود التضمين: صفحة شواغر الشركة داخل إطار في موقعها + سكربت الإدراج وتغيير الارتفاع تلقائياً
    Route::get('/embed.js', [\App\Http\Controllers\Api\EmbedController::class, 'script']);
    Route::get('/embed/{slug}', [\App\Http\Controllers\Api\EmbedController::class, 'page'])->middleware('throttle:120,1');
    Route::get('/portal', [PublicController::class, 'portal']);
    Route::get('/jobs', [PublicController::class, 'jobs']);
    Route::get('/sitemap.xml', [PublicController::class, 'sitemap']);
    // معاينة الروابط المشاركة (ملاحظة 33): Nginx يوجّه برامج المعاينة إلى og، والصورة العريضة لكل شركة
    Route::get('/og', [PublicController::class, 'og']);
    Route::get('/og-image.png', [PublicController::class, 'ogImage']);
    Route::get('/og-image/{slug}.png', [PublicController::class, 'ogImage']);
    Route::get('/context', [PublicController::class, 'context']);
    Route::post('/track', [\App\Http\Controllers\Api\TrackController::class, 'track'])->middleware('throttle:10,1');
    Route::get('/companies/{slug}', [PublicController::class, 'company']);
    Route::get('/companies/{slug}/logo', [PublicController::class, 'logo']);
    Route::get('/jobs/{slug}/{code}', [PublicController::class, 'job']);
    Route::post('/jobs/{slug}/{code}/check', [ApplicationController::class, 'checkDuplicate'])->middleware('throttle:30,1');
    Route::post('/jobs/{slug}/{code}/apply', [ApplicationController::class, 'store'])->middleware('throttle:applications');
    // الاختبار الأولي للمتقدم: الرابط السري (D-34)
    Route::middleware('throttle:60,1')->group(function () {
        Route::get('/tests/{token}', [PublicTestController::class, 'show']);
        Route::post('/tests/{token}/start', [PublicTestController::class, 'start']);
        Route::post('/tests/{token}/submit', [PublicTestController::class, 'submit']);
    });
});

// UHR TALENT (29a): الصفحة العامة والتسجيل، و«جواز الموهبة» لصاحب الحساب العام مع «الظهور المميّز»
Route::get('/public/talent', [\App\Http\Controllers\Api\TalentController::class, 'landing']);
Route::post('/public/talent/register', [\App\Http\Controllers\Api\TalentController::class, 'register'])->middleware('throttle:6,10,talent-register');
Route::post('/public/talent/verify', [\App\Http\Controllers\Api\TalentController::class, 'verifyEmail'])->middleware('throttle:20,1,talent-verify');
Route::post('/public/talent/verify/resend', [\App\Http\Controllers\Api\TalentController::class, 'resendVerification'])->middleware('throttle:3,10,talent-verify-resend');
Route::get('/public/talent/windows', [\App\Http\Controllers\Api\TalentController::class, 'windows'])->middleware('throttle:60,1');
Route::get('/public/talent/cohort/{token}', [\App\Http\Controllers\Api\TalentController::class, 'cohortInfo'])->where('token', '[A-Za-z0-9]{10,40}')->middleware('throttle:30,1');
Route::post('/public/talent/employers', [\App\Http\Controllers\Api\TalentController::class, 'employer'])->middleware('throttle:5,10,talent-employer');
Route::post('/public/talent/employers/track', [\App\Http\Controllers\Api\TalentController::class, 'trackEmployer'])->middleware('throttle:10,1,talent-employer-track');
Route::post('/public/talent/employers/reply', [\App\Http\Controllers\Api\TalentController::class, 'replyEmployer'])->middleware('throttle:5,10,talent-employer-reply');
Route::middleware(['auth', 'fresh', 'portal:candidate'])->prefix('me/talent')->controller(\App\Http\Controllers\Api\TalentController::class)->group(function () {
    Route::get('/', 'show');
    Route::post('/start', 'start');
    Route::put('/', 'save')->middleware('throttle:120,1');
    Route::put('/step', 'step');
    Route::post('/consents', 'consents');
    Route::post('/publish', 'publish');
    Route::post('/photo', 'photo')->middleware('throttle:20,1');
    Route::post('/cv', 'cv')->middleware('throttle:20,1');
    Route::post('/certificates', 'certificate')->middleware('throttle:30,1');
    Route::post('/translate', 'translate')->middleware('throttle:10,1');
    Route::get('/export', 'export');
    Route::delete('/', 'destroy')->middleware('throttle:10,1,talent-delete');   // عدّاد خاص: لا يشارك حفظ الأقسام
    Route::post('/premium', 'requestPremium')->middleware('throttle:10,1');
    Route::post('/premium/{id}/receipt', 'attachReceipt')->whereNumber('id')->middleware('throttle:10,1');
    Route::post('/premium/{id}/cancel', 'cancelPremium')->whereNumber('id');
    // 29b — طلبات التعارف: القبول (يكشف الهوية لتلك الجهة وحدها)، الاعتذار برمز سبب، حظر جهة
    Route::get('/intros', 'intros');
    Route::post('/intros/{id}/accept', 'accept')->whereNumber('id')->middleware('throttle:20,1');
    Route::post('/intros/{id}/decline', 'decline')->whereNumber('id')->middleware('throttle:20,1');
    Route::post('/blocks', 'block')->middleware('throttle:20,1');
    // 29c — توثيق المؤهل من المؤسسة التعليمية
    Route::get('/institutions', 'institutions');
    Route::post('/verifications', 'verify')->middleware('throttle:10,1');
    Route::post('/verifications/{id}/cancel', 'cancelVerification')->whereNumber('id');
});
// 29c — المؤسسة التعليمية: الدفعات والقوائم والتوثيق
Route::middleware(['auth', 'fresh', 'portal:hr', 'perm:institute,view'])->prefix('hr/institute')->controller(\App\Http\Controllers\Api\Hr\InstituteController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/cohorts/template', 'template');
    Route::get('/cohorts/{id}', 'cohort')->whereNumber('id');
    Route::post('/cohorts', 'store')->middleware('perm:institute,create');
    Route::put('/cohorts/{id}', 'update')->whereNumber('id')->middleware('perm:institute,edit');
    Route::post('/cohorts/{id}/invite', 'invite')->whereNumber('id')->middleware('perm:institute,edit');
    Route::post('/cohorts/{id}/import', 'import')->whereNumber('id')->middleware(['perm:institute,edit', 'throttle:20,1']);
    Route::post('/cohorts/{id}/honors', 'honors')->whereNumber('id')->middleware('perm:institute,decide');
    Route::get('/verifications', 'verifications');
    Route::post('/verifications/matched', 'matched')->middleware('perm:institute,decide');
    Route::post('/verifications/{id}', 'decide')->whereNumber('id')->middleware('perm:institute,decide');
    // 29e — نوافذ التوظيف، تقييمات الكفاءة، ونتائج الدفعات
    Route::get('/windows', 'windows');
    Route::post('/windows', 'storeWindow')->middleware('perm:institute,create');
    Route::put('/windows/{id}', 'updateWindow')->whereNumber('id')->middleware('perm:institute,edit');
    Route::post('/windows/{id}/status', 'windowStatus')->whereNumber('id')->middleware('perm:institute,decide');
    Route::get('/outcomes', 'outcomes');
    Route::get('/assessments', 'assessments');
    Route::post('/assessments', 'assess')->middleware('perm:institute,decide');
    Route::post('/assessments/{id}/revoke', 'revokeAssessment')->whereNumber('id')->middleware('perm:institute,decide');
});
// 29b — «اكتشاف المواهب» لجهة التوظيف
Route::middleware(['auth', 'fresh', 'portal:hr', 'perm:talent,view'])->prefix('hr/talent')->controller(\App\Http\Controllers\Api\Hr\TalentDiscoveryController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/intros', 'intros');
    Route::post('/intros', 'send')->middleware('throttle:30,1');
    Route::post('/intros/{id}/withdraw', 'withdraw')->whereNumber('id');
    Route::get('/{id}', 'show')->whereNumber('id')->middleware('throttle:120,1');
    Route::post('/{id}/shortlist', 'shortlist')->whereNumber('id');
});

// الدخول والجلسة
Route::prefix('auth')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/handoff', [AuthController::class, 'handoff'])->middleware('throttle:20,1');
    Route::post('/forgot', [AuthController::class, 'forgot'])->middleware('throttle:password-email');
    Route::post('/reset', [AuthController::class, 'reset'])->middleware('throttle:login');
    // 11e: رابط تفعيل الحساب / تعيين كلمة المرور
    Route::get('/activate/{token}', [AuthController::class, 'invite'])->middleware('throttle:30,1,activate');
    Route::post('/activate/{token}', [AuthController::class, 'activate'])->middleware('throttle:10,1,activate-post');
    Route::middleware('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/password', [AuthController::class, 'changePassword']);
    });
});

// M05 — بوابة المتقدم: كل طلباته لدى كل الشركات
Route::middleware(['auth', 'fresh', 'portal:candidate'])->prefix('me')->group(function () {
    Route::get('/applications', [MyApplicationController::class, 'index']);
    Route::get('/applications/{id}', [MyApplicationController::class, 'show'])->whereNumber('id');
    Route::post('/applications/{id}/offer-response', [MyApplicationController::class, 'respondOffer'])->whereNumber('id');
    Route::post('/applications/{id}/erase', [MyApplicationController::class, 'erase'])->whereNumber('id')->middleware('throttle:10,1');
    Route::get('/profile', [MyApplicationController::class, 'profile']);
});

// M14 — «وثائق للتوقيع»: لكل حساب مرتبط بموظف (ومنهم موظفو الموارد البشرية أنفسهم)
// المسار الموحد للطلبات (SRS §10.1): طلباتي وحضوري لكل حساب له ملف موظف، وصندوق الاعتماد لكل معتمِد (المدير، HR، المستويات العليا)
Route::middleware(['auth', 'fresh'])->prefix('me')->group(function () {
    // تطبيق الجوال: جهاز الإشعارات
    Route::get('/push', fn () => response()->json(['enabled' => \App\Services\Push\Fcm::enabled()]));
    Route::post('/push', [\App\Http\Controllers\Api\PushController::class, 'register'])->middleware('throttle:20,1');
    Route::delete('/push', [\App\Http\Controllers\Api\PushController::class, 'unregister']);
    // «حسابي» (67): الصورة، اللغة والمظهر، الاسم لحسابات بلا ملف موظف
    Route::get('/account', [\App\Http\Controllers\Api\MyAccountController::class, 'show']);
    Route::put('/account', [\App\Http\Controllers\Api\MyAccountController::class, 'update'])->middleware('throttle:30,1');
    Route::post('/account/avatar', [\App\Http\Controllers\Api\MyAccountController::class, 'avatar'])->middleware('throttle:10,1');
    Route::delete('/account/avatar', [\App\Http\Controllers\Api\MyAccountController::class, 'removeAvatar']);
    Route::get('/leave', [MyRequestsController::class, 'index']);
    Route::post('/leave/check', [MyRequestsController::class, 'check'])->middleware('throttle:60,1');
    Route::post('/leave', [MyRequestsController::class, 'store'])->middleware('throttle:20,1');
    Route::post('/leave/{id}/cancel', [MyRequestsController::class, 'cancel'])->whereNumber('id');
    Route::post('/leave/{id}/document', [MyRequestsController::class, 'attach'])->whereNumber('id')->middleware('throttle:20,1');
    Route::get('/attendance', [MyRequestsController::class, 'attendance']);
    Route::post('/justifications', [MyRequestsController::class, 'justify'])->middleware('throttle:20,1');
    Route::get('/approvals', [ApprovalInboxController::class, 'index']);
    Route::post('/approvals/{stepId}', [ApprovalInboxController::class, 'decide'])->whereNumber('stepId');
    Route::put('/delegate', [ApprovalInboxController::class, 'delegate']);
    Route::post('/overtime', [ApprovalInboxController::class, 'assignOvertime'])->middleware('throttle:30,1');
    Route::post('/team/leave', [ApprovalInboxController::class, 'teamLeave'])->middleware('throttle:20,1');   // ملاحظة 60
    // خدماتي (D-16) وكشفي الشهري (D-01)
    Route::get('/services', [MyServicesController::class, 'index']);
    Route::post('/services', [MyServicesController::class, 'store'])->middleware('throttle:20,1');
    Route::post('/services/{id}/cancel', [MyServicesController::class, 'cancel'])->whereNumber('id');
    Route::get('/services/{id}/certificate', [MyServicesController::class, 'certificate'])->whereNumber('id');
    Route::get('/payslips', [MyServicesController::class, 'payslips']);
    // M17 — إنذاراتي (الأقوال، الإقرار) وشكاواي F-02، والمدير يفتح حالة لفريقه
    Route::get('/discipline', [MyDisciplineController::class, 'index']);
    Route::post('/discipline', [MyDisciplineController::class, 'open'])->middleware('throttle:20,1');
    Route::post('/discipline/{id}/defense', [MyDisciplineController::class, 'defend'])->whereNumber('id')->middleware('throttle:20,1');
    Route::post('/discipline/{id}/acknowledge', [MyDisciplineController::class, 'acknowledge'])->whereNumber('id')->middleware('throttle:20,1');
    Route::post('/complaints', [MyDisciplineController::class, 'complain'])->middleware('throttle:10,1');
    // M11 — طلب الاستقالة F-02، الرجوع عنها، تسليم المهام F-05 (المسلِّم والمستلم)
    Route::get('/exit', [MyExitController::class, 'index']);
    Route::post('/exit', [MyExitController::class, 'store'])->middleware('throttle:10,1');
    Route::post('/exit/{id}/withdraw', [MyExitController::class, 'withdraw'])->whereNumber('id')->middleware('throttle:10,1');
    Route::put('/exit/{id}/handover', [MyExitController::class, 'handover'])->whereNumber('id');
    Route::post('/exit/{id}/handover/sign', [MyExitController::class, 'sign'])->whereNumber('id')->middleware('throttle:20,1');
    // M12 — المكافآت والإحالات، والاستقطاب الداخلي F-27، والإعلانات
    Route::get('/rewards', [MyRewardsController::class, 'index']);
    Route::post('/rewards/share', [MyRewardsController::class, 'share'])->middleware('throttle:30,1');
    Route::post('/rewards/redeem', [MyRewardsController::class, 'redeem'])->middleware('throttle:10,1');
    Route::get('/internal', [MyRewardsController::class, 'internal']);
    Route::post('/internal', [MyRewardsController::class, 'applyInternal'])->middleware('throttle:10,1');
    Route::post('/internal/{id}/cancel', [MyRewardsController::class, 'cancelInternal'])->whereNumber('id');
    Route::post('/internal/{id}/offer-response', [MyRewardsController::class, 'offerResponse'])->whereNumber('id')->middleware('throttle:10,1');
    Route::get('/announcements', [AnnouncementController::class, 'mine']);
    // M14 — بوابة الموظف: الرئيسية، التسجيل من الجوال، فريقي، ملفي الشخصي
    Route::get('/home', [MyPortalController::class, 'home']);
    Route::post('/checkin', [MyPortalController::class, 'checkIn'])->middleware('throttle:10,1');
    Route::get('/team', [MyPortalController::class, 'team']);
    Route::get('/holidays', [MyPortalController::class, 'holidays']);
    Route::get('/my-file', [MyPortalController::class, 'profile']);
    Route::put('/my-file/phone', [MyPortalController::class, 'phone'])->middleware('throttle:10,1');
    // M13 — نماذج تقييم 360 المطلوبة مني ونتائجي
    Route::get('/reviews', [MyReviewsController::class, 'index']);
    Route::post('/reviews/{id}', [MyReviewsController::class, 'fill'])->whereNumber('id')->middleware('throttle:60,1');
    Route::post('/exit/{id}/clearance/{section}/sign', [MyExitController::class, 'signSection'])->whereNumber('id')->where('section', '[a-z0-9_]+');
    Route::post('/exit/{id}/clearance/{section}/{item}', [MyExitController::class, 'markItem'])->whereNumber('id')->where(['section' => '[a-z0-9_]+', 'item' => '[a-z0-9_]+']);
});

// المهام ومؤشرات الأداء (ملاحظات 61/62): من البوابتين؛ مهامي ومؤشراتي لكل موظف، والنطاق والدور يُفحصان في الخدمات
Route::middleware(['auth', 'fresh'])->prefix('work')->group(function () {
    $W = \App\Http\Controllers\Api\WorkController::class;
    Route::get('/tasks', [$W, 'tasks']);
    Route::post('/tasks', [$W, 'storeTask'])->middleware('throttle:60,1');
    Route::get('/tasks/{id}', [$W, 'task'])->whereNumber('id');
    Route::put('/tasks/{id}', [$W, 'updateTask'])->whereNumber('id');
    Route::post('/tasks/{id}/progress', [$W, 'progress'])->whereNumber('id');
    Route::post('/tasks/{id}/decide', [$W, 'decide'])->whereNumber('id');
    Route::post('/tasks/{id}/cancel', [$W, 'cancel'])->whereNumber('id');
    Route::post('/tasks/{id}/comments', [$W, 'comment'])->whereNumber('id')->middleware('throttle:60,1');
    Route::get('/kpis', [$W, 'kpis']);
    Route::post('/kpis', [$W, 'storeKpi']);
    Route::put('/kpis/{id}', [$W, 'updateKpi'])->whereNumber('id');
    Route::post('/kpis/{id}/entries', [$W, 'record'])->whereNumber('id');
    Route::get('/points', [$W, 'pointsSettings']);
    Route::put('/points', [$W, 'savePoints'])->middleware('perm:settings,edit');
});

// التعاقب وخطط التطوير (D-23، D-24): من البوابتين؛ النطاق والدور يُفحصان في الخدمات
Route::middleware(['auth', 'fresh', 'perm:succession,view'])->prefix('development')->group(function () {
    Route::get('/', [DevelopmentController::class, 'index']);
    Route::post('/plans', [DevelopmentController::class, 'storePlan'])->middleware('perm:succession,create');
    Route::put('/plans/{id}', [DevelopmentController::class, 'updatePlan'])->whereNumber('id')->middleware('perm:succession,edit');
    Route::post('/plans/{id}/activate', [DevelopmentController::class, 'activate'])->whereNumber('id')->middleware('perm:succession,edit');
    Route::post('/plans/{id}/review', [DevelopmentController::class, 'review'])->whereNumber('id')->middleware('perm:succession,edit');
    Route::post('/activities/{id}', [DevelopmentController::class, 'progress'])->whereNumber('id')->middleware('throttle:60,1');
    Route::post('/succession', [DevelopmentController::class, 'storeSuccession'])->middleware('perm:succession,create');
    Route::put('/succession/{id}', [DevelopmentController::class, 'updateSuccession'])->whereNumber('id')->middleware('perm:succession,edit');
    Route::post('/succession/{id}/activate', [DevelopmentController::class, 'activateSuccession'])->whereNumber('id')->middleware('perm:succession,edit');
    Route::post('/succession/{id}/review', [DevelopmentController::class, 'reviewSuccession'])->whereNumber('id')->middleware('perm:succession,edit');
    Route::post('/succession/{id}/candidates', [DevelopmentController::class, 'nominate'])->whereNumber('id')->middleware('perm:succession,create');
    Route::put('/candidates/{id}', [DevelopmentController::class, 'assess'])->whereNumber('id')->middleware('perm:succession,edit');
    Route::delete('/candidates/{id}', [DevelopmentController::class, 'removeCandidate'])->whereNumber('id')->middleware('perm:succession,create');
    Route::put('/settings', [DevelopmentController::class, 'saveSettings'])->middleware('perm:settings,edit');
});

Route::middleware(['auth', 'fresh'])->prefix('me/documents')->group(function () {
    Route::get('/', [MyDocumentsController::class, 'index']);
    Route::post('/sign', [MyDocumentsController::class, 'sign'])->middleware('throttle:30,1');
    Route::post('/biometrics', [MyDocumentsController::class, 'biometrics'])->middleware('throttle:20,1,my-bio');
    Route::post('/files/{id}/sign', [MyDocumentsController::class, 'signDoc'])->whereNumber('id')->middleware('throttle:30,1');
});

// نظام الشركة (M15/M16 + الوحدات): كل مسار محمي بصلاحية الوحدة والإجراء من مصفوفة الشركة (SRS §10.2)
Route::middleware(['auth', 'fresh', 'portal:hr'])->prefix('hr')->group(function () {
    Route::get('/dashboard', DashboardController::class);
    Route::get('/search', SearchController::class);

    Route::middleware('perm:jobs,view')->group(function () {
        Route::get('/jobs', [JobController::class, 'index']);
        Route::get('/jobs/embed', [\App\Http\Controllers\Api\EmbedController::class, 'settings']);
        Route::get('/jobs/lookups', [JobController::class, 'lookups']);
        Route::get('/jobs/{id}', [JobController::class, 'show'])->whereNumber('id');
        Route::get('/jobs/{id}/test', [JobTestController::class, 'show'])->whereNumber('id');
    });
    Route::put('/jobs/embed', [\App\Http\Controllers\Api\EmbedController::class, 'save'])->middleware('perm:settings,edit');
    // مطابقة بنك السير مع الشاغر ودعوة أصحابها للتقديم (ملاحظة 46)
    Route::get('/jobs/{id}/cv-matches', [JobController::class, 'cvMatches'])->whereNumber('id')->middleware('perm:candidates,view');
    Route::post('/jobs/{id}/cv-matches/{candidateId}/invite', [JobController::class, 'invite'])->whereNumber('id')->whereNumber('candidateId')->middleware(['perm:candidates,edit', 'throttle:60,1']);
    // الاختبار الأولي للشاغر: الإعداد، كتابة الأسئلة وتعديلها واعتمادها
    Route::middleware('perm:jobs,edit')->group(function () {
        Route::put('/jobs/{id}/test', [JobTestController::class, 'update'])->whereNumber('id');
    });
    Route::post('/jobs', [JobController::class, 'store'])->middleware('perm:jobs,create');
    Route::put('/jobs/{id}', [JobController::class, 'update'])->whereNumber('id')->middleware('perm:jobs,edit');
    Route::post('/jobs/{id}/status', [JobController::class, 'status'])->whereNumber('id')->middleware('perm:jobs,edit');

    // M03/M04 — لوحة المتقدمين وملف المتقدم
    Route::middleware('perm:candidates,view')->group(function () {
        Route::get('/candidates', [CandidateController::class, 'index']);
        Route::get('/candidates/{id}', [CandidateController::class, 'show'])->whereNumber('id');
        Route::get('/recruitment-rules', [RulesController::class, 'show']);
        // قاعدة السير الذاتية (D-02)
        Route::get('/cv', [CvController::class, 'index']);
        Route::get('/cv-uploads', [\App\Http\Controllers\Api\Hr\CvUploadController::class, 'index']);
    });
    Route::get('/cv/export', [CvController::class, 'export'])->middleware('perm:candidates,export');
    // فرز السير وقراءتها جماعياً (11f)
    Route::get('/cv-screening', [\App\Http\Controllers\Api\Hr\CvScreeningController::class, 'index'])->middleware('perm:candidates,view');
    Route::get('/cv-screening/export', [\App\Http\Controllers\Api\Hr\CvScreeningController::class, 'export'])->middleware('perm:candidates,export');
    Route::get('/cv-screening/batch/{id}', [\App\Http\Controllers\Api\Hr\CvScreeningController::class, 'batch'])->whereNumber('id')->middleware('perm:candidates,view');
    Route::post('/cv-screening/run', [\App\Http\Controllers\Api\Hr\CvScreeningController::class, 'run'])->middleware(['perm:candidates,edit', 'throttle:10,1,cv-batch']);
    Route::middleware('perm:candidates,edit')->group(function () {
        Route::post('/candidates/{id}/move', [CandidateController::class, 'move'])->whereNumber('id');
        Route::post('/candidates/{id}/notes', [CandidateController::class, 'note'])->whereNumber('id');
        Route::post('/candidates/{id}/review', [CandidateController::class, 'review'])->whereNumber('id')->middleware('throttle:20,1,cv-review');
        Route::put('/candidates/{id}/interview', [CandidateController::class, 'interview'])->whereNumber('id');
        Route::put('/candidates/{id}/offer', [CandidateController::class, 'offer'])->whereNumber('id');
        Route::post('/candidates/{id}/test', [CandidateController::class, 'sendTest'])->whereNumber('id');
        Route::post('/candidates/{id}/test/review', [CandidateController::class, 'reviewTest'])->whereNumber('id');
        Route::post('/cv/{id}/archive', [CvController::class, 'archive'])->whereNumber('id');
        // 1.14: سير ذاتية من ملفات الشركة (ملف في كل طلب)
        Route::controller(\App\Http\Controllers\Api\Hr\CvUploadController::class)->prefix('cv-uploads')->group(function () {
            Route::post('/', 'store')->middleware('throttle:240,1,cv-upload');
            Route::put('/{id}', 'update')->whereNumber('id');
            Route::post('/{id}/archive', 'archive')->whereNumber('id');
            Route::post('/{id}/job', 'toJob')->whereNumber('id')->middleware('throttle:60,1,cv-upload-job');
            Route::delete('/{id}', 'destroy')->whereNumber('id');
        });
    });
    Route::put('/recruitment-rules', [RulesController::class, 'update'])->middleware('perm:settings,edit');
    Route::post('/recruitment-rules/preview', [RulesController::class, 'preview'])->middleware('perm:settings,edit');
    // «اعتماداتي» — قرار التعيين F-31: لصاحب المستوى فقط (التحقق في AppointmentFlow)
    Route::get('/approvals', [ApprovalController::class, 'index']);
    Route::post('/approvals/{id}', [ApprovalController::class, 'decide'])->whereNumber('id');
    Route::get('/approvals/steps/{stepId}/targets', [ApprovalController::class, 'transferTargets'])->whereNumber('stepId');
    Route::post('/approvals/steps/{stepId}/transfer', [ApprovalController::class, 'transfer'])->whereNumber('stepId');

    // M06 — التعيين والمباشرة (نطاق «الموظفين» للمستخدم: خاصته/فريقه/الكل)
    Route::middleware('perm:employees,view')->group(function () {
        Route::get('/onboarding', [OnboardingController::class, 'index']);
        Route::get('/onboarding/{id}', [OnboardingController::class, 'show'])->whereNumber('id');
    });
    Route::middleware('perm:employees,edit')->prefix('onboarding/{id}')->whereNumber('id')->group(function () {
        Route::post('/check', [OnboardingController::class, 'check']);
        Route::post('/memo', [OnboardingController::class, 'memo']);
        Route::post('/assets', [OnboardingController::class, 'issueAsset']);
        Route::delete('/assets/{assetId}', [OnboardingController::class, 'returnAsset'])->whereNumber('assetId');
        Route::post('/confirm', [OnboardingController::class, 'confirm']);
    });
    // معالج إضافة موظف + استيراد الموظفين الحاليين من Excel
    // M07 — دليل الموظفين والملف الوظيفي والملفات الإضافية والهيكل (بنطاق own/team/all)
    Route::middleware('perm:employees,view')->group(function () {
        Route::get('/employees', [DirectoryController::class, 'index']);
        Route::get('/employees/lookups', [EmployeeController::class, 'lookups']);
        Route::get('/employees/title-issues', [DirectoryController::class, 'titleIssues']);
        Route::get('/employees/{id}', [DirectoryController::class, 'show'])->whereNumber('id');
        Route::get('/employees/{id}/documents/{docId}/log', [EmployeeDocController::class, 'history'])->whereNumber(['id', 'docId']);
        Route::get('/employee-docs/settings', [EmployeeDocController::class, 'settings']);
    });
    Route::get('/employees/export', [DirectoryController::class, 'export'])->middleware('perm:employees,export');
    Route::post('/employees/title-issues/confirm', [DirectoryController::class, 'confirmTitle'])->middleware('perm:employees,edit');
    Route::middleware('perm:employees,edit')->prefix('employees/{id}')->whereNumber('id')->group(function () {
        Route::put('/', [DirectoryController::class, 'update']);
        Route::put('/card', [DirectoryController::class, 'card']);
        Route::get('/card/last-read', [DirectoryController::class, 'lastCard']);
        Route::post('/documents', [EmployeeDocController::class, 'store'])->middleware('throttle:30,1');
        Route::post('/documents/{docId}/archive', [EmployeeDocController::class, 'archive'])->whereNumber('docId');
        // 49: ربط ملف موجود في النظام، وتوقيع الموظف وبصمته
        Route::get('/linkable', [EmployeeDocController::class, 'linkable']);
        Route::post('/documents/link', [EmployeeDocController::class, 'link']);
        Route::post('/biometrics/request', [EmployeeDocController::class, 'askBiometrics'])->middleware('throttle:30,1,bio-ask');
        Route::post('/biometrics/reset', [EmployeeDocController::class, 'resetBiometrics'])->middleware('throttle:30,1,bio-reset');
        Route::put('/title', [DirectoryController::class, 'fixTitle']);
    });
    Route::put('/employee-docs/settings', [EmployeeDocController::class, 'saveSettings'])->middleware('perm:settings,edit');
    Route::get('/org', [DirectoryController::class, 'org'])->middleware('perm:org,view');
    Route::post('/org/export', [DirectoryController::class, 'orgExport'])->middleware('perm:org,print');
    Route::put('/org/settings', [DirectoryController::class, 'orgSettings'])->middleware('perm:settings,edit');

    // M08 — الحضور والدوام (بنطاق own/team/all لوحدة attendance) + الأجهزة المسجّلة
    Route::middleware('perm:attendance,view')->group(function () {
        Route::get('/attendance', [AttendanceController::class, 'daily']);
        Route::get('/attendance/trend', [AttendanceController::class, 'trend']);
        Route::get('/attendance/period', [AttendanceController::class, 'period']);
    });
    Route::get('/attendance/export', [AttendanceController::class, 'export'])->middleware('perm:attendance,export');
    // الدفعة 21 — بوابة الحضور متعددة الفروع: الأحداث الخام، المراجعة، المحاكاة، التقارير، الاعتمادات وصلاحيات الفروع
    Route::middleware('perm:attendance,view')->prefix('nfc')->group(function () {
        Route::get('/events', [\App\Http\Controllers\Api\Hr\NfcController::class, 'events']);
        Route::post('/simulate', [\App\Http\Controllers\Api\Hr\NfcController::class, 'simulate'])->middleware('throttle:60,1');
        Route::get('/report', [\App\Http\Controllers\Api\Hr\NfcController::class, 'report']);
        Route::get('/settings', [\App\Http\Controllers\Api\Hr\NfcController::class, 'settings']);
    });
    Route::post('/nfc/events/{id}/review', [\App\Http\Controllers\Api\Hr\NfcController::class, 'review'])->whereNumber('id')->middleware('perm:attendance,edit');
    Route::put('/nfc/settings', [\App\Http\Controllers\Api\Hr\NfcController::class, 'saveSettings'])->middleware('perm:settings,edit');
    // وكلاء أجهزة الموظفين UHR-Agent (D-15)
    Route::get('/pc-agents', [\App\Http\Controllers\Api\Hr\PcAgentController::class, 'index'])->middleware('perm:attendance,view');
    Route::get('/pc-agents/{id}/commands', [\App\Http\Controllers\Api\Hr\PcAgentController::class, 'commands'])->whereNumber('id')->middleware('perm:attendance,view');
    Route::put('/pc-agents/settings', [\App\Http\Controllers\Api\Hr\PcAgentController::class, 'saveSettings'])->middleware('perm:settings,edit');
    Route::middleware('perm:attendance,edit')->group(function () {
        Route::post('/pc-agents', [\App\Http\Controllers\Api\Hr\PcAgentController::class, 'store']);
        Route::put('/pc-agents/{id}', [\App\Http\Controllers\Api\Hr\PcAgentController::class, 'update'])->whereNumber('id');
        Route::post('/pc-agents/{id}/test', [\App\Http\Controllers\Api\Hr\PcAgentController::class, 'test'])->whereNumber('id')->middleware('throttle:20,1');
        Route::post('/pc-agents/{id}/package', [\App\Http\Controllers\Api\Hr\PcAgentController::class, 'package'])->whereNumber('id');
    });
    Route::post('/devices/{id}/activation', [\App\Http\Controllers\Api\Hr\NfcController::class, 'activation'])->whereNumber('id')->middleware('perm:attendance,edit');
    Route::get('/branches/{id}/sticker', [\App\Http\Controllers\Api\Hr\NfcController::class, 'sticker'])->whereNumber('id')->middleware('perm:settings,edit');
    Route::post('/branches/{id}/sticker', [\App\Http\Controllers\Api\Hr\NfcController::class, 'sticker'])->whereNumber('id')->middleware('perm:settings,edit');
    Route::get('/employees/{id}/access', [\App\Http\Controllers\Api\Hr\NfcController::class, 'access'])->whereNumber('id')->middleware('perm:employees,view');
    Route::middleware('perm:employees,edit')->group(function () {
        Route::post('/employees/{id}/credentials', [\App\Http\Controllers\Api\Hr\NfcController::class, 'addCredential'])->whereNumber('id');
        Route::post('/credentials/{id}/status', [\App\Http\Controllers\Api\Hr\NfcController::class, 'credentialStatus'])->whereNumber('id');
        Route::post('/credentials/{id}/token', [\App\Http\Controllers\Api\Hr\NfcController::class, 'credentialToken'])->whereNumber('id');
        Route::post('/employees/{id}/branches', [\App\Http\Controllers\Api\Hr\NfcController::class, 'addBranch'])->whereNumber('id');
        Route::delete('/branch-access/{id}', [\App\Http\Controllers\Api\Hr\NfcController::class, 'removeBranch'])->whereNumber('id');
    });
    Route::middleware('perm:attendance,edit')->group(function () {
        Route::put('/attendance/{id}', [AttendanceController::class, 'correct'])->whereNumber('id');
        Route::get('/devices', [DeviceController::class, 'index']);
        Route::post('/devices', [DeviceController::class, 'store']);
        Route::put('/devices/{id}', [DeviceController::class, 'update'])->whereNumber('id');
        Route::post('/devices/{id}/rotate', [DeviceController::class, 'rotate'])->whereNumber('id');
        Route::post('/devices/{id}/package', [DeviceController::class, 'package'])->whereNumber('id');
        Route::post('/devices/{id}/zk-package', [DeviceController::class, 'zkPackage'])->whereNumber('id');
        Route::get('/devices/{id}/zk', [DeviceController::class, 'zk'])->whereNumber('id');
        Route::post('/devices/{id}/zk/resync', [DeviceController::class, 'zkResync'])->whereNumber('id');
        Route::post('/devices/zk/map', [DeviceController::class, 'zkMap']);
    });

    // M09 — الإجازات والتبريرات والتكليف بالإضافي (القرار من صندوق الاعتماد /me/approvals)
    Route::get('/leaves', [LeaveAdminController::class, 'index'])->middleware('perm:leaves,view');
    Route::get('/services/{id}/certificate', [PayrollController::class, 'certificate'])->whereNumber('id')->middleware('perm:leaves,view');

    // M10 — العهد: السجل، التسليم والاسترجاع، الصيانة، الاستيراد من Excel (D-13)
    Route::prefix('custody')->group(function () {
        Route::get('/', [CustodyController::class, 'index'])->middleware('perm:assets,view');
        Route::get('/export', [CustodyController::class, 'export'])->middleware('perm:assets,export');
        Route::get('/import/template', [CustodyController::class, 'template'])->middleware('perm:assets,create');
        Route::post('/import/preview', [CustodyController::class, 'preview'])->middleware(['perm:assets,create', 'throttle:30,1']);
        Route::post('/import', [CustodyController::class, 'import'])->middleware(['perm:assets,create', 'throttle:10,1']);
        Route::post('/', [CustodyController::class, 'store'])->middleware('perm:assets,create');
        Route::post('/categories', [CustodyController::class, 'saveCategory'])->middleware('perm:assets,create');
        Route::put('/categories/{id}', [CustodyController::class, 'saveCategory'])->whereNumber('id')->middleware('perm:assets,create');
        Route::delete('/categories/{id}', [CustodyController::class, 'deleteCategory'])->whereNumber('id')->middleware('perm:assets,create');
        Route::get('/{id}', [CustodyController::class, 'history'])->whereNumber('id')->middleware('perm:assets,view');
        Route::middleware('perm:assets,edit')->group(function () {
            Route::put('/{id}', [CustodyController::class, 'update'])->whereNumber('id');
            Route::post('/{id}/issue', [CustodyController::class, 'issue'])->whereNumber('id');
            Route::post('/{id}/return', [CustodyController::class, 'takeBack'])->whereNumber('id');
            Route::post('/{id}/status', [CustodyController::class, 'status'])->whereNumber('id');
        });
    });

    // M12 — الإحالات والمكافآت، والإعلانات (D-06)
    Route::get('/referrals', [ReferralsController::class, 'index'])->middleware('perm:referrals,view');
    Route::middleware('perm:referrals,edit')->group(function () {
        Route::post('/referrals/redemptions/{id}', [ReferralsController::class, 'decide'])->whereNumber('id');
        Route::post('/referrals/rewards', [ReferralsController::class, 'saveReward']);
        Route::put('/referrals/rewards/{id}', [ReferralsController::class, 'updateReward'])->whereNumber('id');
    });
    Route::prefix('announcements')->group(function () {
        Route::get('/', [AnnouncementController::class, 'index'])->middleware('perm:announcements,view');
        Route::post('/', [AnnouncementController::class, 'store'])->middleware(['perm:announcements,create', 'throttle:30,1']);
        Route::post('/{id}', [AnnouncementController::class, 'update'])->whereNumber('id')->middleware('perm:announcements,create');
        Route::post('/{id}/decide', [AnnouncementController::class, 'decide'])->whereNumber('id')->middleware('perm:announcements,decide');
        Route::post('/{id}/archive', [AnnouncementController::class, 'archive'])->whereNumber('id')->middleware('perm:announcements,archive');
        Route::put('/settings', [AnnouncementController::class, 'saveSettings'])->middleware('perm:settings,edit');
    });

    // M13 — الأداء وتقييم 360، المعايرة، الاعتماد ومكافآت التقييم (D-28)، والتحليلات
    Route::prefix('performance')->group(function () {
        Route::get('/', [PerformanceController::class, 'index'])->middleware('perm:performance,view');
        Route::get('/reviews/{id}', [PerformanceController::class, 'review'])->whereNumber('id')->middleware('perm:performance,view');
        Route::get('/settings', [PerformanceController::class, 'settings'])->middleware('perm:performance,view');
        Route::put('/settings', [PerformanceController::class, 'saveSettings'])->middleware('perm:settings,edit');
        Route::post('/settings/preview', [PerformanceController::class, 'preview'])->middleware('perm:settings,edit');
        Route::post('/cycles', [PerformanceController::class, 'store'])->middleware('perm:performance,create');
        Route::middleware('perm:performance,edit')->group(function () {
            Route::put('/cycles/{id}', [PerformanceController::class, 'update'])->whereNumber('id');
            Route::post('/cycles/{id}/open', [PerformanceController::class, 'open'])->whereNumber('id');
            Route::post('/cycles/{id}/remind', [PerformanceController::class, 'remind'])->whereNumber('id')->middleware('throttle:6,1');
            Route::post('/reviews/{id}/place', [PerformanceController::class, 'place'])->whereNumber('id');
            Route::post('/reviews/{id}/peers', [PerformanceController::class, 'addPeer'])->whereNumber('id');
            Route::delete('/reviews/{id}/peers/{form}', [PerformanceController::class, 'removePeer'])->whereNumber(['id', 'form']);
        });
        Route::middleware('perm:performance,decide')->group(function () {
            Route::post('/cycles/{id}/approve', [PerformanceController::class, 'approve'])->whereNumber('id');
            Route::post('/awards/{id}', [PerformanceController::class, 'decideAward'])->whereNumber('id');
        });
        Route::get('/cycles/{id}/export', [PerformanceController::class, 'export'])->whereNumber('id')->middleware('perm:performance,export');
    });
    Route::get('/analytics', [AnalyticsController::class, 'index'])->middleware('perm:employees,export');
    Route::get('/analytics/export', [AnalyticsController::class, 'export'])->middleware('perm:employees,export');

    // M11 — الاستقالات وإنهاء الخدمة (HR.01-03): الإجراءات حسب الدور تُفحص في ExitFlow (المدير، الجهات، مدير النظام)
    Route::prefix('offboarding')->group(function () {
        Route::middleware('perm:employees,view')->group(function () {
            Route::get('/', [OffboardingController::class, 'index']);
            Route::get('/report', [OffboardingController::class, 'report']);
            Route::get('/settings', [OffboardingController::class, 'settings']);
            Route::get('/{id}', [OffboardingController::class, 'show'])->whereNumber('id');
            Route::post('/', [OffboardingController::class, 'terminate']);
            Route::post('/{id}/waive', [OffboardingController::class, 'waive'])->whereNumber('id');
            Route::post('/{id}/handover/sign', [OffboardingController::class, 'signHandover'])->whereNumber('id');
            Route::post('/{id}/clearance/{section}/sign', [OffboardingController::class, 'signSection'])->whereNumber('id')->where('section', '[a-z0-9_]+');
            Route::post('/{id}/clearance/{section}/{item}', [OffboardingController::class, 'markItem'])->whereNumber('id')->where(['section' => '[a-z0-9_]+', 'item' => '[a-z0-9_]+']);
            Route::post('/{id}/successor', [OffboardingController::class, 'successor'])->whereNumber('id');
            Route::post('/{id}/cancel', [OffboardingController::class, 'cancel'])->whereNumber('id');
        });
        Route::middleware('perm:employees,edit')->prefix('{id}')->whereNumber('id')->group(function () {
            Route::post('/interview', [OffboardingController::class, 'interview']);
            Route::post('/handover/absent', [OffboardingController::class, 'absentLeaver']);
            Route::post('/withdrawal', [OffboardingController::class, 'withdrawal']);
            Route::put('/handover', [OffboardingController::class, 'handover']);
            Route::post('/exit', [OffboardingController::class, 'exitInterview']);
            Route::post('/close', [OffboardingController::class, 'close']);
            Route::post('/certificate', [OffboardingController::class, 'certificate']);
            Route::post('/followups/{key}', [OffboardingController::class, 'followup'])->whereIn('key', ['labor', 'insurance']);
            Route::post('/notices/{noticeId}/send', [OffboardingController::class, 'sendNotice'])->whereNumber('noticeId');
        });
        Route::put('/settings', [OffboardingController::class, 'saveSettings'])->middleware('perm:settings,edit');
    });

    // M17 — المخالفات والجزاءات (بنطاق own/team/all)، دليل المخالفات، والشكاوى السرية (نطاق «الكل»)
    Route::prefix('discipline')->group(function () {
        Route::middleware('perm:discipline,view')->group(function () {
            Route::get('/', [DisciplineController::class, 'index']);
            Route::get('/suggestions', [DisciplineController::class, 'suggestions']);
            Route::get('/catalog', [DisciplineController::class, 'catalog']);
            Route::get('/complaints', [DisciplineController::class, 'complaints']);
            Route::get('/{id}', [DisciplineController::class, 'show'])->whereNumber('id');
        });
        Route::get('/{id}/warning', [DisciplineController::class, 'warning'])->whereNumber('id')->middleware('perm:discipline,print');
        Route::post('/', [DisciplineController::class, 'store'])->middleware('perm:discipline,create');
        Route::post('/{id}/investigate', [DisciplineController::class, 'investigate'])->whereNumber('id')->middleware('perm:discipline,edit');
        Route::post('/complaints/{id}', [DisciplineController::class, 'complaint'])->whereNumber('id')->middleware('perm:discipline,edit');
        Route::middleware('perm:discipline,decide')->group(function () {
            Route::post('/{id}/decide', [DisciplineController::class, 'decide'])->whereNumber('id');
            Route::post('/{id}/dismiss', [DisciplineController::class, 'dismiss'])->whereNumber('id');
        });
        Route::middleware('perm:settings,edit')->group(function () {
            Route::post('/catalog', [DisciplineController::class, 'saveType']);
            Route::put('/catalog/{id}', [DisciplineController::class, 'updateType'])->whereNumber('id');
            Route::post('/catalog/reset', [DisciplineController::class, 'resetCatalog']);
        });
    });

    // الكشف الشهري للدوام والمستحقات (D-01): مسودة ← محتسب ← معتمد ← مغلق
    Route::middleware('perm:payroll,view')->group(function () {
        Route::get('/payroll', [PayrollController::class, 'show']);
        Route::post('/payroll', [PayrollController::class, 'open'])->middleware('perm:payroll,edit');
        Route::post('/payroll/{id}/{action}', [PayrollController::class, 'act'])->whereNumber('id')->whereIn('action', ['calculate', 'approve', 'reopen', 'close']);
        Route::get('/payroll/{id}/export', [PayrollController::class, 'export'])->whereNumber('id')->middleware('perm:payroll,export');
        // عملة الصرف وأسعار الصرف (73/78)، قوالب التقارير (75)
        Route::post('/payroll/{id}/pay', [PayrollController::class, 'pay'])->whereNumber('id')->middleware('perm:payroll,edit');
        Route::get('/payroll/{id}/report/{kind}', [PayrollController::class, 'report'])->whereNumber('id')->middleware('perm:payroll,export');
        Route::get('/payroll/rates', [PayrollController::class, 'rates']);
        Route::post('/payroll/rates', [PayrollController::class, 'saveRate'])->middleware('perm:payroll,edit');
        Route::delete('/payroll/rates/{id}', [PayrollController::class, 'deleteRate'])->whereNumber('id')->middleware('perm:payroll,edit');
        Route::put('/payroll/settings', [PayrollController::class, 'saveSettings'])->middleware('perm:settings,edit');
    });

    // جداول الدوام والورديات والمناوبات (ملاحظات 24 و76) والفروع ومناطقها الزمنية (80)
    Route::middleware('perm:attendance,view')->group(function () {
        Route::get('/schedules', [\App\Http\Controllers\Api\Hr\ScheduleController::class, 'index']);
        Route::get('/schedules/roster', [\App\Http\Controllers\Api\Hr\ScheduleController::class, 'roster']);
        Route::get('/branches', [\App\Http\Controllers\Api\Hr\ScheduleController::class, 'branches']);
    });
    Route::middleware('perm:policies,edit')->group(function () {
        Route::post('/schedules', [\App\Http\Controllers\Api\Hr\ScheduleController::class, 'store']);
        Route::put('/schedules/{id}', [\App\Http\Controllers\Api\Hr\ScheduleController::class, 'update'])->whereNumber('id');
        Route::delete('/schedules/{id}', [\App\Http\Controllers\Api\Hr\ScheduleController::class, 'destroy'])->whereNumber('id');
    });
    Route::middleware('perm:attendance,edit')->group(function () {
        Route::post('/schedules/assign', [\App\Http\Controllers\Api\Hr\ScheduleController::class, 'assign']);
        Route::delete('/schedules/assignments/{id}', [\App\Http\Controllers\Api\Hr\ScheduleController::class, 'unassign'])->whereNumber('id');
    });
    Route::middleware('perm:settings,edit')->group(function () {
        Route::post('/branches', [\App\Http\Controllers\Api\Hr\ScheduleController::class, 'saveBranch']);
        Route::put('/branches/{id}', [\App\Http\Controllers\Api\Hr\ScheduleController::class, 'saveBranch'])->whereNumber('id');
    });
    // M16 — سياسات الدوام بتاريخ نفاذ والعطل الرسمية
    Route::middleware('perm:policies,view')->group(function () {
        Route::get('/policies', [PolicyController::class, 'index']);
        Route::get('/holidays', [PolicyController::class, 'holidays']);
    });
    Route::middleware('perm:policies,edit')->group(function () {
        Route::post('/policies', [PolicyController::class, 'store']);
        Route::post('/policies/preview', [PolicyController::class, 'preview'])->middleware('throttle:30,1');
        Route::delete('/policies/{id}', [PolicyController::class, 'destroy'])->whereNumber('id');
        Route::post('/holidays', [PolicyController::class, 'addHoliday']);
        Route::post('/holidays/fixed', [PolicyController::class, 'fixedHolidays']);
        Route::delete('/holidays/{id}', [PolicyController::class, 'deleteHoliday'])->whereNumber('id');
    });

    Route::middleware('perm:employees,create')->prefix('employees')->group(function () {
        Route::post('/', [EmployeeController::class, 'store']);
        Route::get('/import/template', [EmployeeController::class, 'template']);
        Route::post('/import/preview', [EmployeeController::class, 'preview'])->middleware('throttle:30,1');
        Route::post('/import', [EmployeeController::class, 'import'])->middleware('throttle:10,1');
    });

    // M16 — لوحة الصلاحيات
    Route::get('/permissions', [PermissionController::class, 'show'])->middleware('perm:users,view');
    Route::put('/permissions', [PermissionController::class, 'update'])->middleware('perm:users,edit');

    // M16 — سجل النماذج وقالب الطباعة
    Route::get('/forms', [FormController::class, 'index'])->middleware('perm:settings,view');
    Route::put('/forms/{id}', [FormController::class, 'update'])->whereNumber('id')->middleware('perm:settings,edit');
    Route::get('/forms/welcome-memo', [FormController::class, 'memo'])->middleware('perm:settings,view');
    Route::put('/forms/welcome-memo', [FormController::class, 'saveMemo'])->middleware('perm:settings,edit');
    Route::put('/print-template', [FormController::class, 'updateTemplate'])->middleware('perm:settings,edit');
});

// الجرس — لكل مستخدم مسجّل (HR: إشعارات الموارد البشرية + إشعاراته، الموظف والمتقدم: إشعاراته)
Route::middleware(['auth', 'fresh'])->group(function () {
    Route::get('/notices', [NoticeController::class, 'index']);
    Route::post('/notices/read', [NoticeController::class, 'read']);
    // الطباعة: قالب الشركة + تسجيل طباعة النماذج الحساسة
    Route::get('/print/{code}', [FormController::class, 'printMeta'])->where('code', '[A-Za-z0-9.\-]+');
    Route::post('/print/{code}', [FormController::class, 'logPrint'])->where('code', '[A-Za-z0-9.\-]+');
    // مستودع الملفات: التنزيل عبر الخادم فقط، بصلاحية وتسجيل (SRS §10.3)
    Route::get('/files/{id}', [FileController::class, 'show'])->whereNumber('id');
});

// مدير المنصة (Atmata)
Route::middleware(['auth', 'fresh', 'portal:platform'])->prefix('platform')->group(function () {
    Route::get('/overview', [PlatformController::class, 'overview']);
    // الحسابات التجريبية للشركات: إنشاء بمدة، تمديد، تحويل لاشتراك، قفل، إعادة رابط التفعيل، الإعدادات
    Route::get('/trials', [\App\Http\Controllers\Api\Platform\TrialController::class, 'index']);
    Route::post('/trials', [\App\Http\Controllers\Api\Platform\TrialController::class, 'store'])->middleware('throttle:20,1');
    Route::put('/trials/settings', [\App\Http\Controllers\Api\Platform\TrialController::class, 'settings']);
    Route::post('/trials/{id}/{action}', [\App\Http\Controllers\Api\Platform\TrialController::class, 'action'])->whereNumber('id')->whereIn('action', ['extend', 'convert', 'lock', 'resend']);
    Route::get('/companies', [PlatformController::class, 'companies']);
    Route::post('/companies', [PlatformController::class, 'storeCompany']);
    Route::post('/companies/{id}', [PlatformController::class, 'updateCompany'])->whereNumber('id');   // multipart مع الشعار
    Route::post('/companies/{id}/status', [PlatformController::class, 'companyStatus'])->whereNumber('id');
    // تفاصيل الشركة واستخدامها وحساباتها (47/48) — بلا كلمات مرور
    Route::get('/companies/{id}/detail', [\App\Http\Controllers\Api\Platform\CompanyDetailController::class, 'show'])->whereNumber('id');
    Route::post('/companies/{id}/users/{userId}/{action}', [\App\Http\Controllers\Api\Platform\CompanyDetailController::class, 'userAction'])->whereNumber(['id', 'userId'])
        ->whereIn('action', ['reset-password', 'unlock', 'deactivate', 'activate'])->middleware('throttle:30,1');
    Route::get('/reviews', [PlatformController::class, 'reviews']);
    Route::post('/reviews/{id}', [PlatformController::class, 'review'])->whereNumber('id');
    Route::get('/portal', [PlatformController::class, 'portal']);
    Route::put('/portal', [PlatformController::class, 'updatePortal']);
    Route::put('/portal/hosts', [PlatformController::class, 'updateHosts']);
    // قراءة السير بالنموذج المحلي: الحالة، والتشغيل والحد الشهري لكل شركة
    Route::get('/cv-reading', [\App\Http\Controllers\Api\Platform\CvReadingController::class, 'show']);
    Route::put('/cv-reading', [\App\Http\Controllers\Api\Platform\CvReadingController::class, 'update']);
    Route::get('/push', [\App\Http\Controllers\Api\PushController::class, 'settings']);
    Route::put('/push', [\App\Http\Controllers\Api\PushController::class, 'saveSettings']);
    Route::post('/push/test', [\App\Http\Controllers\Api\PushController::class, 'test'])->middleware('throttle:5,1');
    // نسخة الخادم الكاملة (11b)
    Route::get('/backups', [AdminBackupController::class, 'platform']);
    Route::post('/backups', [AdminBackupController::class, 'platformRun'])->middleware('throttle:6,10,platform-backup');
    Route::get('/backups/{id}/download', [AdminBackupController::class, 'platformDownload'])->whereNumber('id');
    Route::put('/backups/settings', [AdminBackupController::class, 'platformSettings']);
    // البريد الصادر (11e): خادم SMTP، رسالة تجريبية، وسجل الرسائل لكل الشركات
    Route::get('/mail', [\App\Http\Controllers\Api\MailLogController::class, 'settings']);
    Route::put('/mail', [\App\Http\Controllers\Api\MailLogController::class, 'saveSettings']);
    Route::post('/mail/test', [\App\Http\Controllers\Api\MailLogController::class, 'test'])->middleware('throttle:6,1,mail-test');
    Route::get('/mail/log', [\App\Http\Controllers\Api\MailLogController::class, 'platform']);
    // UHR TALENT (29a): الطلبات المميّزة وتثبيت الدفع، الملفات، الإعدادات
    Route::get('/talent', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'index']);
    Route::post('/talent/premium/{id}', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'decide'])->whereNumber('id');
    Route::post('/talent/profiles/{id}/revoke', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'revoke'])->whereNumber('id');
    Route::get('/talent/settings', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'settings']);
    Route::put('/talent/settings', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'saveSettings']);
    Route::post('/talent/settings/qr', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'qr']);
    Route::get('/talent/employers', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'employers']);
    Route::post('/talent/employers/{id}/approve', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'approveEmployer'])->whereNumber('id');
    Route::post('/talent/employers/{id}/reject', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'rejectEmployer'])->whereNumber('id');
    Route::post('/talent/employers/{id}/review', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'reviewEmployer'])->whereNumber('id');
    Route::post('/talent/employers/{id}/info', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'infoEmployer'])->whereNumber('id');
    Route::get('/talent/ledger', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'ledger']);
    Route::get('/talent/reports', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'reports']);
    Route::get('/talent/commissions', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'commissions']);
    Route::post('/talent/fees/{id}', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'feeAction'])->whereNumber('id');
    Route::post('/talent/intros/{id}/placement', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'manualPlacement'])->whereNumber('id');
    Route::get('/talent/agreements', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'agreements']);
    Route::put('/talent/agreements/{id}', [\App\Http\Controllers\Api\Platform\TalentAdminController::class, 'saveAgreement'])->whereNumber('id');
});

// الدفعة 21 — واجهة أحداث الأجهزة وبوابات الفروع: X-Device-Id + توقيع HMAC (أو X-Device-Key)، والتفعيل برمز لمرة واحدة
Route::post('/nf/activate', [\App\Http\Controllers\Api\Device\NfController::class, 'activate'])->middleware('throttle:10,1');
Route::middleware(['nfdevice', 'throttle:240,1'])->prefix('nf')->group(function () {
    Route::post('/events', [\App\Http\Controllers\Api\Device\NfController::class, 'events']);
    Route::post('/heartbeat', [\App\Http\Controllers\Api\Device\NfController::class, 'heartbeat']);
});
// وكيل جهاز الموظف UHR-Agent (D-15): يسأل عن الأوامر ويبلّغ نتيجتها بمفتاحه
Route::middleware(['agent', 'throttle:120,1'])->prefix('agent')->group(function () {
    Route::match(['get', 'post'], '/poll', [\App\Http\Controllers\Api\Hr\PcAgentController::class, 'poll']);
    Route::post('/commands/{id}', [\App\Http\Controllers\Api\Hr\PcAgentController::class, 'report'])->whereNumber('id');
});
// ملصق الفرع: الموظف يمسحه بهاتفه من حسابه
Route::middleware(['auth', 'fresh'])->group(function () {
    Route::get('/me/checkin/branch/{token}', [\App\Http\Controllers\Api\Employee\StickerController::class, 'info']);
    Route::post('/me/checkin/branch/{token}', [\App\Http\Controllers\Api\Employee\StickerController::class, 'checkin'])->middleware('throttle:10,1');
});

// جهاز الحضور وجسر القارئ: مفتاح الجهاز في X-Device-Key (بلا جلسة)
Route::middleware(['device', 'throttle:120,1'])->prefix('device')->group(function () {
    Route::get('/me', [TerminalController::class, 'me']);
    Route::post('/scan', [TerminalController::class, 'scan']);
    // بصّامة ZKTeco عبر الجسر (المهمة 17)
    Route::get('/zk/config', [\App\Http\Controllers\Api\Device\ZkController::class, 'config']);
    Route::post('/zk/punches', [\App\Http\Controllers\Api\Device\ZkController::class, 'punches']);
    Route::post('/zk/status', [\App\Http\Controllers\Api\Device\ZkController::class, 'status']);
});

// حماية الرواتب بخطوتين (SRS §4.4): لكل حساب بجلسة؛ المحاولات والإيقاف في SalaryVault
Route::middleware(['auth', 'fresh'])->prefix('me/mfa')->group(function () {
    Route::get('/', [VaultController::class, 'show']);
    Route::post('/lock', [VaultController::class, 'lock']);
    Route::post('/totp/enrol', [VaultController::class, 'enrol'])->middleware('throttle:10,1,mfa-totp-enrol');
    Route::post('/totp/confirm', [VaultController::class, 'confirm'])->middleware('throttle:20,1,mfa-totp-confirm');
    Route::post('/totp/verify', [VaultController::class, 'verifyApp'])->middleware('throttle:20,1,mfa-totp-verify');
    Route::post('/backup/verify', [VaultController::class, 'verifyBackup'])->middleware('throttle:20,1,mfa-backup-verify');
    Route::post('/otp/send', [VaultController::class, 'sendOtp'])->middleware('throttle:6,10,mfa-otp-send');
    Route::post('/otp/verify', [VaultController::class, 'verifyOtp'])->middleware('throttle:20,1,mfa-otp-verify');
    Route::post('/passkey/options', [VaultController::class, 'passkeyOptions'])->middleware('throttle:20,1,mfa-passkey-options');
    Route::post('/passkey/register', [VaultController::class, 'passkeyRegister'])->middleware('throttle:10,1,mfa-passkey-register');
    Route::post('/passkey/verify', [VaultController::class, 'passkeyVerify'])->middleware('throttle:20,1,mfa-passkey-verify');
    Route::delete('/passkey/{id}', [VaultController::class, 'removePasskey'])->whereNumber('id');
    Route::delete('/', [VaultController::class, 'reset'])->middleware('throttle:5,1,mfa-reset');
    Route::post('/link', [VaultController::class, 'linkStart'])->middleware('throttle:20,1,mfa-link');
    Route::get('/link/{token}', [VaultController::class, 'linkStatus'])->where('token', '[A-Za-z0-9]{40}');
    Route::get('/link/{token}/info', [VaultController::class, 'linkInfo'])->where('token', '[A-Za-z0-9]{40}');
    Route::post('/link/{token}', [VaultController::class, 'linkDecide'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1,mfa-link-decide');
});
Route::middleware(['auth', 'fresh'])->prefix('me/salary-access')->group(function () {
    Route::get('/', [VaultController::class, 'grants']);
    Route::post('/', [VaultController::class, 'requestGrant'])->middleware('throttle:10,1,salary-access');
    Route::post('/{id}/cancel', [VaultController::class, 'cancelGrant'])->whereNumber('id');
});
Route::middleware(['auth', 'fresh', 'portal:hr'])->prefix('hr/vault-settings')->group(function () {
    Route::get('/', [VaultController::class, 'settings'])->middleware('perm:settings,view');
    Route::put('/', [VaultController::class, 'saveSettings'])->middleware('perm:settings,edit');
    Route::get('/grants', [VaultController::class, 'allGrants'])->middleware('perm:settings,view');
    Route::post('/grants/{id}/revoke', [VaultController::class, 'revokeGrant'])->whereNumber('id');
});

// M16 — إدارة النظام (11a): بيانات الشركة، الإدارات، سلاسل الاعتماد، المستخدمون والأدوار، قنوات الإشعار وقوالبها
Route::middleware(['auth', 'fresh', 'portal:hr'])->prefix('hr/admin')->group(function () {
    Route::get('/company', [AdminCompanyController::class, 'show'])->middleware('perm:settings,view');
    Route::post('/company', [AdminCompanyController::class, 'update'])->middleware('perm:settings,edit');
    Route::get('/departments', [AdminDepartmentController::class, 'index'])->middleware('perm:org,view');
    Route::post('/departments', [AdminDepartmentController::class, 'store'])->middleware('perm:org,edit');
    Route::put('/departments/{id}', [AdminDepartmentController::class, 'update'])->whereNumber('id')->middleware('perm:org,edit');
    Route::get('/chains', [AdminChainController::class, 'index'])->middleware('perm:settings,view');
    Route::put('/chains-no-manager', [AdminChainController::class, 'noManager'])->middleware('perm:settings,edit');
    Route::put('/chains/{type}', [AdminChainController::class, 'update'])->where('type', '[a-z_]+(:[A-Z0-9-]+)?(_high)?')->middleware('perm:settings,edit');
    Route::delete('/chains/{type}', [AdminChainController::class, 'destroy'])->where('type', '[a-z_]+(:[A-Z0-9-]+)?(_high)?')->middleware('perm:settings,edit');
    Route::put('/chain-rules/{type}', [AdminChainController::class, 'rules'])->where('type', '[a-z_]+')->middleware('perm:settings,edit');
    Route::get('/users', [AdminUserController::class, 'index'])->middleware('perm:users,view');
    Route::post('/users', [AdminUserController::class, 'store'])->middleware('perm:users,create');
    Route::put('/users/settings', [AdminUserController::class, 'saveSettings'])->middleware('perm:settings,edit');
    Route::get('/mail-log', [\App\Http\Controllers\Api\MailLogController::class, 'company'])->middleware('perm:settings,view');
    Route::put('/users/{id}', [AdminUserController::class, 'update'])->whereNumber('id')->middleware('perm:users,edit');
    Route::post('/users/{id}/{action}', [AdminUserController::class, 'action'])->whereNumber('id')->where('action', 'reset-password|deactivate|activate|unlock|reset-mfa')->middleware(['perm:users,edit', 'throttle:30,1']);
    Route::get('/channels', [AdminChannelController::class, 'index'])->middleware('perm:settings,view');
    Route::put('/channels/{key}', [AdminChannelController::class, 'updateChannel'])->where('key', 'email|sms|whatsapp')->middleware('perm:settings,edit');
    Route::put('/templates/{id}', [AdminChannelController::class, 'updateTemplate'])->whereNumber('id')->middleware('perm:settings,edit');
    // 11b: سجل التدقيق والنسخ الاحتياطي
    Route::get('/audit', [AdminAuditController::class, 'index'])->middleware('perm:audit,view');
    Route::get('/audit/export', [AdminAuditController::class, 'export'])->middleware('perm:audit,export');
    Route::get('/audit/archives', [AdminAuditController::class, 'archives'])->middleware('perm:audit,archive');
    Route::get('/audit/archives/{month}', [AdminAuditController::class, 'archiveFile'])->where('month', '\d{4}-\d{2}')->middleware('perm:audit,archive');
    Route::put('/audit/settings', [AdminAuditController::class, 'saveSettings'])->middleware('perm:settings,edit');
    Route::get('/backups', [AdminBackupController::class, 'index'])->middleware('perm:settings,view');
    Route::post('/backups', [AdminBackupController::class, 'store'])->middleware(['perm:settings,edit', 'throttle:6,10,company-backup']);
    Route::get('/backups/{id}/download', [AdminBackupController::class, 'download'])->whereNumber('id')->middleware('perm:settings,edit');
    Route::put('/backups/settings', [AdminBackupController::class, 'saveSettings'])->middleware('perm:settings,edit');
});

// مكتبة السياسات (D-26) — للبوابتين: الكل يقرأ ويبحث، وإدارة المكتبة بصلاحيات «السياسات»
Route::middleware(['auth', 'fresh', 'perm:policies,view'])->prefix('policies')->group(function () {
    Route::get('/', [PolicyLibraryController::class, 'index']);
    Route::get('/search', [PolicyLibraryController::class, 'search']);
    Route::get('/{id}', [PolicyLibraryController::class, 'show'])->whereNumber('id');
    Route::post('/', [PolicyLibraryController::class, 'store'])->middleware('perm:policies,create');
    Route::put('/{id}', [PolicyLibraryController::class, 'update'])->whereNumber('id')->middleware('perm:policies,edit');
    Route::post('/{id}/versions', [PolicyLibraryController::class, 'addVersion'])->whereNumber('id')->middleware('perm:policies,edit');
    Route::post('/{id}/archive', [PolicyLibraryController::class, 'archive'])->whereNumber('id')->middleware('perm:policies,archive');
    Route::get('/versions/{id}/reads', [PolicyLibraryController::class, 'reads'])->whereNumber('id')->middleware('perm:policies,edit');
    Route::post('/versions/{id}', [PolicyLibraryController::class, 'updateVersion'])->whereNumber('id')->middleware('perm:policies,edit');   // multipart
    Route::post('/versions/{id}/publish', [PolicyLibraryController::class, 'publish'])->whereNumber('id')->middleware('perm:policies,edit');
    Route::delete('/versions/{id}', [PolicyLibraryController::class, 'destroyVersion'])->whereNumber('id')->middleware('perm:policies,edit');
    Route::put('/paragraphs/{id}', [PolicyLibraryController::class, 'link'])->whereNumber('id')->middleware('perm:policies,edit');
});

// «الساحة» (12a) — للبوابتين
Route::middleware(['auth', 'fresh', 'perm:space,view'])->prefix('space')->group(function () {
    $C = \App\Http\Controllers\Api\SpaceController::class;
    Route::get('/', [$C, 'index']);
    Route::get('/people', [$C, 'people']);
    Route::get('/colleagues', [$C, 'colleagues']);
    Route::post('/praise', [$C, 'praise'])->middleware(['perm:space,create', 'throttle:20,1,space-praise']);
    Route::get('/posts/{id}', [$C, 'post'])->whereNumber('id');
    Route::post('/posts', [$C, 'store'])->middleware(['perm:space,create', 'throttle:30,1,space-post']);
    Route::put('/posts/{id}', [$C, 'update'])->whereNumber('id');
    Route::delete('/posts/{id}', [$C, 'destroy'])->whereNumber('id');
    Route::post('/posts/{id}/pin', [$C, 'pin'])->whereNumber('id');
    Route::post('/posts/{id}/vote', [$C, 'vote'])->whereNumber('id');
    Route::post('/posts/{id}/best', [$C, 'best'])->whereNumber('id');
    Route::post('/posts/{id}/comments', [$C, 'comment'])->whereNumber('id')->middleware(['perm:space,create', 'throttle:60,1,space-comment']);
    Route::put('/comments/{id}', [$C, 'updateComment'])->whereNumber('id');
    Route::delete('/comments/{id}', [$C, 'destroyComment'])->whereNumber('id');
    Route::post('/{target}/{id}/react', [$C, 'react'])->where('target', 'post|comment')->whereNumber('id')->middleware('throttle:120,1,space-react');
    Route::post('/{target}/{id}/report', [$C, 'report'])->where('target', 'post|comment')->whereNumber('id')->middleware('throttle:20,1,space-report');
    Route::post('/communities', [$C, 'storeCommunity']);
    Route::put('/communities/{id}', [$C, 'updateCommunity'])->whereNumber('id');
    Route::post('/communities/{id}/archive', [$C, 'archiveCommunity'])->whereNumber('id');
    Route::post('/communities/{id}/join', [$C, 'join'])->whereNumber('id');
    Route::post('/communities/{id}/leave', [$C, 'leave'])->whereNumber('id');
    Route::get('/communities/{id}/members', [$C, 'members'])->whereNumber('id');
    Route::post('/communities/{id}/members', [$C, 'setMember'])->whereNumber('id');
    Route::get('/moderation', [$C, 'reports'])->middleware('perm:space,decide');
    Route::post('/moderation/{target}/{id}', [$C, 'decide'])->where('target', 'post|comment')->whereNumber('id')->middleware('perm:space,decide');
    Route::get('/settings', [$C, 'settings']);
    Route::put('/settings', [$C, 'saveSettings'])->middleware('perm:settings,edit');
    Route::put('/praise-settings', [$C, 'savePraiseSettings'])->middleware('perm:settings,edit');
});

// «المساعد» (13) — للبوابتين (حسابات الشركات)
Route::middleware(['auth', 'fresh'])->prefix('assistant')->group(function () {
    $C = \App\Http\Controllers\Api\AssistantController::class;
    Route::get('/', [$C, 'index']);
    Route::post('/ask', [$C, 'ask'])->middleware('throttle:30,1,assistant-ask');
    Route::post('/messages/{id}/action', [$C, 'action'])->whereNumber('id')->middleware('throttle:60,1,assistant-action');
    Route::delete('/', [$C, 'clear']);
    Route::get('/settings', [$C, 'settings'])->middleware('perm:settings,view');
    Route::put('/settings', [$C, 'saveSettings'])->middleware('perm:settings,edit');
});

// الدفعة 18 — دليل الترميز (SRS الأنظمة الأساسية، الجزء A): القراءة الموحدة لكل حساب، والإدارة لأصحاب صلاحية «codes»
Route::middleware(['auth', 'fresh'])->get('/cs/lists/{key}/items', [\App\Http\Controllers\Api\Hr\Admin\CodesController::class, 'lookup']);
Route::middleware(['auth', 'fresh', 'portal:hr', 'perm:codes,view'])->prefix('cs')->controller(\App\Http\Controllers\Api\Hr\Admin\CodesController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/lists/{key}', 'show');
    Route::get('/lists/{key}/impact/{id}', 'impact');
    Route::post('/lists/{key}/items', 'store')->middleware('perm:codes,create');
    Route::put('/items/{id}', 'update')->middleware('perm:codes,edit');
    Route::post('/lists/{key}/items/{id}/status', 'status')->middleware('perm:codes,edit');
    Route::post('/lists', 'saveList')->middleware(['perm:codes,create', 'perm:settings,edit']);
    Route::put('/lists/{key}', 'saveList')->middleware(['perm:codes,edit', 'perm:settings,edit']);
    Route::get('/lists/{key}/export', 'export')->middleware('perm:codes,export');
    Route::get('/lists/{key}/template', 'template')->middleware('perm:codes,create');
    Route::post('/lists/{key}/import/preview', 'preview')->middleware('perm:codes,create');
    Route::post('/lists/{key}/import', 'import')->middleware('perm:codes,create');
    Route::post('/sector', 'sector')->middleware('perm:codes,create');
    Route::get('/documents', 'documents');
    Route::get('/lists/{key}/suggest', 'suggestItem')->where('key', '[a-z_]+');
    Route::post('/lists/{key}/inherit', 'inherit')->where('key', '[a-z_]+');
    Route::get('/requests', 'requests');
    Route::post('/requests', 'submit')->middleware('perm:codes,create');
    Route::post('/requests/{id}/decide', 'decide')->middleware('perm:codes,decide');
    Route::post('/requests/{id}/cancel', 'cancel');
    Route::post('/simulate', 'simulate');
    Route::post('/approve', 'approve')->middleware('perm:codes,decide');
    Route::get('/versions', 'versions');
    Route::get('/versions/compare', 'compare');
    Route::get('/book', 'book')->middleware('perm:codes,print');
    Route::post('/book/print', 'printed')->middleware('perm:codes,print');
    Route::get('/reports', 'reports');
    Route::get('/generate/{tpl}', 'generate');
    Route::put('/settings', 'saveSettings')->middleware('perm:settings,edit');
});

// الدفعة 19 — العقود والتجديد وتقييم فترة التجربة (SRS الأنظمة الأساسية، الجزء D)
Route::middleware(['auth', 'fresh', 'portal:hr', 'perm:contracts,view'])->prefix('hr/contracts')->controller(\App\Http\Controllers\Api\Hr\ContractController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/cases', 'cases');
    Route::get('/cases/{id}', 'showCase')->whereNumber('id');
    Route::post('/cases', 'openCase')->middleware('perm:contracts,create');
    Route::post('/cases/bulk', 'bulk')->middleware('perm:contracts,decide');
    Route::post('/cases/{id}/evaluate', 'evaluate');
    Route::post('/cases/{id}/review', 'review')->middleware('perm:contracts,edit');
    Route::post('/cases/{id}/decide', 'decide')->middleware('perm:contracts,decide');
    Route::get('/list', 'contracts');
    Route::get('/reports', 'reports');
    Route::get('/settings', 'settings');
    Route::put('/settings', 'saveSettings')->middleware('perm:settings,edit');
    Route::get('/print/{kind}/{id}', 'print')->whereIn('kind', ['contract', 'evaluation', 'letter', 'annex'])->middleware('perm:contracts,print');
    Route::post('/', 'store')->middleware('perm:contracts,create');
    Route::get('/{id}', 'show')->whereNumber('id');
    Route::post('/{id}/sign', 'sign');
    Route::post('/{id}/upload', 'upload')->middleware('perm:contracts,edit');
    Route::post('/{id}/copies', 'copy')->middleware('perm:contracts,edit');
    Route::post('/{id}/cancel', 'cancel')->middleware('perm:contracts,edit');
    Route::post('/{id}/annexes', 'annex')->middleware('perm:contracts,edit');
});
Route::middleware(['auth', 'fresh'])->prefix('me/contracts')->controller(\App\Http\Controllers\Api\Employee\MyContractsController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/{id}/sign', 'sign');
    Route::post('/cases/{id}/evaluate', 'evaluate');
    Route::post('/cases/{id}/sign', 'signEval');
    Route::get('/print/{kind}/{id}', 'print')->whereIn('kind', ['contract', 'evaluation', 'letter']);
});

// الدفعة 20 — المهمات والسفر والمكافآت وبنود الراتب (SRS الأنظمة الأساسية، الجزء B) — البوابتان، والصلاحيات في الخدمات
Route::middleware(['auth', 'fresh'])->prefix('missions')->controller(\App\Http\Controllers\Api\MissionController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::post('/files', 'upload')->middleware('throttle:60,1');
    Route::get('/bonuses', 'bonuses');
    Route::post('/bonuses', 'giveBonus');
    Route::get('/pay-lines', 'payLines');
    Route::post('/pay-lines/{id}/reverse', 'reverse');
    Route::get('/reports', 'reports');
    Route::get('/export', 'export');
    Route::get('/settings', 'settings');
    Route::put('/settings', 'saveSettings');
    Route::get('/{id}', 'show')->whereNumber('id');
    Route::put('/{id}', 'update')->whereNumber('id');
    Route::get('/{id}/print', 'print')->whereNumber('id');
    Route::post('/{id}/invites', 'invite')->whereNumber('id');
    Route::get('/calendar', 'calendar');
    Route::get('/{id}/mentionable', 'mentionable')->whereNumber('id');
    foreach (['submit', 'progress', 'request-close' => 'requestClose', 'review', 'pay-advance' => 'payAdvance', 'settlement', 'audit', 'cancel', 'amend', 'comments' => 'comment'] as $path => $action)
        Route::post('/{id}/'.(is_int($path) ? $action : $path), $action)->whereNumber('id');
});

// الدفعة 22 — غير الموظفين: المتطوعون والعقود القصيرة والاستشاريون وقائمة الخبراء (الجزء E)
Route::middleware(['auth', 'fresh', 'portal:hr', 'perm:externals,view'])->prefix('hr/externals')->controller(\App\Http\Controllers\Api\Hr\ExternalController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/logs', 'pendingLogs');
    Route::post('/logs/decide', 'approveLogs');
    Route::get('/assignments', 'assignments');
    Route::get('/assignments/{id}', 'assignment_show')->whereNumber('id');
    Route::get('/payments', 'payments');
    Route::get('/opportunities', 'opportunities');
    Route::get('/reports', 'reports');
    Route::get('/settings', 'settings');
    Route::get('/expert-link', 'expertLink');
    Route::get('/engagements/{id}/certificate', 'certificate')->whereNumber('id');
    Route::get('/engagements/{id}/agreement', 'agreement')->whereNumber('id');
    Route::post('/files', 'upload')->middleware('throttle:60,1');
    Route::get('/{id}', 'show')->whereNumber('id');
    Route::match(['get', 'post'], '/{id}/card', 'card')->whereNumber('id');
    // المشرف يسجّل ويصادق ساعات من يشرف عليهم وينهي تكليفهم (يُفحص في الخدمة)
    Route::post('/engagements/{id}/logs', 'log')->whereNumber('id');
    Route::post('/engagements/{id}/end', 'end')->whereNumber('id');
    Route::post('/engagements/{id}/checklist', 'checklist')->whereNumber('id');
    Route::post('/engagements/{id}/expense', 'expense')->whereNumber('id');
    Route::post('/engagements/{id}/decide', 'decide')->whereNumber('id');
    Route::post('/payments/{id}', 'decidePayment')->whereNumber('id');
    Route::middleware('perm:externals,create')->group(function () {
        Route::post('/', 'store');
        Route::post('/assignments', 'storeAssignment');
        Route::post('/opportunities', 'saveOpportunity');
    });
    Route::middleware('perm:externals,edit')->group(function () {
        Route::put('/{id}', 'update')->whereNumber('id');
        Route::post('/{id}/status', 'status')->whereNumber('id');
        Route::post('/{id}/account', 'account')->whereNumber('id');
        Route::post('/{id}/engagements', 'engage')->whereNumber('id');
        Route::post('/{id}/convert', 'convert')->whereNumber('id');
        Route::put('/engagements/{id}', 'updateEngagement')->whereNumber('id');
        Route::post('/engagements/{id}/submit', 'submit')->whereNumber('id');
        Route::post('/engagements/{id}/sign', 'sign')->whereNumber('id');
        Route::put('/assignments/{id}', 'updateAssignment')->whereNumber('id');
        Route::post('/assignments/{id}/shortlist', 'shortlist')->whereNumber('id');
        Route::post('/assignments/{id}/select', 'select')->whereNumber('id');
        Route::post('/assignments/{id}/contract', 'contract')->whereNumber('id');
        Route::post('/assignments/{id}/pledge', 'pledge')->whereNumber('id');
        Route::post('/assignments/{id}/cancel', 'cancelAssignment')->whereNumber('id');
        Route::post('/deliverables/{id}/submit', 'deliver')->whereNumber('id');
        Route::post('/deliverables/{id}/review', 'reviewDeliverable')->whereNumber('id');
        Route::post('/assignments/{id}/rate', 'rate')->whereNumber('id');
        Route::put('/opportunities/{id}', 'saveOpportunity')->whereNumber('id');
    });
    Route::put('/settings', 'saveSettings')->middleware('perm:settings,edit');
});
// المشرف (موظف من أي بوابة) يصادق ساعات المتطوعين تحت إشرافه
Route::middleware(['auth', 'fresh'])->prefix('me/volunteer-hours')->controller(\App\Http\Controllers\Api\Hr\ExternalController::class)->group(function () {
    Route::get('/', 'pendingLogs');
    Route::post('/', 'approveLogs');
});
// بوابة المتطوع والخبير
Route::middleware(['auth', 'fresh', 'portal:external'])->prefix('ext')->controller(\App\Http\Controllers\Api\ExternalPortalController::class)->group(function () {
    Route::get('/', 'home');
    Route::post('/engagements/{id}/sign', 'sign')->whereNumber('id');
    Route::post('/engagements/{id}/logs', 'log')->whereNumber('id')->middleware('throttle:30,1');
    Route::post('/engagements/{id}/expense', 'expense')->whereNumber('id');
    Route::get('/engagements/{id}/certificate', 'certificate')->whereNumber('id');
    Route::post('/assignments/{id}/pledge', 'pledge')->whereNumber('id');
    Route::post('/deliverables/{id}', 'deliver')->whereNumber('id');
    Route::put('/profile', 'profile');
    Route::post('/files', 'upload')->middleware('throttle:30,1');
});
// عام: فرصة تطوع وتسجيل، تسجيل خبير، التحقق من شهادة تطوع
Route::prefix('public')->controller(\App\Http\Controllers\Api\ExternalPortalController::class)->group(function () {
    Route::get('/volunteer/{token}', 'opportunity');
    Route::post('/volunteer/{token}', 'volunteer')->middleware('throttle:10,1');
    Route::get('/experts/{slug}', 'expertForm');
    Route::post('/experts/{slug}', 'expert')->middleware('throttle:6,1');
    Route::get('/verify/{code}', 'verify')->middleware('throttle:30,1');
});

// الدفعة 23 — التأهيل والتدريب والتطوير (TD): الصلاحيات تُفحص في الخدمات (الإدارة = training,edit بنطاق الكل)
Route::middleware(['auth', 'fresh', 'portal:hr', 'perm:training,view'])->prefix('td')->controller(\App\Http\Controllers\Api\TrainingController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/competencies', 'competencies');
    Route::put('/competencies/{id}', 'saveCompetency')->whereNumber('id');
    Route::post('/job-competencies', 'jobCompetencies');
    Route::post('/employee-competency', 'setEmployeeLevel');
    Route::get('/trainers', 'trainers');
    Route::post('/trainers', 'saveTrainer');
    Route::put('/trainers/{id}', 'saveTrainer')->whereNumber('id');
    Route::post('/centers', 'saveCenter');
    Route::put('/centers/{id}', 'saveCenter')->whereNumber('id');
    Route::post('/providers/{kind}/{id}/status', 'providerStatus')->whereIn('kind', ['trainer', 'center'])->whereNumber('id');
    Route::get('/programs', 'programs');
    Route::post('/programs', 'saveProgram');
    Route::put('/programs/{id}', 'saveProgram')->whereNumber('id');
    Route::get('/needs', 'needs');
    Route::post('/needs', 'storeNeed');
    Route::put('/needs/{id}', 'updateNeed')->whereNumber('id');
    Route::post('/needs/{id}/decide', 'decideNeed')->whereNumber('id');
    Route::get('/matrix', 'matrix');
    Route::get('/campaigns', 'campaigns');
    Route::post('/campaigns', 'storeCampaign');
    Route::post('/campaigns/{id}/close', 'closeCampaign')->whereNumber('id');
    Route::get('/campaigns/{id}/form/{dept}', 'campaignForm')->whereNumber(['id', 'dept']);
    Route::post('/campaigns/{id}/form/{dept}', 'submitCampaignForm')->whereNumber(['id', 'dept']);
    Route::get('/plans', 'plans');
    Route::post('/plans', 'storePlan');
    Route::get('/plans/{id}', 'plan')->whereNumber('id');
    Route::put('/plans/{id}', 'updatePlan')->whereNumber('id');
    Route::post('/plans/{id}/items', 'storeItem')->whereNumber('id');
    Route::put('/plan-items/{id}', 'updateItem')->whereNumber('id');
    Route::post('/plans/{id}/submit', 'submitPlan')->whereNumber('id');
    Route::post('/plans/{id}/decide', 'decidePlan')->whereNumber('id');
    Route::get('/plans/{id}/export', 'planExport')->whereNumber('id');
    Route::get('/sessions', 'sessionsList');
    Route::post('/sessions', 'storeSession');
    Route::get('/sessions/{id}', 'session')->whereNumber('id');
    Route::put('/sessions/{id}', 'updateSession')->whereNumber('id');
    Route::post('/sessions/{id}/nominate', 'nominate')->whereNumber('id');
    Route::post('/sessions/{id}/attendance', 'attendance')->whereNumber('id');
    Route::post('/sessions/{id}/scores', 'scores')->whereNumber('id');
    Route::post('/sessions/{id}/{action}', 'sessionAction')->whereNumber('id')->whereIn('action', ['complete', 'close', 'cancel', 'rate', 'logistics', 'kpi']);
    Route::post('/enrollments/{id}/{action}', 'enrollment')->whereNumber('id')->whereIn('action', ['confirm', 'withdraw', 'manager', 'failure']);
    Route::get('/commitments', 'commitments');
    Route::post('/commitments/{id}/{action}', 'commitment')->whereNumber('id')->whereIn('action', ['sign', 'decide']);
    Route::get('/calendar', 'calendar');
    Route::get('/certificates', 'certificates');
    Route::post('/certificates', 'uploadCertificate');
    Route::get('/certificates/{id}', 'certificate')->whereNumber('id');
    Route::post('/certificates/{id}/{action}', 'certificateAction')->whereNumber('id')->whereIn('action', ['verify', 'revoke']);
    Route::get('/qualifications', 'qualifications');
    Route::post('/qualifications', 'generateQualification');
    Route::post('/qualifications/{id}/{action}', 'qualificationAction')->whereNumber('id')->whereIn('action', ['sign', 'evaluate', 'stations']);
    Route::get('/impacts', 'impacts');
    Route::post('/impacts/{id}', 'impact')->whereNumber('id');
    Route::get('/cbps', 'cbps');
    Route::post('/cbps', 'saveCbp');
    Route::put('/cbps/{id}', 'saveCbp')->whereNumber('id');
    Route::post('/cbps/{id}/push', 'pushCbp')->whereNumber('id');
    Route::get('/reports', 'reports');
    Route::get('/employees/{id}/record', 'record')->whereNumber('id');
    Route::get('/settings', 'settings');
    Route::put('/settings', 'saveSettings')->middleware('perm:settings,edit');
    Route::post('/files', 'upload')->middleware('throttle:60,1');
});
// الدفعة 27 — إكمال موديول التدريب
Route::middleware(['auth', 'fresh', 'portal:hr', 'perm:training,view'])->prefix('td')->controller(\App\Http\Controllers\Api\TrainingExtraController::class)->group(function () {
    Route::get('/rooms', 'rooms');
    Route::post('/rooms', 'saveRoom');
    Route::put('/rooms/{id}', 'saveRoom')->whereNumber('id');
    Route::post('/sessions/{id}/quote', 'quote')->whereNumber('id');
    Route::post('/sessions/{id}/postpone', 'postpone')->whereNumber('id');
    Route::post('/sessions/{id}/reopen', 'reopen')->whereNumber('id');
    Route::post('/sessions/{id}/summary', 'summarize')->whereNumber('id')->middleware('throttle:6,1');
    Route::post('/enrollments/{id}/exclude', 'exclude')->whereNumber('id');
    Route::get('/history', 'history');
    Route::post('/history', 'saveHistory');
    Route::put('/history/{id}', 'saveHistory')->whereNumber('id');
    Route::delete('/history/{id}', 'deleteHistory')->whereNumber('id');
    Route::get('/needs/import/template', 'needsTemplate');
    Route::post('/needs/import/preview', 'needsPreview');
    Route::post('/needs/import', 'needsImport');
    Route::get('/reports/{kind}', 'reports')->whereIn('kind', ['scorecard', 'costs', 'impact', 'impacts', 'stage', 'group']);
    Route::get('/export/{kind}', 'export')->whereIn('kind', ['costs', 'scorecard', 'impacts', 'summary']);
    Route::post('/engagements/{id}/stage-fee', 'stageFee')->whereNumber('id');
    Route::get('/print/{code}/{id}', 'print')->where('code', '[A-Za-z0-9]{2,5}')->whereNumber('id');
});
Route::middleware(['auth', 'fresh'])->controller(\App\Http\Controllers\Api\TrainingExtraController::class)->group(function () {
    Route::get('/me/training/print/{code}/{id}', 'print')->where('code', '[A-Za-z0-9]{2,5}')->whereNumber('id');
    Route::get('/me/training/calendar-link', 'calendarLink');
    Route::post('/me/training/calendar-link', 'calendarLink');
});
Route::prefix('public')->controller(\App\Http\Controllers\Api\TrainingExtraController::class)->group(function () {
    Route::get('/td-calendar/{token}.ics', 'calendarFeed')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1');
    Route::get('/td-approve/{token}', 'managerInfo')->middleware('throttle:30,1');
    Route::post('/td-approve/{token}', 'managerAnswer')->middleware('throttle:10,1');
    Route::get('/td-commit/{token}', 'commitInfo')->middleware('throttle:30,1');
    Route::post('/td-commit/{token}/code', 'commitCode')->middleware('throttle:5,1');
    Route::post('/td-commit/{token}', 'commitSign')->middleware('throttle:10,1');
});
// الموظف والمدير والمدرب الداخلي (من أي بوابة)
Route::middleware(['auth', 'fresh'])->prefix('me/training')->controller(\App\Http\Controllers\Api\TrainingController::class)->group(function () {
    Route::get('/', 'me');
    Route::post('/{kind}/{id}/{action}', 'meAction')->whereIn('kind', ['commitments', 'enrollments', 'qualifications'])->whereNumber('id');
    Route::post('/checkin/{token}', 'checkin')->middleware('throttle:20,1');
    Route::post('/needs', 'storeNeed');
    Route::post('/certificates', 'uploadCertificate');
    Route::get('/impacts', 'impacts');
    Route::post('/impacts/{id}', 'impact')->whereNumber('id');
    Route::get('/calendar.ics', 'ical');
    Route::post('/files', 'upload')->middleware('throttle:30,1');
    Route::get('/sessions/{id}', 'session')->whereNumber('id');
    Route::post('/sessions/{id}/attendance', 'attendance')->whereNumber('id');
    Route::post('/sessions/{id}/scores', 'scores')->whereNumber('id');
});
Route::prefix('public')->controller(\App\Http\Controllers\Api\TrainingController::class)->group(function () {
    Route::get('/td-survey/{token}', 'surveyForm');
    Route::post('/td-survey/{token}', 'submitSurvey')->middleware('throttle:20,1');
    Route::get('/td-verify/{code}', 'verify')->middleware('throttle:30,1');
});
