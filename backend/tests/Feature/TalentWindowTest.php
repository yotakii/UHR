<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Notice;
use App\Models\TalentProfile;
use App\Models\TalentVerification;
use App\Models\User;
use App\Services\Talent\Windows;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** UHR TALENT (29e): نوافذ التوظيف بوصول مبكر معلن للشركاء، تقييم الكفاءة V3، نتائج الدفعات، والتقرير المجمّع بحد k */
class TalentWindowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-12 10:30:00', 'Asia/Damascus'));
        $this->seed(TestDataSeeder::class);
        Storage::fake('local');
        Notification::fake();
        \App\Support\Settings::putPlatform('talent', ['verify' => ['required' => false]]);   // تأكيد البريد له اختباره الخاص (TalentNotesTest)
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

    private function login(string $email, string $pw = '123456'): void
    {
        $this->postJson('/api/auth/logout');
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => $pw])->assertOk();
    }

    public function test_window_early_access_assessment_outcomes_and_report(): void
    {
        // مؤسسة معتمدة + دفعة + خريجة موثّقة بملف منشور
        $this->post('/api/public/talent/employers', ['type' => 'institution', 'inst_kind' => 'tourism_school', 'name_ar' => 'المدرسة الفندقية', 'governorate' => 'LAT', 'cr_no' => 'M-1',
            'contact_name' => 'هالة مراد', 'email' => 'reg@hotel-school.sy', 'phone' => '+963 41 222 333', 'agree' => true, 'doc' => UploadedFile::fake()->create('lic.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated();
        $this->login('platform@atmata.sy');
        $rid = $this->getJson('/api/platform/talent/employers')->json('data.0.id');
        $this->postJson("/api/platform/talent/employers/{$rid}/approve", ['slug' => 'hotel-school', 'name_en' => 'Hotel School'])->assertOk();
        User::where('email', 'reg@hotel-school.sy')->firstOrFail()->forceFill(['password' => 'Inst#2026pass', 'activated_at' => now(), 'invite_hash' => null])->save();
        $inst = Company::where('slug', 'hotel-school')->firstOrFail();
        $this->login('reg@hotel-school.sy', 'Inst#2026pass');
        $cid = $this->postJson('/api/hr/institute/cohorts', ['name' => 'دفعة 2026', 'program' => 'فندقة', 'year' => 2026])->assertCreated()->json('data.id');
        $this->post("/api/hr/institute/cohorts/{$cid}/import", ['file' => UploadedFile::fake()->createWithContent('c.csv', "student_no,name,major,degree,grad_year,grade,honors\nH-1,ريم سليمان,فندقة,diploma,2026,جيد,0"), 'commit' => 1], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.imported', true);

        $this->postJson('/api/auth/logout');
        $this->postJson('/api/public/talent/register', ['name' => 'ريم', 'family_name' => 'سليمان', 'email' => 'reem@mail.sy', 'password' => 'Talent#2026', 'password_confirmation' => 'Talent#2026', 'agree' => true, 'adult' => true])->assertCreated();
        $this->putJson('/api/me/talent', ['section' => 'education', 'data' => ['education' => [['degree' => 'diploma', 'institution' => 'المدرسة الفندقية', 'major' => 'فندقة', 'year' => 2026]]]])->assertOk();
        $this->postJson('/api/me/talent/verifications', ['institution_id' => $inst->id, 'index' => 0, 'student_no' => 'H-1'])->assertOk();
        $p = TalentProfile::firstOrFail();
        $p->update(['status' => 'published', 'consents' => ['profile' => ['at' => now()->toIso8601String(), 'version' => '1.0'], 'showcase' => ['at' => now()->toIso8601String(), 'version' => '1.0'], 'marketing' => null]]);

        $uni = Company::where('slug', 'uniqueness')->firstOrFail();
        $this->login('reg@hotel-school.sy', 'Inst#2026pass');
        $this->postJson('/api/hr/institute/verifications/matched')->assertOk()->assertJsonPath('verified', 1);
        // تقييم كفاءة V3 (للموثّقين فقط)
        $this->postJson('/api/hr/institute/assessments', ['profile_id' => 999999, 'skill' => 'Excel', 'score' => 80, 'passed' => true, 'assessed_on' => '2026-10-10'])->assertUnprocessable();
        $this->postJson('/api/hr/institute/assessments', ['profile_id' => $p->id, 'skill' => 'الاستقبال الفندقي', 'score' => 88, 'passed' => true, 'assessed_on' => '2026-10-10'])->assertCreated();

        // نافذة: تبدأ بعد 5 أيام، وصول مبكر 3 أيام للفرادة فقط
        $this->postJson('/api/hr/institute/windows', ['title' => 'نافذة توظيف الفندقة 2026', 'starts_on' => '2026-10-17', 'ends_on' => '2026-10-31', 'cohort_ids' => [$cid],
            'sectors' => ['hospitality'], 'early_days' => 3, 'partner_ids' => []])->assertUnprocessable()->assertJsonValidationErrors(['partner_ids']);
        $wid = $this->postJson('/api/hr/institute/windows', ['title' => 'نافذة توظيف الفندقة 2026', 'starts_on' => '2026-10-17', 'ends_on' => '2026-10-31', 'cohort_ids' => [$cid],
            'sectors' => ['hospitality'], 'early_days' => 3, 'partner_ids' => [$uni->id]])->assertCreated()->json('data.id');
        $this->postJson("/api/hr/institute/windows/{$wid}/status", ['status' => 'published'])->assertOk()->assertJsonPath('data.phase', 'upcoming')->assertJsonPath('data.graduates', 1);
        $this->getJson('/api/public/talent/windows')->assertOk()->assertJsonPath('data.0.partners.0.id', $uni->id);

        $this->login('hr@uniqueness.sy');
        $this->getJson('/api/hr/talent')->assertOk()->assertJsonCount(0, 'windows');
        Carbon::setTestNow(Carbon::parse('2026-10-14 09:00:00', 'Asia/Damascus'));   // ضمن الوصول المبكر
        app(Windows::class)->sweep();
        $this->assertTrue(Notice::allCompanies()->where('company_id', $uni->id)->where('link', 'talent-window')->exists());
        $this->assertFalse(Notice::allCompanies()->where('company_id', Company::where('slug', 'atmata')->value('id'))->where('link', 'talent-window')->exists());
        $this->getJson('/api/hr/talent')->assertOk()->assertJsonPath('windows.0.id', $wid);
        $this->getJson("/api/hr/talent?window={$wid}")->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.assessments.0.level', 'V3');
        $this->login('hr@atmata.sy');
        $this->getJson('/api/hr/talent')->assertOk()->assertJsonCount(0, 'windows');
        $this->getJson("/api/hr/talent?window={$wid}")->assertOk()->assertJsonPath('total', 0);
        Carbon::setTestNow(Carbon::parse('2026-10-17 09:00:00', 'Asia/Damascus'));   // الافتتاح للجميع
        app(Windows::class)->sweep();
        $this->getJson('/api/hr/talent')->assertOk()->assertJsonPath('windows.0.phase', 'open');
        $this->assertTrue(Notice::allCompanies()->where('company_id', Company::where('slug', 'atmata')->value('id'))->where('link', 'talent-window')->exists());

        // نتائج الدفعة لدى المؤسسة، والشارة لدى صاحبة الملف
        $this->login('reg@hotel-school.sy', 'Inst#2026pass');
        $this->getJson('/api/hr/institute/outcomes')->assertOk()->assertJsonPath('data.0.claimed', 1)->assertJsonPath('data.0.verified', 1)->assertJsonPath('data.0.published', 1);
        $this->login('reem@mail.sy', 'Talent#2026');
        $this->getJson('/api/me/talent')->assertOk()->assertJsonPath('data.assessments.0.skill', 'الاستقبال الفندقي');

        // تقرير المنصة المجمّع: مجموعة أصغر من k تُخفى، والتصدير يعمل
        $this->login('platform@atmata.sy');
        $this->getJson('/api/platform/talent/reports?by=governorate')->assertOk()->assertJsonPath('data.k', 10)->assertJsonPath('data.rows.0.suppressed', true)->assertJsonMissingPath('data.rows.0.profiles');
        $this->get('/api/platform/talent/reports?by=major&export=1')->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-11-02 09:00:00', 'Asia/Damascus'));
        $this->assertSame(1, app(Windows::class)->sweep());   // أُغلقت بعد انتهائها
        $this->assertSame(1, TalentVerification::allCompanies()->where('status', 'verified')->count());
    }
}
