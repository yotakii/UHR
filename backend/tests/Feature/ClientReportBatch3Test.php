<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Candidate;
use App\Models\CvUpload;
use App\Models\Employee;
use App\Models\JobOpening;
use App\Models\Notice;
use App\Models\Policy;
use App\Models\User;
use App\Notifications\CvAddedToJob;
use App\Support\Settings;
use App\Support\Tenant;
use App\Support\TitleCheck;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** تقرير اختبار العميل V.01 — الدفعة الثالثة: 1.4 المسميات، 1.5 الرصيد السالب، 1.6 تذكير الخروج، 1.7 صلاحية الإذن، 1.14 رفع السير */
class ClientReportBatch3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-12 10:30:00', 'Asia/Damascus'));
        $this->seed(TestDataSeeder::class);
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

    private function login(string $email): void
    {
        $this->postJson('/api/auth/logout');
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => '123456'])->assertOk();
    }

    private function samer(): Employee { return Employee::allCompanies()->where('email', 'samer.halabi@uniqueness.sy')->firstOrFail(); }

    /** @param array<string, mixed> $over */
    private function policy(string $key, array $over): void
    {
        Tenant::run($this->samer()->company_id, function () use ($key, $over) {
            Policy::create(['key' => $key, 'effective_from' => '2026-10-01', 'value' => $over + Settings::policy($key, '2026-10-12')]);
            Settings::bumpPolicies();
        });
    }

    public function test_over_balance_can_be_limited_or_blocked(): void
    {
        $e = $this->samer();
        $this->login('samer.halabi@uniqueness.sy');
        $left = (float) $this->getJson('/api/me/leave')->assertOk()->json('balance.remaining');
        $long = ['type' => 'annual', 'from' => '2026-12-01', 'to' => '2027-02-28', 'reason' => 'سفر طويل', 'substitute_id' => Employee::allCompanies()->where('code', 'UHR-1009')->value('id')];
        $has = fn () => $this->postJson('/api/me/leave/check', $long)->assertOk()->json();
        $r = $has();
        $this->assertArrayHasKey('over_balance', $r['warnings'] ?? $r['data']['warnings'] ?? [], json_encode($r, JSON_UNESCAPED_UNICODE));   // الافتراضي: مسموح بملاحظة
        $this->assertGreaterThan(0, $left);

        foreach (['block' => 0, 'limit' => 2] as $mode => $max) {
            Policy::allCompanies()->where('company_id', $e->company_id)->where('key', 'leave_rules')->delete();
            $this->policy('leave_rules', ['over_balance' => $mode, 'over_balance_days' => $max]);
            $r = $has();
            $this->assertArrayHasKey('to', $r['errors'] ?? $r['data']['errors'] ?? [], "$mode ".json_encode($r, JSON_UNESCAPED_UNICODE));
            $this->postJson('/api/me/leave', $long)->assertUnprocessable()->assertJsonValidationErrors('to');
        }
    }

    public function test_policy_screen_accepts_the_new_values(): void
    {
        $this->login('admin@uniqueness.sy');
        $v = Tenant::run($this->samer()->company_id, fn () => Settings::policy('leave_rules', '2026-10-12'));
        $this->postJson('/api/hr/policies', ['key' => 'leave_rules', 'value' => ['over_balance' => 'limit', 'over_balance_days' => 1.5] + $v, 'effective_from' => '2026-10-12'])->assertSuccessful();
        $saved = Policy::allCompanies()->where('key', 'leave_rules')->where('company_id', $this->samer()->company_id)->latest('id')->first()->value;
        $this->assertSame('limit', $saved['over_balance']);
        $this->assertEquals(1.5, $saved['over_balance_days']);
        $this->postJson('/api/hr/policies', ['key' => 'leave_rules', 'value' => ['over_balance' => 'x'] + $v, 'effective_from' => '2026-10-12'])->assertUnprocessable();
        $t = Tenant::run($this->samer()->company_id, fn () => Settings::policy('terminal', '2026-10-12'));
        $this->postJson('/api/hr/policies', ['key' => 'terminal', 'value' => ['checkout_remind' => false] + $t, 'effective_from' => '2026-10-12'])->assertSuccessful();
    }

    public function test_checkout_reminder_once_after_shift_end(): void
    {
        $e = $this->samer(); $uid = User::where('employee_id', $e->id)->value('id');
        AttendanceDay::allCompanies()->where('employee_id', $e->id)->whereDate('date', '2026-10-12')->delete();
        $d = Tenant::run($e->company_id, fn () => AttendanceDay::create(['employee_id' => $e->id, 'date' => '2026-10-12', 'in_at' => '2026-10-12 08:00:00']));
        $n = fn () => Notice::allCompanies()->where('user_id', $uid)->where('link', 'my-attendance')->count();
        $end = Tenant::run($e->company_id, fn () => \App\Services\Attendance\WorkSchedules::resolve($e, '2026-10-12')['shift']['end']);
        $at = fn (int $min) => Carbon::setTestNow(Carbon::parse('2026-10-12', 'Asia/Damascus')->addMinutes($min));

        $at($end + 5); $this->artisan('attendance:remind-checkout'); $this->assertSame(0, $n());
        $at($end + 11); $this->artisan('attendance:remind-checkout'); $this->assertSame(1, $n());
        $at($end + 30); $this->artisan('attendance:remind-checkout'); $this->assertSame(1, $n(), 'مرة واحدة لليوم');

        // من سجّل خروجه لا يُذكَّر، ولا أحد عند إيقاف الإعداد
        $d->refresh()->update(['checkout_reminded_at' => null, 'out_at' => '2026-10-12 16:00:00']);
        $this->artisan('attendance:remind-checkout'); $this->assertSame(1, $n());
        $d->update(['out_at' => null]);
        $this->policy('terminal', ['checkout_remind' => false]);
        $this->artisan('attendance:remind-checkout'); $this->assertSame(1, $n());
    }

    public function test_job_title_must_match_in_both_languages(): void
    {
        $this->assertSame('terms', TitleCheck::issue('مهندس معماري', 'Structural Engineer')['reason']);
        $this->assertSame('terms', TitleCheck::issue('مهندس إنشائي', 'Architect')['reason']);
        foreach ([['مهندس معماري', 'Architect'], ['مدير الموارد البشرية', 'HR Manager'], ['مدير مشروع', 'Project Manager'], ['محاسب أول', 'Senior Accountant'], ['المدير المالي', 'Chief Financial Officer (CFO)'], ['مدير التسويق والمبيعات', 'Sales & Marketing Manager']] as [$ar, $en]) {
            $this->assertNull(TitleCheck::issue($ar, $en), "$ar / $en");
        }
        // بيانات النظام التجريبية كلها متطابقة: لا تنبيه كاذب
        $this->login('hr@uniqueness.sy');
        $this->assertSame([], array_map(fn ($i) => $i['title_ar'].' / '.$i['title_en'].' — '.$i['reason'], $this->getJson('/api/hr/employees/title-issues')->assertOk()->json('data')));

        $e = $this->samer();
        $f = $this->getJson("/api/hr/employees/{$e->id}")->assertOk()->json('data');
        $body = ['name' => $e->name, 'name_en' => $e->name_en, 'gender' => $e->gender, 'title_ar' => 'مهندس معماري', 'title_en' => 'Structural Engineer', 'department_id' => $f['department_id'], 'location_id' => $f['location_id'],
            'manager_id' => $f['manager_id'], 'email' => $e->email, 'phone' => $f['phone'], 'national_id' => $f['national_id'], 'dob' => $f['dob'], 'job_id' => null];
        $this->putJson("/api/hr/employees/{$e->id}", $body)->assertUnprocessable()->assertJsonPath('code', 'title_mismatch')->assertJsonValidationErrors('title_en');
        $this->putJson("/api/hr/employees/{$e->id}", $body + ['confirm_title' => true])->assertOk();
        $this->assertCount(0, $this->getJson('/api/hr/employees/title-issues')->json('data'), 'المؤكَّد لا يعود إلى القائمة');
        $e->fresh()->update(['title_ok' => null]);
        $rows = $this->getJson('/api/hr/employees/title-issues')->json('data');
        $this->assertSame([$e->id], array_column(array_filter($rows, fn ($r) => $r['kind'] === 'employee'), 'id'));
        $this->postJson('/api/hr/employees/title-issues/confirm', ['kind' => 'employee', 'id' => $e->id])->assertOk()->assertJsonCount(0, 'data');
        $this->putJson("/api/hr/employees/{$e->id}/title", ['title_ar' => 'مهندس معماري', 'title_en' => 'Architect'])->assertOk();
        $this->assertSame('Architect', $e->fresh()->title_en);
        $this->assertCount(0, $this->getJson('/api/hr/employees/title-issues')->json('data'));
    }

    public function test_company_cv_files_upload_search_and_add_to_job(): void
    {
        Storage::fake('local'); Notification::fake();
        $this->login('hr@uniqueness.sy');
        $txt = "ليلى حسن\nمهندسة برمجيات\nlayla.hasan@example.com\n+963 944 123 456\nبكالوريوس هندسة معلوماتية\nخبرة 6 سنوات في تطوير الويب";
        $docx = function (string $text): string {
            $p = tempnam(sys_get_temp_dir(), 'cv'); $z = new \ZipArchive(); $z->open($p, \ZipArchive::OVERWRITE | \ZipArchive::CREATE);
            $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
            $z->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.implode('', array_map(fn ($l) => "<w:p><w:r><w:t>{$l}</w:t></w:r></w:p>", explode("\n", $text))).'</w:body></w:document>');
            $z->close(); return $p;
        };
        $up = fn (string $path, string $name, array $x = ['consent' => '1']) => $this->post('/api/hr/cv-uploads', ['file' => new UploadedFile($path, $name, null, null, true)] + $x, ['Accept' => 'application/json']);
        $file = $docx($txt);
        $up($file, 'cv.docx', [])->assertUnprocessable()->assertJsonValidationErrors('consent');
        $r = $up($file, 'cv.docx')->assertCreated()->json('data');
        $this->assertSame(['ليلى حسن', 'layla.hasan@example.com', 6, 2, true], [$r['name'], $r['email'], $r['years'], $r['degree'], $r['searchable']]);
        $up($file, 'again.docx')->assertConflict()->assertJsonPath('code', 'duplicate');
        $this->post('/api/hr/cv-uploads', ['file' => UploadedFile::fake()->create('x.exe', 5), 'consent' => '1'], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->assertCount(1, $this->getJson('/api/hr/cv-uploads?q='.urlencode('تطوير الويب'))->assertOk()->json('data'));
        $this->assertCount(0, $this->getJson('/api/hr/cv-uploads?q='.urlencode('محاسبة'))->json('data'));
        $this->putJson("/api/hr/cv-uploads/{$r['id']}", ['name' => 'ليلى حسن', 'email' => $r['email'], 'major' => 'هندسة معلوماتية', 'last_position' => 'مهندسة برمجيات', 'degree_level' => 2, 'years_exp' => 6])->assertOk()->assertJsonPath('data.major', 'هندسة معلوماتية');

        $job = JobOpening::allCompanies()->where('company_id', $this->samer()->company_id)->where('status', 'open')->orderBy('id')->firstOrFail();
        $body = ['job_id' => $job->id, 'name' => 'ليلى حسن', 'gender' => 'F', 'email' => $r['email'], 'mobile' => '+963 944 123 456', 'degree_level' => 2, 'years_exp' => 6];
        $this->postJson("/api/hr/cv-uploads/{$r['id']}/job", ['email' => 'samer.halabi@uniqueness.sy'] + $body)->assertUnprocessable()->assertJsonPath('code', 'staff_email');
        $id = $this->postJson("/api/hr/cv-uploads/{$r['id']}/job", $body)->assertCreated()->json('data.candidate_id');
        $c = Candidate::allCompanies()->findOrFail($id);
        $this->assertSame(['screening', 'upload', false], [$c->stage, $c->source, (bool) $c->keep_cv]);
        $this->assertGreaterThan(0, $c->match_score);
        $acc = User::findOrFail($c->user_id);
        $this->assertNull($acc->company_id); $this->assertFalse($acc->isActivated());
        Notification::assertSentTo($acc, CvAddedToJob::class, fn ($n) => $n->activate && str_contains($n->url, '/activate/'));
        $this->getJson("/api/hr/candidates/{$id}")->assertOk();
        // صاحب السيرة يفعّل حسابه من الرابط ويرى طلبه
        $url = Notification::sent($acc, CvAddedToJob::class)->first()->url;
        $this->postJson('/api/auth/logout'); $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/activate/'.basename($url), ['password' => 'Strong#Pass1', 'password_confirmation' => 'Strong#Pass1'])->assertOk();
        $this->getJson('/api/me/applications')->assertOk()->assertJsonFragment(['ref' => $c->ref]);
        $this->login('hr@uniqueness.sy');
        $this->postJson("/api/hr/cv-uploads/{$r['id']}/job", $body)->assertUnprocessable()->assertJsonPath('code', 'already_applied');
        $this->get("/api/files/{$r['file']['id']}")->assertOk();

        // الحذف النهائي يُبقي الملف لأنه صار جزءاً من ملف المتقدم؛ وسيرة غير مضافة يُحذف ملفها
        $this->deleteJson("/api/hr/cv-uploads/{$r['id']}")->assertOk();
        $this->assertNotNull($c->fresh()->cv_file_id); $this->get("/api/files/{$r['file']['id']}")->assertOk();
        $two = $up($docx("Omar Said\nomar@example.com"), 'omar.docx')->assertCreated()->json('data');
        $path = \App\Models\StoredFile::allCompanies()->find($two['file']['id'])->path;
        Storage::disk('local')->assertExists($path);
        $this->postJson("/api/hr/cv-uploads/{$two['id']}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
        $this->deleteJson("/api/hr/cv-uploads/{$two['id']}")->assertOk();
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, CvUpload::allCompanies()->count());

        $this->login('samer.halabi@uniqueness.sy');
        $this->getJson('/api/hr/cv-uploads')->assertForbidden();
    }
}
