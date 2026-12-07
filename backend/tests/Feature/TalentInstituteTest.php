<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\TalentCohortMember;
use App\Models\TalentInstitution;
use App\Models\TalentProfile;
use App\Models\TalentVerification;
use App\Models\User;
use App\Support\Perm;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** UHR TALENT (29c): تسجيل مؤسسة تعليمية، الدفعات واستيراد القوائم ورابط الدعوة، طلب التوثيق والاعتماد المطابق، الأوائل، والشارات */
class TalentInstituteTest extends TestCase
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

    /** مؤسسة معتمدة بحساب مديرها */
    private function institution(string $slug, string $email): Company
    {
        $this->postJson('/api/auth/logout');
        $this->post('/api/public/talent/employers', ['type' => 'institution', 'inst_kind' => 'institute_public', 'name_ar' => 'المعهد التقاني للفندقة '.$slug, 'governorate' => 'DAM',
            'cr_no' => 'MIN-'.$slug, 'contact_name' => 'سامية علي', 'email' => $email, 'phone' => '+963 11 333 4444', 'agree' => true, 'doc' => UploadedFile::fake()->create('lic.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated();
        $this->login('platform@atmata.sy');
        $id = $this->getJson('/api/platform/talent/employers')->assertOk()->json('data.0.id');
        $this->postJson("/api/platform/talent/employers/{$id}/approve", ['slug' => $slug, 'name_en' => 'Hotel Institute '.$slug])->assertOk();
        User::where('email', $email)->firstOrFail()->forceFill(['password' => 'Inst#2026pass', 'activated_at' => now(), 'invite_hash' => null])->save();
        return Company::where('slug', $slug)->firstOrFail();
    }

    private function csv(array $rows): UploadedFile
    {
        $lines = ["student_no,name,major,degree,grad_year,grade,honors"];
        foreach ($rows as $r) $lines[] = implode(',', $r);
        return UploadedFile::fake()->createWithContent('cohort.csv', implode("\n", $lines));
    }

    public function test_institution_cohort_import_verification_honors_and_badges(): void
    {
        $inst = $this->institution('thi', 'registrar@thi.edu.sy');
        $this->assertSame('institute', $inst->plan);
        $this->assertTrue(TalentInstitution::where('company_id', $inst->id)->exists());
        $owner = User::where('email', 'registrar@thi.edu.sy')->first();
        $this->assertArrayHasKey('institute', Perm::for($owner));
        $this->assertArrayNotHasKey('jobs', Perm::for($owner));
        $this->assertArrayNotHasKey('institute', Perm::for(User::where('email', 'hr@uniqueness.sy')->first()));

        // الدفعة والاستيراد (المعاينة ثم الاعتماد، الكل أو لا شيء)
        $this->login('registrar@thi.edu.sy', 'Inst#2026pass');
        $cid = $this->postJson('/api/hr/institute/cohorts', ['name' => 'دفعة 2026 — فندقة', 'program' => 'إدارة فندقية', 'year' => 2026])->assertCreated()->json('data.id');
        $bad = $this->post("/api/hr/institute/cohorts/{$cid}/import", ['file' => $this->csv([['2021-1', 'نور الخطيب', 'إدارة فندقية', 'diploma', '2026', 'جيد جداً', '1'], ['', 'س', '', 'xx', '19', '', '0']]), 'commit' => 1], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.imported', false)->json('data.errors');
        $this->assertCount(1, $bad);
        $this->post("/api/hr/institute/cohorts/{$cid}/import", ['file' => $this->csv([['2021-1', 'نور الخطيب', 'إدارة فندقية', 'diploma', '2026', 'جيد جداً', '1'], ['2021-2', 'رامي حسن', 'إدارة فندقية', 'diploma', '2026', 'جيد', '0']]), 'commit' => 1], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.imported', true)->assertJsonPath('data.new', 2);
        $invite = $this->getJson("/api/hr/institute/cohorts/{$cid}")->assertOk()->assertJsonCount(2, 'data.members')->json('data.invite_url');
        $token = substr($invite, strpos($invite, 'cohort=') + 7);

        // الخريجة عبر رابط الدعوة: تطلب توثيق مؤهلها برقمها الجامعي
        $this->postJson('/api/auth/logout');
        $this->getJson("/api/public/talent/cohort/{$token}")->assertOk()->assertJsonPath('data.institution_id', $inst->id)->assertJsonPath('data.cohort', 'دفعة 2026 — فندقة');
        $this->postJson('/api/public/talent/register', ['name' => 'نور', 'family_name' => 'الخطيب', 'email' => 'nour@mail.sy', 'password' => 'Talent#2026', 'password_confirmation' => 'Talent#2026', 'agree' => true, 'adult' => true])->assertCreated();
        $this->putJson('/api/me/talent', ['section' => 'education', 'data' => ['education' => [['degree' => 'diploma', 'institution' => 'المعهد التقاني للفندقة', 'major' => 'إدارة فندقية', 'year' => 2026]]]])->assertOk();
        $this->getJson('/api/me/talent/institutions')->assertOk()->assertJsonPath('data.0.id', $inst->id);
        $this->postJson('/api/me/talent/verifications', ['institution_id' => $inst->id, 'index' => 3, 'student_no' => '2021-1'])->assertUnprocessable();
        $this->postJson('/api/me/talent/verifications', ['institution_id' => $inst->id, 'index' => 0, 'student_no' => '2021-1', 'cohort' => $token])->assertOk()->assertJsonPath('data.verifications.0.status', 'pending');
        $this->postJson('/api/me/talent/verifications', ['institution_id' => $inst->id, 'index' => 0, 'student_no' => '2021-1'])->assertStatus(409);
        $this->assertNotNull(TalentCohortMember::allCompanies()->where('student_no', '2021-1')->value('talent_profile_id'));

        // مؤسسة أخرى لا ترى الطلب
        $this->institution('other', 'reg@other.edu.sy');
        $this->login('reg@other.edu.sy', 'Inst#2026pass');
        $this->getJson('/api/hr/institute/verifications')->assertOk()->assertJsonCount(0, 'data');

        // المؤسسة: الطلب مطابق للقائمة ← اعتماد جماعي، ثم ترشيح الأوائل موقّعاً
        $this->login('registrar@thi.edu.sy', 'Inst#2026pass');
        $this->getJson('/api/hr/institute/verifications')->assertOk()->assertJsonPath('data.0.member.name_match', true)->assertJsonPath('data.0.name', 'نور الخطيب');
        $this->postJson('/api/hr/institute/verifications/matched')->assertOk()->assertJsonPath('verified', 1);
        $m1 = TalentCohortMember::allCompanies()->where('student_no', '2021-1')->value('id');
        $this->postJson("/api/hr/institute/cohorts/{$cid}/honors", ['member_ids' => [$m1], 'rule' => 'أعلى 10% بالمعدل التراكمي', 'signed_name' => 'سامية علي'])->assertOk()->assertJsonPath('data.honors_signed_name', 'سامية علي');
        $this->assertTrue(TalentVerification::allCompanies()->where('status', 'verified')->firstOrFail()->honors);
        $this->getJson('/api/hr/institute')->assertOk()->assertJsonPath('stats.verified', 1)->assertJsonPath('stats.claimed', 1);

        // الشارة: في الملف وعند الجهة، وتسقط بتعديل المؤهل
        $this->login('nour@mail.sy', 'Talent#2026');
        $this->getJson('/api/me/talent')->assertOk()->assertJsonPath('data.verified.0.level', 'V2')->assertJsonPath('data.verified.0.honors', true);
        $p = TalentProfile::firstOrFail();
        $p->update(['status' => 'published', 'consents' => ['profile' => ['at' => now()->toIso8601String(), 'version' => '1.0'], 'showcase' => ['at' => now()->toIso8601String(), 'version' => '1.0'], 'marketing' => null]]);
        $this->login('hr@uniqueness.sy');
        $this->getJson('/api/hr/talent?verified=1')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.verified.0.honors', true)->assertJsonPath('data.0.education.0.verified', true);
        $this->login('nour@mail.sy', 'Talent#2026');
        $this->putJson('/api/me/talent', ['section' => 'education', 'data' => ['education' => [['degree' => 'diploma', 'institution' => 'المعهد التقاني للفندقة', 'major' => 'سياحة', 'year' => 2026]]]])->assertOk()
            ->assertJsonCount(0, 'data.verified');

        // السحب يحتاج سبباً
        $this->login('registrar@thi.edu.sy', 'Inst#2026pass');
        $vid = TalentVerification::allCompanies()->where('status', 'verified')->value('id');
        $this->postJson("/api/hr/institute/verifications/{$vid}", ['decision' => 'revoked'])->assertUnprocessable();
        $this->postJson("/api/hr/institute/verifications/{$vid}", ['decision' => 'revoked', 'note' => 'ثبت خطأ في رقم الطالب المسجل'])->assertOk()->assertJsonPath('data.status', 'revoked');
    }
}
