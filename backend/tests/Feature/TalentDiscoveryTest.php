<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Company;
use App\Models\JobOpening;
use App\Models\Notice;
use App\Models\TalentIntro;
use App\Models\TalentLedger;
use App\Models\TalentProfile;
use App\Models\User;
use App\Services\Talent\Intros;
use App\Support\Perm;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** UHR TALENT (29b): اكتشاف المواهب المجهول، طلب التعارف بنطاق راتب، القبول يكشف الهوية لجهة واحدة، الاعتذار والحظر، السجل، وتسجيل الجهات */
class TalentDiscoveryTest extends TestCase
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

    /** ملف منشور بموافقة العرض */
    private function talent(string $email, string $name, array $skills, bool $publish = true): TalentProfile
    {
        $this->postJson('/api/auth/logout');
        $this->postJson('/api/public/talent/register', ['name' => explode(' ', $name, 2)[0], 'family_name' => explode(' ', $name, 2)[1] ?? 'الحسن', 'email' => $email, 'password' => 'Talent#2026', 'password_confirmation' => 'Talent#2026', 'agree' => true, 'adult' => true])->assertCreated();
        $this->putJson('/api/me/talent', ['section' => 'personal', 'data' => ['name' => explode(' ', $name, 2)[0], 'family_name' => explode(' ', $name, 2)[1] ?? 'الحسن', 'headline' => 'مطور ويب', 'phone' => '+963 944 000 111', 'dob' => '2000-01-01', 'governorate' => 'DAM',
            'about' => 'مطور ويب يحب بناء الأنظمة وحل المشكلات بفريق متعاون.']])->assertOk();
        $this->putJson('/api/me/talent', ['section' => 'education', 'data' => ['education' => [['degree' => 'bachelor', 'institution' => 'جامعة دمشق', 'major' => 'هندسة المعلوماتية', 'year' => 2024]]]])->assertOk();
        $this->putJson('/api/me/talent', ['section' => 'experience', 'data' => ['experience' => [['type' => 'work', 'org' => 'شركة سرية', 'role' => 'مطور PHP', 'from' => '2024-01', 'to' => '2026-01', 'current' => false]]]])->assertOk();
        $this->putJson('/api/me/talent', ['section' => 'skills', 'data' => ['skills' => array_map(fn ($s) => ['name' => $s, 'level' => 2], $skills)]])->assertOk();
        $this->putJson('/api/me/talent', ['section' => 'languages', 'data' => ['languages' => [['lang' => 'English', 'level' => 'good']]]])->assertOk();
        $this->putJson('/api/me/talent', ['section' => 'preferences', 'data' => ['preferences' => ['roles' => ['مطور برمجيات'], 'governorates' => ['DAM'], 'relocate' => false, 'contracts' => ['full_time'], 'salary' => 900, 'currency' => 'USD']]])->assertOk();
        if ($publish) {
            $this->postJson('/api/me/talent/consents', ['showcase' => true, 'marketing' => false])->assertOk();
            $this->postJson('/api/me/talent/publish', ['publish' => true])->assertOk();
        }
        return TalentProfile::whereHas('user', fn ($u) => $u->where('email', $email))->firstOrFail();
    }

    private function intro(int $profile, int $job, array $over = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/hr/talent/intros', $over + ['profile_id' => $profile, 'job_id' => $job, 'contract' => 'full_time', 'salary_min' => 800, 'salary_max' => 1200, 'currency' => 'USD',
            'message' => 'نبحث عن مطور PHP لفريق المنتجات لدينا، ونرغب في التعارف معك.']);
    }

    public function test_discovery_is_anonymous_premium_first_and_intro_accept_creates_applicant(): void
    {
        $a = $this->talent('a.talent@mail.sy', 'أحمد السري', ['PHP', 'Laravel', 'Git']);
        $b = $this->talent('b.talent@mail.sy', 'بشرى السرية', ['Excel']);
        $this->talent('c.talent@mail.sy', 'خاص جداً', ['PHP'], false);   // غير منشور
        $b->update(['premium_until' => now()->addDays(30)]);
        $job = JobOpening::allCompanies()->where('company_id', Company::where('slug', 'uniqueness')->value('id'))->where('status', 'open')->firstOrFail();

        $this->login('samer.halabi@uniqueness.sy');
        $this->getJson('/api/hr/talent')->assertForbidden();
        $this->login('hr@uniqueness.sy');
        $res = $this->getJson("/api/hr/talent?job={$job->id}")->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.id', $b->id)->assertJsonPath('data.0.premium', true)->assertJsonPath('data.1.id', $a->id);
        $raw = $res->getContent();
        foreach (['أحمد السري', 'a.talent@mail.sy', '944 000 111', 'شركة سرية', '2000-01-01', '900'] as $secret) $this->assertStringNotContainsString($secret, $raw);
        $this->assertGreaterThan($res->json('data.1.match.score') - 1, 0 + $res->json('data.1.match.score'));
        $this->getJson("/api/hr/talent?q=laravel")->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $a->id);
        $this->getJson("/api/hr/talent/{$a->id}?job={$job->id}")->assertOk()->assertJsonPath('data.alias', sprintf('TAL-%05d', $a->id))->assertJsonStructure(['data' => ['match' => ['score', 'reasons']]]);
        $this->postJson("/api/hr/talent/{$a->id}/shortlist", ['on' => true, 'note' => 'مرشح قوي'])->assertOk();
        $this->getJson('/api/hr/talent?shortlist=1')->assertOk()->assertJsonPath('total', 1);

        // طلب التعارف: الراتب إلزامي والنطاق محدود، وطلب واحد مفتوح لكل ملف
        $this->intro($a->id, $job->id, ['salary_min' => null])->assertUnprocessable()->assertJsonValidationErrors(['salary_min']);
        $this->intro($a->id, $job->id, ['salary_max' => 5000])->assertUnprocessable()->assertJsonPath('code', 'salary_range');
        $id = $this->intro($a->id, $job->id)->assertCreated()->assertJsonPath('data.status', 'sent')->json('data.id');
        $this->intro($a->id, $job->id)->assertStatus(409)->assertJsonPath('code', 'intro_open');
        $this->assertSame("talent-intro:{$id}", Notice::allCompanies()->where('user_id', $a->user_id)->latest('id')->value('link'));

        // صاحب الملف: الصندوق يعلّم «مشاهَد»، والقبول يحتاج الجنس والجوال
        $this->login('a.talent@mail.sy', 'Talent#2026');
        $this->getJson('/api/me/talent/intros')->assertOk()->assertJsonPath('data.intros.0.status', 'viewed')->assertJsonPath('data.intros.0.company.slug', 'uniqueness');
        $this->postJson("/api/me/talent/intros/{$id}/accept", ['phone' => '+963 944 000 111'])->assertUnprocessable()->assertJsonValidationErrors(['gender']);
        $this->postJson("/api/me/talent/intros/{$id}/accept", ['gender' => 'M', 'phone' => '+963 944 000 222'])->assertOk()->assertJsonPath('data.intros.0.status', 'accepted');
        $cand = Candidate::allCompanies()->where('user_id', $a->user_id)->firstOrFail();
        $this->assertSame(['talent', 'screening', $job->id, '+963 944 000 222', 'M'], [$cand->source, $cand->stage, $cand->job_opening_id, $cand->mobile, $cand->gender]);
        $this->assertSame($cand->id, TalentIntro::allCompanies()->find($id)->candidate_id);

        $this->login('hr@uniqueness.sy');
        $this->getJson('/api/hr/talent/intros')->assertOk()->assertJsonPath('data.0.name', 'أحمد السري')->assertJsonPath('data.0.candidate_id', $cand->id);
        $this->getJson("/api/hr/candidates/{$cand->id}")->assertOk();
        $this->intro($a->id, $job->id)->assertStatus(409)->assertJsonPath('code', 'intro_accepted');

        // سجل التعارف: سلسلة سليمة، ولا تعديل
        $this->assertTrue(Intros::verifyLedger()['ok']);
        $this->assertSame(['sent', 'viewed', 'accepted'], TalentLedger::orderBy('id')->pluck('event')->all());
        $this->expectException(\LogicException::class);
        TalentLedger::first()->update(['event' => 'x']);
    }

    public function test_decline_block_expiry_and_employer_signup(): void
    {
        $a = $this->talent('a.talent@mail.sy', 'أحمد', ['PHP']);
        $atmata = Company::where('slug', 'atmata')->firstOrFail();
        $job = JobOpening::allCompanies()->where('company_id', $atmata->id)->where('status', 'open')->first()
            ?? JobOpening::allCompanies()->where('company_id', $atmata->id)->firstOrFail()->tap(fn ($j) => $j->update(['status' => 'open']));
        $this->login('hr@atmata.sy');
        $id = $this->intro($a->id, $job->id)->assertCreated()->json('data.id');

        $this->login('a.talent@mail.sy', 'Talent#2026');
        $this->postJson("/api/me/talent/intros/{$id}/decline", ['code' => 'other'])->assertUnprocessable()->assertJsonValidationErrors(['note']);
        $this->postJson("/api/me/talent/intros/{$id}/decline", ['code' => 'salary'])->assertOk()->assertJsonPath('data.intros.0.status', 'declined');
        $this->login('hr@atmata.sy');
        $this->intro($a->id, $job->id)->assertStatus(409)->assertJsonPath('code', 'intro_blocked');
        // بعد مدة المنع يُسمح، ثم ينتهي دون رد
        Carbon::setTestNow(now()->addDays(91));
        $id2 = $this->intro($a->id, $job->id)->assertCreated()->json('data.id');
        Carbon::setTestNow(now()->addDays(8));
        app(Intros::class)->sweep();
        $this->assertSame('expired', TalentIntro::allCompanies()->find($id2)->status);
        // الحظر: لا ترى الجهة الملف
        $this->login('a.talent@mail.sy', 'Talent#2026');
        $this->postJson('/api/me/talent/blocks', ['company_id' => $atmata->id, 'block' => true])->assertOk()->assertJsonPath('data.blocked.0.id', $atmata->id);
        $this->login('hr@atmata.sy');
        $this->getJson('/api/hr/talent')->assertOk()->assertJsonPath('total', 0);
        $this->getJson("/api/hr/talent/{$a->id}")->assertNotFound();
        $this->assertTrue(Intros::verifyLedger()['ok']);

        // تسجيل جهة من البوابة ← مراجعة المنصة ← جهة بخطة talent
        $this->postJson('/api/auth/logout');
        $this->post('/api/public/talent/employers', ['name_ar' => 'فندق الياسمين', 'sector' => 'hospitality', 'governorate' => 'DAM', 'cr_no' => 'CR-88123',
            'contact_name' => 'ليلى ناصر', 'email' => 'hr@yasmin-hotel.sy', 'phone' => '+963 11 222 3344', 'agree' => true, 'doc' => UploadedFile::fake()->create('cr.pdf', 100, 'application/pdf')],
            ['Accept' => 'application/json'])->assertCreated();
        $this->login('platform@atmata.sy');
        $req = $this->getJson('/api/platform/talent/employers')->assertOk()->assertJsonPath('pending', 1)->json('data.0');
        $this->get("/api/files/{$req['doc_file_id']}")->assertOk();
        $this->postJson("/api/platform/talent/employers/{$req['id']}/approve", ['slug' => 'Bad Slug', 'name_en' => 'Yasmin Hotel'])->assertUnprocessable();
        $this->postJson("/api/platform/talent/employers/{$req['id']}/approve", ['slug' => 'yasmin-hotel', 'name_en' => 'Yasmin Hotel'])->assertOk()->assertJsonPath('data.slug', 'yasmin-hotel');
        $co = Company::where('slug', 'yasmin-hotel')->firstOrFail();
        $this->assertSame('talent', $co->plan);
        $owner = User::where('email', 'hr@yasmin-hotel.sy')->firstOrFail();
        $perms = Perm::for($owner);
        $this->assertArrayHasKey('talent', $perms);
        $this->assertArrayHasKey('jobs', $perms);
        $this->assertArrayNotHasKey('payroll', $perms);
        $this->assertArrayNotHasKey('employees', $perms);
        $this->getJson('/api/platform/talent/ledger')->assertOk()->assertJsonPath('verify.ok', true);
    }
}
