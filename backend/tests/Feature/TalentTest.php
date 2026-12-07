<?php

namespace Tests\Feature;

use App\Models\Notice;
use App\Models\TalentProfile;
use App\Models\User;
use App\Notifications\TalentMail;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** UHR TALENT (29a): «جواز الموهبة» والموافقات والنشر، و«الظهور المميّز» بدفع يدوي يثبّته مشرف المنصة */
class TalentTest extends TestCase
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

    private function register(string $email = 'nour.talent@mail.sy'): void
    {
        $this->postJson('/api/public/talent/register', ['name' => 'نور', 'family_name' => 'الخطيب', 'email' => $email, 'password' => 'Talent#2026', 'password_confirmation' => 'Talent#2026', 'agree' => true, 'adult' => true])->assertCreated();
    }

    private function fill(): void
    {
        $this->putJson('/api/me/talent', ['section' => 'personal', 'step' => 2, 'data' => ['name' => 'نور', 'family_name' => 'الخطيب', 'headline' => 'خريجة فندقة وضيافة', 'phone' => '+963 944 000 111',
            'dob' => '2003-05-01', 'governorate' => 'DAM', 'about' => 'خريجة المعهد التقاني للفندقة، أحب العمل مع الضيوف وتنظيم الفعاليات.']])->assertOk();
        $this->putJson('/api/me/talent', ['section' => 'education', 'data' => ['education' => [['degree' => 'diploma', 'institution' => 'المعهد التقاني للفندقة', 'major' => 'إدارة فندقية', 'year' => 2026]]]])->assertOk();
        $this->putJson('/api/me/talent', ['section' => 'skills', 'data' => ['skills' => [['name' => 'الاستقبال الفندقي', 'level' => 3], ['name' => 'Microsoft Excel', 'level' => 2], ['name' => 'الاستقبال الفندقي', 'level' => 1]]]])
            ->assertOk()->assertJsonCount(2, 'data.skills');
        $this->putJson('/api/me/talent', ['section' => 'languages', 'data' => ['languages' => [['lang' => 'العربية', 'level' => 'native'], ['lang' => 'English', 'level' => 'good']]]])->assertOk();
        $this->putJson('/api/me/talent', ['section' => 'preferences', 'data' => ['preferences' => ['roles' => ['موظفة استقبال'], 'governorates' => ['DAM', 'LAT'], 'relocate' => true,
            'contracts' => ['full_time', 'seasonal'], 'salary' => 250, 'currency' => 'USD']]])->assertOk();
    }

    public function test_passport_consents_publishing_and_privacy(): void
    {
        $this->getJson('/api/public/talent')->assertOk()->assertJsonPath('data.enabled', true)->assertJsonPath('data.premium', false);
        $this->postJson('/api/public/talent/register', ['name' => 'نور', 'family_name' => 'العلي', 'email' => 'x@mail.sy', 'password' => 'Talent#2026', 'password_confirmation' => 'Talent#2026'])->assertUnprocessable()
            ->assertJsonValidationErrors(['agree', 'adult']);
        $this->register();
        $this->getJson('/api/me/talent')->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.consents.showcase', null)
            ->assertJsonPath('data.consents.profile.version', '1.0');
        // العمر الأدنى من إعداد المنصة
        $this->putJson('/api/me/talent', ['section' => 'personal', 'data' => ['name' => 'نور', 'family_name' => 'الخطيب', 'dob' => '2012-01-01']])->assertUnprocessable()->assertJsonValidationErrors(['dob']);
        $this->putJson('/api/me/talent', ['section' => 'experience', 'data' => ['experience' => [['type' => 'work', 'org' => 'فندق', 'role' => 'متدربة', 'from' => '2025-06', 'to' => '2025-01']]]])
            ->assertUnprocessable();
        $this->fill();
        $p = TalentProfile::firstOrFail();
        $this->assertGreaterThanOrEqual(60, $p->completeness);
        // النشر يحتاج موافقة العرض المجهول
        $this->postJson('/api/me/talent/publish', ['publish' => true])->assertStatus(409)->assertJsonPath('code', 'consent_required');
        $this->postJson('/api/me/talent/consents', ['showcase' => true, 'marketing' => false])->assertOk()->assertJsonPath('data.consents.marketing', null);
        $this->postJson('/api/me/talent/publish', ['publish' => true])->assertOk()->assertJsonPath('data.status', 'published');
        // سحب الموافقة يخفي الملف فوراً
        $this->postJson('/api/me/talent/consents', ['showcase' => false, 'marketing' => false])->assertOk()->assertJsonPath('data.status', 'paused');
        // «تصدير بياناتي» = ملف Excel مقروء بورقة لكل قسم
        $res = $this->get('/api/me/talent/export', ['Accept-Language' => 'ar'])->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $reader = new \OpenSpout\Reader\XLSX\Reader(); $reader->open($res->baseResponse->getFile()->getPathname());
        $sheets = []; foreach ($reader->getSheetIterator() as $sh) { $rows = []; foreach ($sh->getRowIterator() as $r) $rows[] = $r->toArray(); $sheets[$sh->getName()] = $rows; }
        $reader->close();
        $this->assertSame(['ملفي', 'التعليم', 'الخبرة', 'المهارات', 'اللغات', 'الدورات', 'المشاريع', 'ما أبحث عنه', 'الظهور المميّز'], array_keys($sheets));
        $this->assertContains(['الاسم', 'نور الخطيب'], $sheets['ملفي']);
        $this->assertSame('250 USD', collect($sheets['ما أبحث عنه'])->firstWhere(0, 'الراتب المتوقع')[1]);
        // الصورة والسيرة: لصاحبها فقط (ولمشرف المنصة) — لا لحساب متقدم آخر
        $this->postJson('/api/me/talent/photo', ['photo' => UploadedFile::fake()->image('me.jpg')])->assertOk();
        $photo = TalentProfile::firstOrFail()->photo_file_id;
        $this->get("/api/files/{$photo}")->assertOk();
        $this->login('leen.ali@mail.sy');
        $this->get("/api/files/{$photo}")->assertForbidden();
        $this->getJson('/api/me/talent')->assertOk()->assertJsonPath('data', null);
        // الموظف لا يملك جواز موهبة (بوابة المتقدم فقط)
        $this->login('samer.halabi@uniqueness.sy');
        $this->getJson('/api/me/talent')->assertForbidden();
        // الحذف بكلمة المرور
        $this->login('nour.talent@mail.sy', 'Talent#2026');
        // سبب الحذف إلزامي، و«سبب آخر» يحتاج توضيحاً
        $this->deleteJson('/api/me/talent', ['password' => 'Talent#2026'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->deleteJson('/api/me/talent', ['password' => 'Talent#2026', 'reason' => 'other'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->deleteJson('/api/me/talent', ['password' => 'wrong', 'reason' => 'found_job'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->deleteJson('/api/me/talent', ['password' => 'Talent#2026', 'reason' => 'other', 'note' => 'سأعود لاحقاً بعد التخرج'])->assertOk();
        $this->assertSame(0, TalentProfile::count());
        $this->assertTrue(User::where('email', 'nour.talent@mail.sy')->exists());
        // المنصة ترى ملخص الأسباب
        $this->login('platform@atmata.sy');
        $this->getJson('/api/platform/talent')->assertOk()->assertJsonPath('data.deletions.total', 1)
            ->assertJsonPath('data.deletions.reasons.0.key', 'other')->assertJsonPath('data.deletions.notes.0.note', 'سأعود لاحقاً بعد التخرج');
        // قائمة الأسباب من إعدادات المنصة: «other» لا يُحذف
        $cfg = $this->getJson('/api/platform/talent/settings')->assertOk()->json('data');
        $this->putJson('/api/platform/talent/settings', ['delete_reasons' => [['key' => 'found_job', 'ar' => 'وجدت عملاً', 'en' => 'I found a job'], ['key' => 'moved', 'ar' => 'سافرت', 'en' => 'I moved abroad']]] + $cfg)
            ->assertUnprocessable()->assertJsonValidationErrors('delete_reasons');
        $this->putJson('/api/platform/talent/settings', ['delete_reasons' => [['key' => 'moved', 'ar' => 'سافرت', 'en' => 'I moved abroad'], ['key' => 'other', 'ar' => 'سبب آخر', 'en' => 'Other']]] + $cfg)->assertOk();
        $this->assertSame(['moved', 'other'], array_column(\App\Services\Talent\Passport::cfg()['delete_reasons'], 'key'));
    }

    public function test_premium_request_manual_payment_and_reminder(): void
    {
        $this->register();
        $this->fill();
        $this->postJson('/api/me/talent/premium', ['package' => 'm1'])->assertStatus(409)->assertJsonPath('code', 'premium_unavailable');   // لا باقات مسعّرة بعد

        $this->login('platform@atmata.sy');
        $cfg = $this->getJson('/api/platform/talent/settings')->assertOk()->assertJsonPath('ready', false)->json('data');
        $cfg['premium']['packages'][0]['amount'] = 10;
        $cfg['premium']['packages'][1]['amount'] = 25;
        $cfg['premium']['bank'] = ['name' => 'بنك البركة', 'holder' => 'Atmata Group', 'account' => '0123456789', 'iban' => '', 'note_ar' => 'اكتب بريدك في ملاحظة الحوالة', 'note_en' => 'Write your email in the note'];
        $this->putJson('/api/platform/talent/settings', $cfg)->assertOk()->assertJsonPath('ready', true);
        $this->postJson('/api/platform/talent/settings/qr', ['qr' => UploadedFile::fake()->image('qr.png')])->assertOk();

        $this->login('nour.talent@mail.sy', 'Talent#2026');
        $me = $this->getJson('/api/me/talent')->assertOk()->assertJsonPath('premium.ready', true)->assertJsonPath('premium.qr', \App\Services\Talent\Passport::cfg()['premium']['qr_file_id'])->assertJsonCount(2, 'premium.packages');
        $qr = \App\Services\Talent\Passport::cfg()['premium']['qr_file_id'];
        $this->get("/api/files/{$qr}")->assertOk();
        $this->post('/api/me/talent/premium', ['package' => 'm1', 'note' => 'حوالة من حساب والدي', 'receipt' => UploadedFile::fake()->image('receipt.jpg')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('premium.requests.0.status', 'pending')->assertJsonPath('premium.requests.0.amount', 10);
        $this->postJson('/api/me/talent/premium', ['package' => 'm3'])->assertStatus(409)->assertJsonPath('code', 'premium_pending');
        $platform = User::where('email', 'platform@atmata.sy')->value('id');
        $notice = Notice::allCompanies()->where('user_id', $platform)->latest('id')->firstOrFail();
        $this->assertStringStartsWith('talent-premium:', $notice->link);
        $rid = (int) explode(':', $notice->link)[1];

        $this->login('platform@atmata.sy');
        $this->getJson('/api/platform/talent')->assertOk()->assertJsonPath('data.counts.pending', 1)->assertJsonPath('data.requests.0.profile.name', 'نور الخطيب');
        $receipt = \App\Models\TalentPremiumRequest::findOrFail($rid)->receipt_file_id;
        $this->get("/api/files/{$receipt}")->assertOk();
        $this->postJson("/api/platform/talent/premium/{$rid}", ['decision' => 'paid'])->assertUnprocessable()->assertJsonValidationErrors(['paid_amount', 'reference', 'paid_on']);
        $this->postJson("/api/platform/talent/premium/{$rid}", ['decision' => 'paid', 'paid_amount' => 10, 'reference' => 'TRF-88213', 'paid_on' => '2026-10-11'])
            ->assertOk()->assertJsonPath('data.status', 'paid');
        $p = TalentProfile::firstOrFail();
        $this->assertTrue($p->isPremium());
        $this->assertSame('2026-11-11', $p->premium_until->toDateString());
        Notification::assertSentTo(User::where('email', 'nour.talent@mail.sy')->first(), TalentMail::class);
        $this->getJson('/api/platform/talent?status=all')->assertOk()->assertJsonPath('data.profiles.0.premium', true)->assertJsonPath('data.counts.premium', 1);

        // التجديد يمتد من نهاية المدة الحالية، والرفض يحتاج سبباً
        $this->login('nour.talent@mail.sy', 'Talent#2026');
        $this->postJson('/api/me/talent/premium', ['package' => 'm3'])->assertOk();
        $r2 = \App\Models\TalentPremiumRequest::latest('id')->value('id');
        $this->login('platform@atmata.sy');
        $this->postJson("/api/platform/talent/premium/{$r2}", ['decision' => 'rejected', 'note' => 'قصير'])->assertUnprocessable();
        $this->postJson("/api/platform/talent/premium/{$r2}", ['decision' => 'paid', 'paid_amount' => 25, 'reference' => 'TRF-90001', 'paid_on' => '2026-10-12'])->assertOk();
        $this->assertSame('2027-02-09', TalentProfile::firstOrFail()->premium_until->toDateString());

        // تذكير قبل الانتهاء مرة واحدة، ثم الإنهاء المبكر بسبب
        Carbon::setTestNow(Carbon::parse('2027-02-04 10:00:00', 'Asia/Damascus'));
        $this->assertSame(1, app(\App\Services\Talent\Premium::class)->sweep());
        $this->assertSame(0, app(\App\Services\Talent\Premium::class)->sweep());
        $this->postJson('/api/platform/talent/profiles/'.TalentProfile::firstOrFail()->id.'/revoke', ['reason' => 'خطأ في تثبيت الحوالة'])->assertOk();
        $this->assertFalse(TalentProfile::firstOrFail()->isPremium());
        // غير مشرف المنصة لا يصل للوحة
        $this->login('hr@uniqueness.sy');
        $this->getJson('/api/platform/talent')->assertForbidden();
    }
}
