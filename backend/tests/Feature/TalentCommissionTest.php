<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Company;
use App\Models\Employee;
use App\Models\JobOpening;
use App\Models\TalentFee;
use App\Models\TalentIntro;
use App\Models\TalentLedger;
use App\Models\TalentPlacement;
use App\Models\TalentProfile;
use App\Services\Talent\Intros;
use App\Services\Talent\Placements;
use App\Support\Tenant;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** UHR TALENT (29d): اتفاقية الجهة، التوظيف من تعارف مقبول ورسمه، الفوترة والسداد اليدوي، سعر الصرف، ضمان الاستبدال، والمؤشرات */
class TalentCommissionTest extends TestCase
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

    /** ملف منشور + تعارف مقبول من جهة $hr — يعيد [intro, candidate] */
    private function accepted(string $email, string $hr, string $slug): array
    {
        $this->postJson('/api/auth/logout');
        $this->postJson('/api/public/talent/register', ['name' => 'سارة', 'family_name' => 'يوسف', 'email' => $email, 'password' => 'Talent#2026', 'password_confirmation' => 'Talent#2026', 'agree' => true, 'adult' => true])->assertCreated();
        $p = TalentProfile::whereHas('user', fn ($u) => $u->where('email', $email))->firstOrFail();
        $p->update(['status' => 'published', 'phone' => '+963 944 111 222', 'education' => [['degree' => 'bachelor', 'institution' => 'جامعة دمشق', 'major' => 'إدارة أعمال', 'year' => 2025]],
            'consents' => ['profile' => ['at' => now()->toIso8601String(), 'version' => '1.0'], 'showcase' => ['at' => now()->toIso8601String(), 'version' => '1.0'], 'marketing' => null]]);
        $job = JobOpening::allCompanies()->where('company_id', Company::where('slug', $slug)->value('id'))->where('status', 'open')->firstOrFail();
        $this->login($hr);
        $id = $this->postJson('/api/hr/talent/intros', ['profile_id' => $p->id, 'job_id' => $job->id, 'contract' => 'full_time', 'salary_min' => 700, 'salary_max' => 1000, 'currency' => 'USD',
            'message' => 'نرغب في التعارف معك لوظيفة لدينا تناسب مؤهلك.'])->assertCreated()->json('data.id');
        $this->login($email, 'Talent#2026');
        $this->postJson("/api/me/talent/intros/{$id}/accept", ['gender' => 'F', 'phone' => '+963 944 111 222'])->assertOk();
        $i = TalentIntro::allCompanies()->findOrFail($id);
        return [$i, Candidate::allCompanies()->findOrFail($i->candidate_id)];
    }

    public function test_agreement_hire_fee_invoice_payment_guarantee_and_kpis(): void
    {
        $uni = Company::where('slug', 'uniqueness')->firstOrFail();
        [$intro, $cand] = $this->accepted('sara@mail.sy', 'hr@uniqueness.sy', 'uniqueness');

        // اتفاقية الجهة: الافتراضي ثم مخصّص
        $this->login('platform@atmata.sy');
        $this->getJson('/api/platform/talent/agreements')->assertOk()->assertJsonFragment(['id' => $uni->id])->assertJsonPath('defaults.fee_value', 8);
        $this->putJson("/api/platform/talent/agreements/{$uni->id}", ['fee_model' => 'percent', 'fee_value' => 150, 'currency' => 'USD', 'protection_days' => 180, 'guarantee_days' => 90])->assertUnprocessable();
        $this->putJson("/api/platform/talent/agreements/{$uni->id}", ['fee_model' => 'percent', 'fee_value' => 10, 'cap' => 1000, 'currency' => 'USD', 'protection_days' => 180, 'guarantee_days' => 90])
            ->assertOk()->assertJsonPath('data.custom', true);

        // قرار التعيين (hire) ← توظيف ورسم: 800 × 12 × 10% = 960 (دون السقف)
        $emp = Tenant::run($uni->id, function () use ($cand) {
            $e = Employee::where('status', 'active')->firstOrFail();
            $e->update(['salary' => 800, 'currency' => 'USD', 'hire_date' => now()->toDateString(), 'status' => 'onboarding']);
            Placements::onHire($cand, $e->refresh(), null);
            return $e;
        });
        $pl = TalentPlacement::allCompanies()->where('talent_intro_id', $intro->id)->firstOrFail();
        $this->assertTrue($pl->protected);
        $fee = TalentFee::allCompanies()->where('talent_placement_id', $pl->id)->firstOrFail();
        $this->assertSame(['due', 960.0, 9600.0], [$fee->status, $fee->amount, $fee->basis]);
        $this->assertContains('hired', TalentLedger::pluck('event')->all());
        $this->assertTrue(Intros::verifyLedger()['ok']);
        Tenant::run($uni->id, fn () => Placements::onHire($cand, $emp, null));   // لا تكرار
        $this->assertSame(1, TalentPlacement::allCompanies()->count());

        // الجهة ترى رسمها في طلبات التعارف (دون أساس الراتب)
        $this->login('hr@uniqueness.sy');
        $row = $this->getJson('/api/hr/talent/intros')->assertOk()->json('data.0.placement');
        $this->assertSame(960, (int) $row['fee']['amount']);
        $this->assertArrayNotHasKey('monthly_salary', $row);
        $this->getJson('/api/hr/talent')->assertOk()->assertJsonPath('agreement.fee_value', 10);

        // المنصة: فاتورة ثم سداد يدوي
        $this->login('platform@atmata.sy');
        $this->getJson('/api/platform/talent/commissions')->assertOk()->assertJsonPath('data.0.fee.status', 'due')->assertJsonPath('data.0.basis', 9600);
        $this->postJson("/api/platform/talent/fees/{$fee->id}", ['action' => 'paid'])->assertUnprocessable();
        $this->postJson("/api/platform/talent/fees/{$fee->id}", ['action' => 'invoice', 'invoice_no' => 'INV-2026-014'])->assertOk()->assertJsonPath('data.status', 'invoiced');
        $this->postJson("/api/platform/talent/fees/{$fee->id}", ['action' => 'paid', 'paid_amount' => 960, 'paid_reference' => 'TRF-7781', 'paid_on' => '2026-10-12'])->assertOk()->assertJsonPath('data.status', 'paid');

        // توظيف يدوي لتعارف آخر بالليرة دون سعر صرف ← بانتظار السعر، ثم سعر يدوي
        [$intro2] = $this->accepted('lama@mail.sy', 'hr@atmata.sy', 'atmata');
        $this->login('platform@atmata.sy');
        $this->assertSame($intro2->id, $this->getJson('/api/platform/talent/commissions?status=all')->json('accepted.0.id'));
        $this->postJson("/api/platform/talent/intros/{$intro2->id}/placement", ['monthly_salary' => 9000000, 'salary_currency' => 'SYP', 'start_date' => '2026-10-20', 'note' => 'أبلغت الجهة بالتوظيف بالبريد'])->assertCreated();
        $fee2 = TalentFee::allCompanies()->latest('id')->firstOrFail();
        $this->assertSame('needs_rate', $fee2->status);
        $this->postJson("/api/platform/talent/fees/{$fee2->id}", ['action' => 'rate', 'rate' => 0.0001])->assertOk()->assertJsonPath('data.status', 'due')->assertJsonPath('data.amount', 864);   // 9,000,000×12×0.0001×8%

        // ضمان الاستبدال: ترك العمل خلال 90 يوماً ← الرسم يُلغى
        Carbon::setTestNow(now()->addDays(40));
        Employee::withoutGlobalScopes()->whereKey($emp->id)->update(['status' => 'terminated', 'end_date' => now()->subDays(2)->toDateString()]);
        app(Placements::class)->sweep();
        $pl->refresh();
        $this->assertSame('left_early', $pl->status);
        $this->assertTrue($pl->checkpoints['30']['active'] === false);
        $this->assertSame('credited', $fee->fresh()->status);
        $this->assertStringContainsString('ضمان الاستبدال', $fee->fresh()->note);

        $k = $this->getJson('/api/platform/talent/commissions')->assertOk()->json('kpis');
        $this->assertSame(2, $k['placements']);
        $this->assertSame(100, $k['accept_pct']);
    }
}
