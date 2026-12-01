<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Candidate;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Notice;
use App\Models\User;
use App\Notifications\TrialMail;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** الحسابات التجريبية: إنشاء ببيانات تجريبية، شريط المدة، «قراءة فقط» ثم القفل، التمديد والتحويل، والعزل */
class TrialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:30:00', 'Asia/Damascus'));
        $this->seed(TestDataSeeder::class);
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

    private function asPlatform(): void
    {
        $this->postJson('/api/auth/login', ['email' => 'platform@atmata.sy', 'password' => '123456'])->assertOk();
    }

    private function signOut(): void
    {
        $this->postJson('/api/auth/logout'); Auth::forgetGuards();
    }

    /** ينشئ تجربة ويفعّل حساب مديرها، ويعيد الشركة وهو مسجّل الدخول كمدير الشركة */
    private function trial(array $extra = []): Company
    {
        $this->asPlatform();
        $res = $this->postJson('/api/platform/trials', ['name_ar' => 'شركة النخبة', 'name_en' => 'Nukhba Co', 'slug' => 'nukhba', 'admin_email' => 'boss@nukhba.sy', 'contact' => 'أ. سامر', 'phone' => '0944000000'] + $extra)->assertCreated();
        $token = basename($res->json('admin.link'));
        $this->signOut();
        $this->postJson("/api/auth/activate/{$token}", ['password' => 'Trial-pass-2026', 'password_confirmation' => 'Trial-pass-2026'])->assertOk();
        return Company::where('slug', 'nukhba')->firstOrFail();
    }

    public function test_create_with_sample_data_and_states(): void
    {
        Notification::fake();
        $c = $this->trial();
        // البيانات التجريبية داخل الشركة فقط
        $this->assertSame(14, Employee::allCompanies()->where('company_id', $c->id)->count());
        $this->assertGreaterThan(50, AttendanceDay::allCompanies()->where('company_id', $c->id)->count());
        $this->assertSame(8, Candidate::allCompanies()->where('company_id', $c->id)->count());
        $this->assertSame(32, Employee::allCompanies()->where('company_id', Company::where('slug', 'uniqueness')->value('id'))->count());

        $me = $this->getJson('/api/auth/me')->assertOk();
        $this->assertSame('trial', $me->json('user.company.trial.status'));
        $this->assertSame(14, $me->json('user.company.trial.days_left'));
        $this->getJson('/api/hr/employees')->assertOk()->assertJsonCount(14, 'data');
        $this->postJson('/api/hr/schedules', [])->assertStatus(422);   // الكتابة متاحة أثناء التجربة (تحقق عادي)

        // تذكير قبل 3 أيام ثم يوم — مرة واحدة لكل منهما
        Carbon::setTestNow(now()->addDays(12));
        $this->artisan('trials:sweep')->assertSuccessful();
        $this->artisan('trials:sweep')->assertSuccessful();
        $this->assertSame(['remind:3'], $c->refresh()->trial_notified);
        Notification::assertSentToTimes(User::where('email', 'boss@nukhba.sy')->first(), TrialMail::class, 1);

        // بعد النهاية: قراءة فقط — العرض متاح، أي إضافة أو تعديل مرفوض
        Carbon::setTestNow(now()->addDays(3));
        $this->artisan('trials:sweep');
        $this->assertContains('read_only', $c->refresh()->trial_notified);
        $this->assertSame('read_only', $this->getJson('/api/auth/me')->json('user.company.trial.status'));
        $this->getJson('/api/hr/employees')->assertOk();
        $this->postJson('/api/hr/schedules', [])->assertForbidden()->assertJsonPath('code', 'trial_read_only');

        // بعد المهلة: مقفلة — الدخول وشاشة القفل فقط، والبيانات باقية
        Carbon::setTestNow(now()->addDays(8));
        $this->getJson('/api/hr/employees')->assertForbidden()->assertJsonPath('code', 'trial_locked');
        $this->assertSame('locked', $this->getJson('/api/auth/me')->assertOk()->json('user.company.trial.status'));
        $this->assertSame(14, Employee::allCompanies()->where('company_id', $c->id)->count());
        $this->artisan('trials:sweep');
        $this->assertContains('locked', $c->refresh()->trial_notified);

        // التمديد من المنصة يعيد الوصول، والتحويل لاشتراك يزيل التجربة نهائياً
        $this->signOut(); $this->asPlatform();
        $this->postJson("/api/platform/trials/{$c->id}/extend", ['days' => 10, 'reason' => 'x'])->assertStatus(422)->assertJsonValidationErrors('reason');
        $row = $this->postJson("/api/platform/trials/{$c->id}/extend", ['days' => 10, 'reason' => 'العميل يحتاج وقتاً إضافياً'])->assertOk()->json('data');
        $this->assertSame('trial', $row['status']);
        $this->assertSame(10, $row['days_left']);
        $this->assertArrayNotHasKey('employees_list', $row);
        $this->assertSame(14, $row['usage']['employees']);
        $this->postJson("/api/platform/trials/{$c->id}/convert", ['note' => 'دفع الاشتراك السنوي'])->assertOk()->assertJsonPath('data.status', 'converted');
        $this->assertNull($c->refresh()->trialStatus());
        $this->postJson("/api/platform/trials/{$c->id}/lock", ['reason' => 'اختبار القفل'])->assertStatus(409);
        $this->assertTrue(Notice::allCompanies()->where('company_id', $c->id)->where('link', 'trial')->exists());
    }

    public function test_empty_trial_lock_resend_settings_and_access(): void
    {
        Notification::fake();
        $this->asPlatform();
        $this->postJson('/api/platform/trials', ['name_ar' => 'x', 'name_en' => 'x', 'slug' => 'uniqueness', 'admin_email' => 'hr@uniqueness.sy'])->assertStatus(422)->assertJsonValidationErrors(['slug', 'admin_email']);
        $res = $this->postJson('/api/platform/trials', ['name_ar' => 'شركة فارغة', 'name_en' => 'Empty Co', 'slug' => 'empty-co', 'admin_email' => 'a@empty.sy', 'days' => 5, 'sample' => false])->assertCreated();
        $id = $res->json('data.id');
        $this->assertSame(0, Employee::allCompanies()->where('company_id', $id)->count());
        $this->assertSame(5, $res->json('data.days_left'));
        $this->assertFalse($res->json('data.admin.activated'));
        $this->assertStringContainsString('/activate/', $this->postJson("/api/platform/trials/{$id}/resend")->assertOk()->json('admin.link'));
        $this->postJson("/api/platform/trials/{$id}/lock", ['reason' => 'طلب العميل'])->assertOk()->assertJsonPath('data.status', 'locked');
        $this->getJson('/api/platform/trials?status=locked')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('counts.locked', 1);
        $this->putJson('/api/platform/trials/settings', ['days' => 21, 'read_only_days' => 3, 'remind_days' => [1, 5, 1], 'sample' => false, 'max_extend_days' => 30, 'contact_ar' => 'اتصل بنا', 'contact_en' => 'Call us', 'contact_email' => 'sales@atmata.sy'])
            ->assertOk()->assertJsonPath('settings.remind_days', [5, 1])->assertJsonPath('settings.days', 21);
        // لا يصل إلى لوحة التجارب إلا مدير المنصة
        $this->signOut();
        $this->postJson('/api/auth/login', ['email' => 'hr@uniqueness.sy', 'password' => '123456'])->assertOk();
        $this->getJson('/api/platform/trials')->assertForbidden();
        $this->assertNull($this->getJson('/api/auth/me')->json('user.company.trial'));
    }

    public function test_demo_accounts_for_every_role(): void
    {
        Notification::fake();
        $this->asPlatform();
        $this->postJson('/api/platform/trials', ['name_ar' => 'شركة العرض', 'name_en' => 'Demo Co', 'slug' => 'demo', 'admin_email' => 'sales@demo.sy', 'accounts' => true])
            ->assertStatus(422)->assertJsonValidationErrors(['accounts_password']);
        $res = $this->postJson('/api/platform/trials', ['name_ar' => 'شركة العرض', 'name_en' => 'Demo Co', 'slug' => 'demo', 'admin_email' => 'sales@demo.sy', 'accounts' => true, 'accounts_password' => 'Demo-2026'])->assertCreated();
        $emails = array_column($res->json('accounts'), 'email');
        $this->assertSame(['admin@demo.demo', 'sami.ahmad@demo.demo', 'layla.haddad@demo.demo', 'rana.youssef@demo.demo', 'karim.nasr@demo.demo', 'majed.salloum@demo.demo', 'dima.khalil@demo.demo', 'applicant3@demo.demo'], $emails);
        $c = Company::where('slug', 'demo')->firstOrFail();
        $this->signOut();
        // كل حساب يدخل فوراً بكلمة المرور المختارة وبأدواره
        $this->postJson('/api/auth/login', ['email' => 'layla.haddad@demo.demo', 'password' => 'Demo-2026'])->assertOk();
        $me = $this->getJson('/api/auth/me')->assertOk();
        $this->assertSame($c->slug, $me->json('user.company.slug'));
        $this->assertContains('hr_director', $me->json('user.roles'));
        $this->getJson('/api/hr/employees')->assertOk()->assertJsonCount(14, 'data');
        $this->signOut();
        $this->postJson('/api/auth/login', ['email' => 'dima.khalil@demo.demo', 'password' => 'Demo-2026'])->assertOk();
        $this->assertSame('employee', $this->getJson('/api/auth/me')->json('user.portal'));
        $this->signOut();
        $this->postJson('/api/auth/login', ['email' => 'applicant3@demo.demo', 'password' => 'Demo-2026'])->assertOk();
        $this->getJson('/api/me/applications')->assertOk()->assertJsonCount(1, 'data');
        // بلا بيانات تجريبية لا تُنشأ حسابات
        $this->signOut(); $this->asPlatform();
        $this->postJson('/api/platform/trials', ['name_ar' => 'ب', 'name_en' => 'B Co', 'slug' => 'b-co', 'admin_email' => 'b@b.sy', 'sample' => false, 'accounts' => true, 'accounts_password' => 'Demo-2026'])
            ->assertCreated()->assertJsonCount(0, 'accounts');
    }
}
