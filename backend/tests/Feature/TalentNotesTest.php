<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\JobOpening;
use App\Models\TalentEmployerRequest;
use App\Models\TalentProfile;
use App\Models\User;
use App\Notifications\TalentMail;
use App\Notifications\TalentVerifyEmail;
use App\Services\Talent\Passport;
use App\Support\ContactGuard;
use App\Support\Settings;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ملاحظات العميل على UHR TALENT (6 كانون الأول): منع وسائل التواصل في نصوص التعارف، تأكيد بريد حساب الخريج،
 * السيرة الإنكليزية بالكامل، مستند الترخيص إلزامي، والرقم المرجعي لمتابعة طلب تسجيل الجهة.
 */
class TalentNotesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-12 10:30:00', 'Asia/Damascus'));
        $this->seed(TestDataSeeder::class);
        Storage::fake('local');
        Notification::fake();
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

    private function login(string $email, string $pw = '123456'): void
    {
        $this->postJson('/api/auth/logout');
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => $pw])->assertOk();
    }

    private function reg(string $email, array $over = []): \Illuminate\Testing\TestResponse
    {
        $this->postJson('/api/auth/logout');
        return $this->postJson('/api/public/talent/register', $over + ['name' => 'نور', 'family_name' => 'الخطيب', 'email' => $email, 'password' => 'Talent#2026', 'password_confirmation' => 'Talent#2026', 'agree' => true, 'adult' => true]);
    }

    /** المسار المرسل في رسالة التأكيد الأخيرة لهذا الحساب */
    private function verifyPath(User $u): string
    {
        $path = null;
        Notification::assertSentTo($u, TalentVerifyEmail::class, function (TalentVerifyEmail $n) use (&$path) { $path = $n->path; return true; });
        return $path;
    }

    public function test_contact_guard_catches_contacts_and_ignores_normal_text(): void
    {
        $blocked = [
            'تواصل معي على 0933123456', 'رقمي ٠٩٣٣١٢٣٤٥٦', '+963 944 000 111', '0933-123-456', '09 33 12 34 56', 'اتصل 011 2223344',
            'ahmad@gmail.com', 'ahmad at gmail dot com', 'ahmad (at) hotmail (dot) com', 'ابعث على الجيميل تبعك',
            'www.company.sy', 'https://example.com/jobs', 'wa.me/963933123456', 't.me/hr_team', 'company.com',
            'كلمنا عالواتس', 'ابعتلي عالتلغرام', 'راسلنا على تلغرام', 'WhatsApp please', 'تابعنا على انستغرام', '@hr.team.sy',
            'ابعتلي رقمك لنحكي', 'what is your number', 'call me tomorrow',
            'صفر تسعة ثلاثة ثلاثة واحد اثنين ثلاثة', 'صفر تسعة وثلاثة وثلاثة واحد اثنين وستة', 'zero nine three three one two three four',
        ];
        foreach ($blocked as $t) $this->assertNotEmpty(ContactGuard::find($t), "should block: {$t}");
        $allowed = [
            'نبحث عن مطور PHP لفريق المنتجات لدينا، ونرغب في التعارف معك.', 'الراتب بين 1,500,000 و 2,000,000 ليرة شهرياً', 'خبرة 5 سنوات في ASP.NET و VB.NET',
            'المباشرة بتاريخ 15/01/2027 في دمشق', 'تخرجت عام 2024 بمعدل 85%', 'دوام من 9 إلى 5، ستة أيام', 'Senior developer, 3 years with Laravel 11 and Vue 3',
            'لدينا 120 موظفاً في 4 فروع', 'رمز الوظيفة REQ-2026-0012', 'خبرة في التسويق الرقمي والتحول الرقمي', 'فريق عمل متعاون في بيئة احترافية',
        ];
        foreach ($allowed as $t) $this->assertSame([], ContactGuard::find($t), "should allow: {$t}");
    }

    public function test_intro_message_decline_note_and_profile_texts_refuse_contacts(): void
    {
        Settings::putPlatform('talent', ['verify' => ['required' => false]]);
        $this->reg('a.talent@mail.sy')->assertCreated();
        // نصوص البطاقة المجهولة: لا رقم ولا بريد في النبذة والمسمى والمهارات
        $this->putJson('/api/me/talent', ['section' => 'personal', 'data' => ['name' => 'أحمد', 'family_name' => 'العلي', 'headline' => 'مطور ويب واتساب 0933123456', 'dob' => '2000-01-01', 'governorate' => 'DAM']])
            ->assertUnprocessable()->assertJsonValidationErrors(['headline'])->assertJsonPath('code', 'contact_in_text');
        $this->putJson('/api/me/talent', ['section' => 'skills', 'data' => ['skills' => [['name' => 'ahmad@mail.sy', 'level' => 2]]]])->assertUnprocessable()->assertJsonValidationErrors(['skills.0.name']);
        $this->putJson('/api/me/talent', ['section' => 'personal', 'data' => ['name' => 'أحمد', 'family_name' => 'العلي', 'headline' => 'مطور ويب', 'phone' => '+963 944 000 111', 'dob' => '2000-01-01', 'governorate' => 'DAM',
            'about' => 'مطور ويب يحب بناء الأنظمة وحل المشكلات بفريق متعاون.']])->assertOk();
        $this->putJson('/api/me/talent', ['section' => 'education', 'data' => ['education' => [['degree' => 'bachelor', 'institution' => 'جامعة دمشق', 'major' => 'هندسة المعلوماتية', 'year' => 2024]]]])->assertOk();
        $this->putJson('/api/me/talent', ['section' => 'experience', 'data' => ['experience' => [['type' => 'work', 'org' => 'شركة برمجيات', 'role' => 'مطور PHP', 'from' => '2024-01', 'to' => '2026-01', 'current' => false]]]])->assertOk();
        $this->putJson('/api/me/talent', ['section' => 'skills', 'data' => ['skills' => [['name' => 'PHP', 'level' => 3]]]])->assertOk();
        $this->putJson('/api/me/talent', ['section' => 'languages', 'data' => ['languages' => [['code' => 'en', 'level' => 'good']]]])->assertOk();
        $this->putJson('/api/me/talent', ['section' => 'preferences', 'data' => ['preferences' => ['roles' => ['مطور برمجيات'], 'governorates' => ['DAM'], 'relocate' => false, 'contracts' => ['full_time'], 'salary' => 900, 'currency' => 'USD']]])->assertOk();
        $this->postJson('/api/me/talent/consents', ['showcase' => true, 'marketing' => false])->assertOk();
        $this->postJson('/api/me/talent/publish', ['publish' => true])->assertOk();
        $p = TalentProfile::whereHas('user', fn ($u) => $u->where('email', 'a.talent@mail.sy'))->firstOrFail();
        $job = JobOpening::allCompanies()->where('company_id', Company::where('slug', 'uniqueness')->value('id'))->where('status', 'open')->firstOrFail();

        $this->login('hr@uniqueness.sy');
        $body = ['profile_id' => $p->id, 'job_id' => $job->id, 'contract' => 'full_time', 'salary_min' => 800, 'salary_max' => 1200, 'currency' => 'USD'];
        foreach (['يرجى التواصل على 0944123456 لترتيب مقابلة.', 'راسلنا على hr@uniqueness.sy', 'ابعتلنا رقمك عالواتس', 'تواصل معنا على تلغرام'] as $msg) {
            $this->postJson('/api/hr/talent/intros', $body + ['message' => $msg])->assertUnprocessable()->assertJsonValidationErrors(['message'])->assertJsonPath('code', 'contact_in_text');
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'talent.contact_blocked']);
        $id = $this->postJson('/api/hr/talent/intros', $body + ['message' => 'نبحث عن مطور PHP براتب بين 800 و1,200 دولار، والمباشرة في 01/02/2027.'])->assertCreated()->json('data.id');

        // ملاحظة الاعتذار من صاحب الملف أيضاً
        $this->login('a.talent@mail.sy', 'Talent#2026');
        $this->postJson("/api/me/talent/intros/{$id}/decline", ['code' => 'other', 'note' => 'كلمني على 0933111222 أحسن'])->assertUnprocessable()->assertJsonValidationErrors(['note']);
        $this->postJson("/api/me/talent/intros/{$id}/decline", ['code' => 'other', 'note' => 'لست متاحاً حالياً للعمل بدوام كامل.'])->assertOk();

        // المفتاح من إعدادات المنصة
        Settings::putPlatform('talent', ['verify' => ['required' => false], 'intro' => ['block_contacts' => false]]);
        $this->assertFalse(Passport::cfg()['intro']['block_contacts']);
    }

    public function test_talent_account_needs_email_confirmation(): void
    {
        $this->reg('nour@mail.sy', ['after' => '/my/passport?cohort=ABC'])->assertCreated()->assertJsonPath('verify', true)->assertJsonPath('email', 'nour@mail.sy')->assertJsonMissingPath('user');
        $u = User::where('email', 'nour@mail.sy')->firstOrFail();
        $this->assertNull($u->email_verified_at);
        $this->getJson('/api/auth/me')->assertJsonPath('user', null);
        $path = $this->verifyPath($u);
        $this->assertStringStartsWith('/talent/verify/', $path);
        $this->assertStringNotContainsString(substr($path, 15), json_encode(\App\Models\AuditLog::all()->toArray()));   // الرمز لا يُسجَّل

        // لا دخول قبل التأكيد — رسالة واضحة + إمكانية طلب رابط جديد
        $this->postJson('/api/auth/login', ['email' => 'nour@mail.sy', 'password' => 'Talent#2026'])->assertUnprocessable()->assertJsonPath('code', 'email_unverified');
        $this->postJson('/api/auth/login', ['email' => 'nour@mail.sy', 'password' => 'wrong-pass'])->assertUnprocessable()->assertJsonPath('code', 'invalid');   // لا يكشف الحالة دون كلمة المرور
        $this->postJson('/api/public/talent/verify/resend', ['email' => 'ghost@mail.sy'])->assertOk();   // رد عام
        $this->postJson('/api/public/talent/verify/resend', ['email' => 'NOUR@mail.sy'])->assertOk();
        Notification::assertSentToTimes($u, TalentVerifyEmail::class, 2);
        $this->postJson('/api/public/talent/verify', ['token' => substr($path, 15)])->assertStatus(410)->assertJsonPath('code', 'verify_invalid');   // الرابط الأول أُلغي
        $token = substr($this->verifyPath($u), 15);

        // رابط منتهي
        Carbon::setTestNow(now()->addHours(49));
        $this->postJson('/api/public/talent/verify', ['token' => $token])->assertStatus(410)->assertJsonPath('code', 'verify_expired')->assertJsonPath('email', 'nour@mail.sy');
        $this->postJson('/api/public/talent/verify/resend', ['email' => 'nour@mail.sy'])->assertOk();
        $token = substr($this->verifyPath($u), 15);
        $this->postJson('/api/public/talent/verify', ['token' => $token])->assertOk()->assertJsonPath('user.email', 'nour@mail.sy')->assertJsonPath('after', '/my/passport?cohort=ABC');
        $this->getJson('/api/me/talent')->assertOk();
        $this->assertNotNull($u->refresh()->email_verified_at);
        $this->postJson('/api/public/talent/verify', ['token' => $token])->assertStatus(410);   // لمرة واحدة
        $this->login('nour@mail.sy', 'Talent#2026');

        // مسار عودة خارجي يُتجاهل، والحسابات غير المؤكدة تُحذف بعد المدة
        $this->reg('fake1@mail.sy', ['after' => '//evil.example/x'])->assertCreated();
        $this->reg('fake2@mail.sy')->assertCreated();
        $this->assertNull(User::where('email', 'fake1@mail.sy')->value('email_verify_after'));
        Carbon::setTestNow(now()->addDays(3));
        $this->assertSame(0, app(Passport::class)->purgeUnverified());
        Carbon::setTestNow(now()->addDays(5));
        $this->assertSame(2, app(Passport::class)->purgeUnverified());
        $this->assertFalse(User::whereIn('email', ['fake1@mail.sy', 'fake2@mail.sy'])->exists());
        $this->assertTrue(User::where('email', 'nour@mail.sy')->exists());
        $this->assertDatabaseHas('audit_logs', ['action' => 'talent.unverified_purged']);

    }

    public function test_english_cv_fields_are_bilingual(): void
    {
        Settings::putPlatform('talent', ['verify' => ['required' => false]]);
        $this->reg('sara@mail.sy')->assertCreated();
        // الكنية حقل مستقل إلزامي، والاسم الكامل = الاسم + الكنية (يظهر في السيرة)
        $this->putJson('/api/me/talent', ['section' => 'personal', 'data' => ['name' => 'سارة']])->assertStatus(422)->assertJsonValidationErrors('family_name');
        $this->putJson('/api/me/talent', ['section' => 'personal', 'data' => ['name' => ' سارة ', 'family_name' => 'آل  عمر']])->assertOk()
            ->assertJsonPath('data.name', 'سارة آل عمر')->assertJsonPath('data.first_name', 'سارة')->assertJsonPath('data.family_name', 'آل عمر');
        // تفصيل نسبة الاكتمال: البنود مجموع حدودها 100 ومجموع نقاطها = النسبة، والناقص من البيانات الشخصية بالاسم
        $d = $this->getJson('/api/me/talent')->json('data');
        $this->assertSame(100, array_sum(array_column($d['completeness_parts'], 'max')));
        $this->assertSame($d['completeness'], array_sum(array_column($d['completeness_parts'], 'points')));
        $personal = collect($d['completeness_parts'])->firstWhere('key', 'personal');
        $this->assertSame([4, false, 1], [$personal['points'], $personal['done'], $personal['step']]);
        $this->assertContains('الجوال', array_column($personal['missing'], 'ar'));
        // الحقول الإنكليزية لا تقبل حروفاً عربية (كان الإكمال التلقائي يضع الكنية فيها)
        foreach (['name_en' => 'محمد', 'headline_en' => 'محاسبة', 'about_en' => 'Accountant محاسبة'] as $k => $v) {
            $this->putJson('/api/me/talent', ['section' => 'personal', 'data' => ['name' => 'سارة', 'family_name' => 'العلي', $k => $v]])->assertStatus(422)->assertJsonValidationErrors($k)->assertJsonPath('code', 'english_only');
        }
        $this->putJson('/api/me/talent', ['section' => 'personal', 'data' => ['name' => 'سارة', 'family_name' => 'العلي', 'headline' => 'محاسبة', 'headline_en' => 'Accountant', 'dob' => '2001-01-01', 'governorate' => 'DAM',
            'about' => 'محاسبة متخرجة حديثاً.', 'about_en' => 'A recently graduated accountant.']])->assertOk()->assertJsonPath('data.about_en', 'A recently graduated accountant.');
        // المعدل نسبة مئوية 0–100، وسنة التخرج تلغي «ما زلت أدرس»
        $edu = fn (array $x) => ['section' => 'education', 'data' => ['education' => [['degree' => 'bachelor', 'institution' => 'جامعة دمشق', 'major' => 'المحاسبة'] + $x]]];
        $this->putJson('/api/me/talent', $edu(['grade' => 101]))->assertStatus(422)->assertJsonValidationErrors('education.0.grade');
        $this->putJson('/api/me/talent', $edu(['grade' => 'جيد جداً']))->assertStatus(422)->assertJsonValidationErrors('education.0.grade');
        $this->putJson('/api/me/talent', $edu(['year' => now()->year + 1]))->assertStatus(422)->assertJsonValidationErrors('education.0.year');
        $this->putJson('/api/me/talent', $edu(['year' => 2024, 'ongoing' => true, 'grade' => '85.50']))->assertOk()
            ->assertJsonPath('data.education.0.ongoing', false)->assertJsonPath('data.education.0.grade', '85.5');
        $this->putJson('/api/me/talent', $edu(['ongoing' => true]))->assertOk()->assertJsonPath('data.education.0.ongoing', true);
        $this->putJson('/api/me/talent', ['section' => 'education', 'data' => ['education' => [
            ['degree' => 'bachelor', 'institution' => 'جامعة دمشق', 'institution_en' => 'Damascus University', 'major' => 'المحاسبة', 'year' => 2024],
            ['degree' => 'diploma', 'institution' => 'Some Institute', 'major' => 'Data analysis', 'year' => 2025],
        ]]])->assertOk()
            ->assertJsonPath('data.education.0.major_en', 'Accounting')->assertJsonPath('data.education.0.institution_en', 'Damascus University')
            ->assertJsonPath('data.education.1.major_en', 'Data analysis')->assertJsonPath('data.education.1.institution_en', 'Some Institute');
        $this->putJson('/api/me/talent', ['section' => 'skills', 'data' => ['skills' => [
            ['name' => 'خدمة العملاء', 'level' => 3], ['name' => 'Customer service', 'level' => 1], ['name' => 'Excel', 'level' => 2], ['name' => 'المحاسبة الضريبية', 'name_en' => 'Tax accounting', 'level' => 2],
        ]]])->assertOk()->assertJsonCount(3, 'data.skills')
            ->assertJsonPath('data.skills.0.name', 'خدمة العملاء')->assertJsonPath('data.skills.0.name_en', 'Customer service')
            ->assertJsonPath('data.skills.1.name_en', 'Excel')->assertJsonPath('data.skills.2.name_en', 'Tax accounting');
        $this->putJson('/api/me/talent', ['section' => 'languages', 'data' => ['languages' => [
            ['code' => 'ar', 'level' => 'native'], ['lang' => 'انكليزي', 'level' => 'good'], ['lang' => 'English', 'level' => 'fluent'], ['lang' => 'الآرامية', 'level' => 'basic'],
        ]]])->assertOk()->assertJsonCount(3, 'data.languages')
            ->assertJsonPath('data.languages.1.code', 'en')->assertJsonPath('data.languages.1.lang', 'الإنكليزية')->assertJsonPath('data.languages.2.code', null);
        $this->putJson('/api/me/talent', ['section' => 'languages', 'data' => ['languages' => [['code' => 'xx', 'level' => 'good']]]])->assertUnprocessable();

        $opts = $this->getJson('/api/me/talent')->assertOk()->json('options');
        $this->assertSame('English', collect($opts['languages'])->firstWhere('code', 'en')['en']);
        $this->assertSame('Accounting', collect($opts['majors'])->firstWhere('ar', 'المحاسبة')['en']);
        $this->assertSame('Customer service', collect($opts['skills'])->firstWhere('ar', 'خدمة العملاء')['en']);

        // البطاقة المجهولة تحمل الحقول الإنكليزية لجهة التوظيف
        $this->putJson('/api/me/talent', ['section' => 'experience', 'data' => ['experience' => [['type' => 'work', 'org' => 'مكتب تدقيق', 'role' => 'محاسبة', 'role_en' => 'Accountant', 'from' => '2024-01', 'current' => true]]]])->assertOk()
            ->assertJsonPath('data.experience.0.role_en', 'Accountant');
        $this->putJson('/api/me/talent', ['section' => 'preferences', 'data' => ['preferences' => ['roles' => ['محاسب'], 'governorates' => ['DAM'], 'relocate' => false, 'contracts' => ['full_time'], 'salary' => 500, 'currency' => 'USD']]])->assertOk();
        $this->postJson('/api/me/talent/consents', ['showcase' => true, 'marketing' => false])->assertOk();
        $this->postJson('/api/me/talent/publish', ['publish' => true])->assertOk();
        $this->login('hr@uniqueness.sy');
        $card = $this->getJson('/api/hr/talent?q=accounting')->assertOk()->assertJsonPath('total', 1)->json('data.0');
        $this->assertSame('Accounting', $card['education'][0]['major_en']);
        $this->assertSame('English', collect($card['languages'])->firstWhere('code', 'en')['lang_en']);
    }

    public function test_experience_certificate_upload_link_and_access(): void
    {
        Settings::putPlatform('talent', ['verify' => ['required' => false]]);
        $exp = fn (?int $cert) => ['section' => 'experience', 'data' => ['experience' => [['type' => 'intern', 'org' => 'شيراتون دمشق', 'role' => 'مساعد شيف', 'from' => '2022-06', 'to' => '2022-08', 'cert_file_id' => $cert]]]];
        $this->reg('nour@mail.sy')->assertCreated();
        $this->postJson('/api/me/talent/certificates', ['file' => UploadedFile::fake()->create('virus.exe', 10)])->assertStatus(422);
        $cert = $this->post('/api/me/talent/certificates', ['file' => UploadedFile::fake()->create('شهادة خبرة.pdf', 200, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->putJson('/api/me/talent', $exp($cert['id']))->assertOk()
            ->assertJsonPath('data.experience.0.cert_file_id', $cert['id'])->assertJsonPath('data.experience.0.cert_name', 'شهادة خبرة.pdf');
        $this->get("/api/files/{$cert['id']}")->assertOk();
        // شهادة الدورة بالطريقة نفسها
        $c2 = $this->post('/api/me/talent/certificates', ['file' => UploadedFile::fake()->image('course.png')], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $this->putJson('/api/me/talent', ['section' => 'courses', 'data' => ['courses' => [['title' => 'إعداد طاهي', 'org' => 'مركز دمر', 'year' => 2025, 'cert_file_id' => $c2]]]])->assertOk()
            ->assertJsonPath('data.courses.0.cert_name', 'course.png');

        // حساب آخر لا يربط ملف غيره ولا يفتحه
        $this->reg('sami@mail.sy')->assertCreated();
        $this->putJson('/api/me/talent', $exp($cert['id']))->assertStatus(422)->assertJsonValidationErrors('experience.0.cert_file_id');
        $this->get("/api/files/{$cert['id']}")->assertForbidden();
        $this->get("/api/files/{$c2}")->assertForbidden();
        $this->putJson('/api/me/talent', ['section' => 'courses', 'data' => ['courses' => [['title' => 'دورة', 'cert_file_id' => $c2]]]])->assertStatus(422)->assertJsonValidationErrors('courses.0.cert_file_id');
        // إدارة المنصة تراه
        $this->login('platform@atmata.sy');
        $this->get("/api/files/{$cert['id']}")->assertOk();
    }

    public function test_auto_translation_fills_only_empty_english_fields(): void
    {
        Settings::putPlatform('talent', ['verify' => ['required' => false]]);
        $up = true;
        // نموذج تجريبي: يترجم كل بند إلى «EN:{نوعه}» ليظهر أن كل حقل وصل بنوعه الصحيح
        $this->app->instance(\App\Services\Ai\AiClient::class, new class($up) implements \App\Services\Ai\AiClient {
            public function __construct(public bool &$up) {}
            public function available(): bool { return $this->up; }
            public function model(): string { return 'local-test'; }
            public function json(string $system, string $prompt, array $schema): array
            {
                $items = json_decode(substr($prompt, strrpos($prompt, "\n") + 1), true);
                return ['items' => array_map(fn ($i) => ['id' => $i['id'], 'en' => $i['kind'] === 'skill' ? 'محاسبة' : 'EN '.$i['kind']], $items)];
            }
        });
        \Illuminate\Support\Facades\Queue::fake();
        $this->reg('rami@mail.sy')->assertCreated();
        $this->putJson('/api/me/talent', ['section' => 'personal', 'data' => ['name' => 'رامي', 'family_name' => 'الحسن', 'headline' => 'طاهٍ', 'headline_en' => 'Chef (mine)', 'about' => 'خبرة في المطبخ الغربي.']])->assertOk();
        $this->putJson('/api/me/talent', ['section' => 'skills', 'data' => ['skills' => [['name' => 'تزيين الكيك', 'level' => 2], ['name' => 'التواصل', 'level' => 3]]]])->assertOk()
            ->assertJsonPath('data.skills.1.name_en', 'Communication');   // المهارة المقترحة لها اسم إنكليزي جاهز
        $this->putJson('/api/me/talent', ['section' => 'experience', 'data' => ['experience' => [['type' => 'intern', 'org' => 'شيراتون دمشق', 'role' => 'مساعد شيف']]]])->assertOk()
            ->assertJsonPath('data.en.missing', 5);   // الاسم، النبذة، المهارة غير المقترحة، الجهة، الدور — والعنوان المهني له نص إنكليزي مسبقاً

        $up = false;
        $this->postJson('/api/me/talent/translate')->assertStatus(409)->assertJsonPath('code', 'translate_unavailable');
        $up = true;
        $this->postJson('/api/me/talent/translate')->assertOk()->assertJsonPath('data.en.status', 'pending');
        \Illuminate\Support\Facades\Queue::assertPushedOn('ai', \App\Jobs\TranslateTalentCv::class);

        $p = TalentProfile::where('name', 'رامي الحسن')->firstOrFail();
        (new \App\Jobs\TranslateTalentCv($p->id))->handle(app(\App\Services\Talent\CvTranslate::class));
        $d = $this->getJson('/api/me/talent')->assertOk()->json('data');
        $this->assertSame('EN person name', $d['name_en']);
        $this->assertSame('Chef (mine)', $d['headline_en']);   // ما كتبه صاحب الملف لا يُمس
        $this->assertSame('EN text', $d['about_en']);
        $this->assertSame(['EN organisation name', 'EN job title'], [$d['experience'][0]['org_en'], $d['experience'][0]['role_en']]);
        $this->assertNull($d['skills'][0]['name_en']);        // ترجمة فيها عربي تُرفض
        $this->assertSame('done', $d['en']['status']);
        $this->assertContains('experience.0.role_en', $d['en']['auto']);
        // حفظ القسم = مراجعته: تسقط علامة «مترجم تلقائياً» عن حقوله فقط
        $this->putJson('/api/me/talent', ['section' => 'experience', 'data' => ['experience' => $d['experience']]])->assertOk()
            ->assertJsonMissingPath('data.en.auto.2');
        $auto = $this->getJson('/api/me/talent')->json('data.en.auto');
        $this->assertSame(['name_en', 'about_en'], $auto);
    }

    public function test_employer_signup_needs_document_and_is_tracked_by_reference(): void
    {
        $form = ['name_ar' => 'فندق الياسمين', 'sector' => 'hospitality', 'governorate' => 'DAM', 'cr_no' => 'CR-88123', 'contact_name' => 'ليلى ناصر', 'email' => 'hr@yasmin-hotel.sy', 'phone' => '+963 11 222 3344', 'agree' => true];
        $this->post('/api/public/talent/employers', $form, ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['doc']);
        $this->post('/api/public/talent/employers', ['type' => 'institution', 'inst_kind' => 'institute_public'] + $form, ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['doc']);
        $ref = $this->post('/api/public/talent/employers', $form + ['doc' => UploadedFile::fake()->create('cr.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated()->json('ref');
        $this->assertMatchesRegularExpression('/^REG-2026-\d{5}$/', $ref);
        Notification::assertSentOnDemand(TalentMail::class);
        $this->post('/api/public/talent/employers', $form + ['doc' => UploadedFile::fake()->create('cr.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(409)->assertJsonPath('ref', $ref);

        // المتابعة تحتاج الرقم والبريد معاً
        $this->postJson('/api/public/talent/employers/track', ['ref' => $ref, 'email' => 'other@mail.sy'])->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->postJson('/api/public/talent/employers/track', ['ref' => strtolower($ref), 'email' => 'HR@yasmin-hotel.sy'])->assertOk()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.steps.0.state', 'done')->assertJsonPath('data.steps.1.state', 'next')
            ->assertJsonMissingPath('data.cr_no')->assertJsonMissingPath('data.phone');

        // المنصة: بدء المراجعة ← طلب معلومات ← رد الجهة بمرفق ← اعتماد
        $this->login('platform@atmata.sy');
        $row = $this->getJson('/api/platform/talent/employers?q='.$ref)->assertOk()->assertJsonPath('data.0.ref', $ref)->json('data.0');
        $this->postJson("/api/platform/talent/employers/{$row['id']}/review")->assertOk();
        $this->postJson("/api/platform/talent/employers/{$row['id']}/info", ['note' => 'قصير'])->assertUnprocessable();
        $this->postJson("/api/platform/talent/employers/{$row['id']}/info", ['note' => 'يرجى إرفاق صورة سارية للسجل التجاري لعام 2026.'])->assertOk();
        $this->postJson("/api/platform/talent/employers/{$row['id']}/approve", ['slug' => 'yasmin-hotel', 'name_en' => 'Yasmin Hotel'])->assertStatus(409);   // بانتظار رد الجهة
        $this->getJson('/api/platform/talent/employers?status=info')->assertOk()->assertJsonPath('data.0.id', $row['id']);

        $this->postJson('/api/auth/logout');
        $this->postJson('/api/public/talent/employers/track', ['ref' => $ref, 'email' => 'hr@yasmin-hotel.sy'])->assertOk()
            ->assertJsonPath('data.status', 'info')->assertJsonPath('data.info_note', 'يرجى إرفاق صورة سارية للسجل التجاري لعام 2026.')->assertJsonPath('data.steps.2.state', 'action');
        $this->post('/api/public/talent/employers/reply', ['ref' => $ref, 'email' => 'hr@yasmin-hotel.sy', 'reply' => 'أرفقنا السجل المجدد.', 'doc' => UploadedFile::fake()->create('cr2.pdf', 80, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.status', 'reviewing')->assertJsonPath('data.steps.2.state', 'done');
        $this->post('/api/public/talent/employers/reply', ['ref' => $ref, 'email' => 'hr@yasmin-hotel.sy', 'reply' => 'مرة أخرى'], ['Accept' => 'application/json'])->assertStatus(409);

        $this->login('platform@atmata.sy');
        $row = $this->getJson('/api/platform/talent/employers?status=reviewing')->assertOk()->json('data.0');
        $this->assertSame('أرفقنا السجل المجدد.', $row['info_reply']);
        $this->get("/api/files/{$row['info_file_id']}")->assertOk();
        $this->postJson("/api/platform/talent/employers/{$row['id']}/approve", ['slug' => 'yasmin-hotel', 'name_en' => 'Yasmin Hotel'])->assertOk();
        $this->postJson('/api/auth/logout');
        $this->postJson('/api/public/talent/employers/track', ['ref' => $ref, 'email' => 'hr@yasmin-hotel.sy'])->assertOk()
            ->assertJsonPath('data.status', 'approved')->assertJsonPath('data.steps.3.state', 'done');
        $this->assertSame('approved', TalentEmployerRequest::where('ref', $ref)->value('status'));
    }
}
