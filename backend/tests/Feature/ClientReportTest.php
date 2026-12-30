<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Employee;
use App\Models\Notice;
use App\Models\RequestStep;
use App\Models\Resignation;
use App\Models\Role;
use App\Models\User;
use App\Services\Exit\ExitFlow;
use App\Services\Workflow\Workflow;
use App\Support\Settings;
use App\Support\Tenant;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** تقرير اختبار العميل الأول (28 كانون الأول 2026) — الدفعة الأولى: الاعتمادات، التعيين، العرض، كلمة المرور، والاستقالة */
class ClientReportTest extends TestCase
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

    private function emp(string $code): Employee { return Employee::allCompanies()->where('code', $code)->firstOrFail(); }

    private function emailOf(string $code): string { return User::where('employee_id', $this->emp($code)->id)->value('email'); }

    private function kinds(string $email, string $kind) { $this->login($email); return collect($this->getJson('/api/me/approvals')->assertOk()->json('data'))->where('kind', $kind)->values(); }

    private function leave(): int
    {
        $this->login('samer.halabi@uniqueness.sy');
        return $this->postJson('/api/me/leave', ['type' => 'annual', 'from' => '2026-11-15', 'to' => '2026-11-15', 'reason' => 'ظرف عائلي', 'substitute_id' => $this->emp('UHR-1009')->id])->assertSuccessful()->json('data.id')
            ?? \App\Models\LeaveRequest::allCompanies()->where('employee_id', $this->emp('UHR-1007')->id)->latest('id')->value('id');
    }

    private function terminate(array $over = [], string $code = 'UHR-1007')
    {
        $this->login('hr@uniqueness.sy');
        return $this->postJson('/api/hr/offboarding', $over + ['employee_id' => $this->emp($code)->id, 'cause' => 'dismissal', 'reasons' => ['performance'], 'last_day' => '2026-10-13', 'rehire' => true, 'notes' => 'ملاحظات كافية الطول للطلب']);
    }

    private function clearance(int $id): void
    {
        Tenant::run($this->emp('UHR-1007')->company_id, function () use ($id) {
            foreach (range(1, 4) as $_) {
                if (! $s = Workflow::current(Resignation::findOrFail($id))) break;
                $u = $s->user_id ? User::find($s->user_id) : User::whereHas('roles', fn ($q) => $q->where('key', $s->role_key))->where('company_id', $s->company_id)->first();
                app(ExitFlow::class)->decide(Resignation::find($id), $u->load('roles'), true, null);
            }
        });
        $this->assertSame('clearance', Resignation::find($id)->status);
    }

    public function test_pending_requests_follow_the_new_manager(): void
    {
        $this->leave();
        $this->assertCount(1, $this->kinds('alaa.sheikhani@uniqueness.sy', 'leave'));
        $new = $this->emp('UHR-1003');   // رشا — الموارد البشرية
        Tenant::run($new->company_id, fn () => $this->emp('UHR-1007')->update(['manager_id' => $new->id]));
        $this->assertCount(0, $this->kinds('alaa.sheikhani@uniqueness.sy', 'leave'));
        $row = $this->kinds('hr@uniqueness.sy', 'leave')->first(fn ($r) => $r['employee']['code'] === 'UHR-1007');
        $this->assertNotNull($row);
        $this->assertSame('pending_manager', $row['status']);
        $this->assertNotNull($row['steps'][0]['moved_from']);
        $this->postJson("/api/me/approvals/{$row['step_id']}", ['decision' => 'approve', 'note' => 'موافق'])->assertOk();
    }

    public function test_employee_without_manager_goes_to_the_department_head(): void
    {
        $e = $this->emp('UHR-1007');
        Tenant::run($e->company_id, function () use ($e) {
            $e->update(['manager_id' => null]);
            $e->department->update(['head_id' => $this->emp('UHR-1008')->id]);
            $this->assertSame($this->emp('UHR-1008')->id, Workflow::managerOf($e->fresh())->id);
            Settings::put('workflow', ['no_manager' => 'skip']);
            $this->assertNull(Workflow::managerOf($e->fresh()));
            Settings::put('workflow', ['no_manager' => 'head']);
        });
        $this->leave();
        $this->assertCount(1, $this->kinds('alaa.sheikhani@uniqueness.sy', 'leave'));
        $this->login('admin@uniqueness.sy');
        $this->putJson('/api/hr/admin/chains-no-manager', ['no_manager' => 'skip'])->assertOk()->assertJsonPath('no_manager', 'skip');
    }

    public function test_hr_transfers_a_stuck_approval_with_a_reason(): void
    {
        $id = $this->leave();
        $step = RequestStep::allCompanies()->where('subject_id', $id)->where('subject_type', (new \App\Models\LeaveRequest)->getMorphClass())->where('status', 'pending')->firstOrFail();
        $lama = User::where('email', 'lama.azmeh@uniqueness.sy')->firstOrFail();
        $this->postJson("/api/hr/approvals/steps/{$step->id}/transfer", ['user_id' => $lama->id, 'note' => 'المدير خارج الخدمة'])->assertForbidden();   // الموظف نفسه
        $this->login('hr@uniqueness.sy');
        $ids = collect($this->getJson("/api/hr/approvals/steps/{$step->id}/targets")->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($lama->id));
        $this->assertFalse($ids->contains(User::where('employee_id', $this->emp('UHR-1007')->id)->value('id')));   // لا يعتمد طلبه بنفسه
        $this->postJson("/api/hr/approvals/steps/{$step->id}/transfer", ['user_id' => $lama->id, 'note' => 'قصير'])->assertUnprocessable();
        $this->postJson("/api/hr/approvals/steps/{$step->id}/transfer", ['user_id' => $lama->id, 'note' => 'المدير السابق خارج الخدمة'])->assertOk();
        $this->assertCount(0, $this->kinds('alaa.sheikhani@uniqueness.sy', 'leave'));
        $this->assertCount(1, $this->kinds('lama.azmeh@uniqueness.sy', 'leave'));
        // شركة أخرى لا تصل إليها
        $this->login('hr@atmata.sy');
        $this->postJson("/api/hr/approvals/steps/{$step->id}/transfer", ['user_id' => $lama->id, 'note' => 'محاولة من شركة أخرى'])->assertNotFound();
    }

    public function test_every_holder_of_the_role_sees_the_appointment_and_the_badge_matches(): void
    {
        $leen = Candidate::allCompanies()->whereHas('user', fn ($q) => $q->where('email', 'leen.ali@mail.sy'))->firstOrFail();
        Tenant::run($leen->company_id, function () use ($leen) {
            foreach (['hani.samman@uniqueness.sy', 'lama.azmeh@uniqueness.sy'] as $m) User::where('email', $m)->first()->roles()->syncWithoutDetaching(Role::where('key', 'hr_director')->pluck('id'));
            // المستوى بلا اسم محدد في السلسلة ← كل من يحمل الدور
            $ch = \App\Models\ApprovalChain::where('type', 'appointment')->first();
            $ch->update(['levels' => array_map(fn ($l) => ['user_id' => null] + $l, $ch->levels)]);
            app(\App\Services\Recruitment\OfferResponse::class)->openAppointment($leen);
        });
        $seen = [];
        foreach (['hr@uniqueness.sy', 'hani.samman@uniqueness.sy'] as $m) {
            $this->login($m);
            $rows = $this->getJson('/api/hr/approvals')->assertOk()->json('data');
            $tasks = collect($this->getJson('/api/hr/dashboard')->json('data.tasks') ?? $this->getJson('/api/hr/dashboard')->json('tasks'))->where('link', 'approvals')->where('kind', 'appointment');
            $this->assertSame(count($rows), $tasks->count(), $m);
            $seen[$m] = collect($rows)->pluck('appointment.current.mine', 'candidate.id')->get($leen->id);
        }
        $this->assertSame(['hr@uniqueness.sy' => true, 'hani.samman@uniqueness.sy' => true], $seen);
        // المستوى يُعتمد مرة واحدة ثم ينتقل للمالية، ويُسجَّل فعلاً
        $this->login('hr@uniqueness.sy');
        $flow = $leen->appointment()->with('approvals')->first();
        $this->postJson("/api/hr/approvals/{$flow->approvals[0]->id}", ['decision' => 'approved'])->assertOk();
        $this->assertSame('approved', $flow->approvals[0]->fresh()->status);
        $next = $flow->approvals[1]->fresh();
        $holder = User::where('company_id', $leen->company_id)->whereHas('roles', fn ($q) => $q->where('key', $next->role_key))->firstOrFail();
        $this->assertTrue(Notice::allCompanies()->where('user_id', $holder->id)->where('link', 'approvals')->exists());
        $this->login($holder->email);
        $this->assertContains($leen->id, collect($this->getJson('/api/hr/approvals')->json('data'))->pluck('candidate.id'));
    }

    public function test_weak_existing_password_must_be_changed_at_sign_in(): void
    {
        $cid = $this->emp('UHR-1007')->company_id;
        Tenant::run($cid, fn () => Settings::put('accounts', ['pw_enforce' => true] + Settings::get('accounts')));
        $this->login('samer.halabi@uniqueness.sy');
        $this->getJson('/api/me/leave')->assertForbidden()->assertJsonPath('code', 'password_change_required');
        // المتقدم للوظائف بلا شركة: لا يتأثر
        $this->login('leen.ali@mail.sy');
        $this->assertFalse((bool) User::where('email', 'leen.ali@mail.sy')->value('must_change_password'));
    }

    public function test_death_accepts_a_past_date_and_asks_no_rehire(): void
    {
        $this->terminate(['last_day' => '2026-10-05'])->assertUnprocessable()->assertJsonValidationErrors('last_day');
        $this->terminate(['cause' => 'death', 'last_day' => '2026-10-20'])->assertUnprocessable()->assertJsonValidationErrors('last_day');
        $r = $this->terminate(['cause' => 'death', 'reasons' => ['other'], 'last_day' => '2026-10-05'])->assertCreated()->json('data');
        $x = Resignation::find($r['id']);
        $this->assertNull($x->rehire);
        $this->assertSame([], $x->reasons ?? []);
        $this->clearance($r['id']);
        // بلا مقابلة خروج، وتسليم المهام ينتقل مباشرة للمستلم
        $this->postJson("/api/hr/offboarding/{$r['id']}/exit", ['rehire' => true])->assertConflict()->assertJsonPath('code', 'not_applicable');
        $d = $this->putJson("/api/hr/offboarding/{$r['id']}/handover", ['receiver_id' => $this->emp('UHR-1009')->id, 'tasks' => [['task' => 'مهام المشروع', 'status' => 'in_progress']]])->assertOk()->json('data');
        $this->assertTrue($d['handover']['employee']['absent']);
    }

    public function test_terminated_employee_receiver_and_hr_can_finish_the_handover(): void
    {
        $id = $this->terminate()->assertCreated()->json('data.id');
        $this->clearance($id);
        $rasha = $this->emp('UHR-1003');
        $this->login('hr@uniqueness.sy');
        $this->putJson("/api/hr/offboarding/{$id}/handover", ['receiver_id' => $rasha->id, 'tasks' => [['task' => 'مهام المشروع', 'status' => 'in_progress']]])->assertOk();
        // الموظف يوقّع من حسابه دون أن يرى نص الطلب
        $this->login('samer.halabi@uniqueness.sy');
        $lv = $this->getJson('/api/me/exit')->assertOk()->json('leaving');
        $this->assertSame([$id, null, ['employee']], [$lv['id'], $lv['text'], $lv['sign_handover']]);
        $this->postJson("/api/me/exit/{$id}/handover/sign", ['as' => 'employee'])->assertOk();
        // المستلم هو مدير الموارد البشرية: يؤكد من شاشة الاستقالات نفسها
        $this->login('hr@uniqueness.sy');
        $this->assertContains('receiver', $this->getJson("/api/hr/offboarding/{$id}")->json('data.sign_handover'));
        $this->postJson("/api/hr/offboarding/{$id}/handover/sign", ['as' => 'receiver'])->assertOk();
        $this->postJson("/api/hr/offboarding/{$id}/handover/sign", ['as' => 'manager'])->assertForbidden();   // له مدير
        $this->login('alaa.sheikhani@uniqueness.sy');
        $this->postJson("/api/me/exit/{$id}/handover/sign", ['as' => 'manager'])->assertOk();
        $this->login('hr@uniqueness.sy');
        $this->postJson("/api/hr/offboarding/{$id}/handover/sign", ['as' => 'hr'])->assertOk()->assertJsonPath('data.handover.done', true);
    }

    public function test_absent_leaver_and_missing_manager_do_not_block_the_exit(): void
    {
        $id = $this->terminate()->assertCreated()->json('data.id');
        $this->clearance($id);
        $e = $this->emp('UHR-1007');
        Tenant::run($e->company_id, function () use ($e) { Settings::put('workflow', ['no_manager' => 'skip']); $e->update(['manager_id' => null]); });
        $this->login('hr@uniqueness.sy');
        $this->putJson("/api/hr/offboarding/{$id}/handover", ['receiver_id' => $this->emp('UHR-1009')->id, 'tasks' => [['task' => 'مهام المشروع', 'status' => 'in_progress']]])->assertOk();
        $this->postJson("/api/hr/offboarding/{$id}/handover/absent", ['note' => ''])->assertUnprocessable();
        $this->postJson("/api/hr/offboarding/{$id}/handover/absent", ['note' => 'امتنع عن التوقيع'])->assertOk()->assertJsonPath('data.handover.employee.absent', true);
        $this->login('lama.azmeh@uniqueness.sy');
        $this->postJson("/api/me/exit/{$id}/handover/sign", ['as' => 'receiver'])->assertOk();
        $this->login('hr@uniqueness.sy');
        $this->assertContains('manager', $this->getJson("/api/hr/offboarding/{$id}")->json('data.sign_handover'));
        $this->postJson("/api/hr/offboarding/{$id}/handover/sign", ['as' => 'manager'])->assertOk();
        $this->postJson("/api/hr/offboarding/{$id}/clearance/manager/stamps", ['state' => 'none'])->assertOk();   // الموارد البشرية تنوب حيث لا مدير
    }

    public function test_termination_can_be_cancelled_and_late_request_is_flagged_in_the_list(): void
    {
        $id = $this->terminate()->assertCreated()->json('data.id');
        Carbon::setTestNow(now()->addDays(3));
        $this->login('hr@uniqueness.sy');
        $row = collect($this->getJson('/api/hr/offboarding')->json('data'))->firstWhere('id', $id);
        $this->assertSame([true, 3], [$row['overdue'], $row['waiting_days']]);
        $this->postJson("/api/hr/offboarding/{$id}/cancel", ['note' => 'قصير'])->assertUnprocessable();
        $this->postJson("/api/hr/offboarding/{$id}/cancel", ['note' => 'اتُّفق على استمرار الموظف'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame('active', $this->emp('UHR-1007')->status);
        $this->assertCount(0, $this->kinds('alaa.sheikhani@uniqueness.sy', 'exit')->where('id', $id));
    }

    public function test_report_counts_terminations_and_search_treats_percent_as_text(): void
    {
        $id = $this->terminate(['reasons' => ['performance']])->assertCreated()->json('data.id');
        $this->clearance($id);
        $this->login('hr@uniqueness.sy');
        $d = $this->getJson('/api/hr/offboarding/report?month=2026-10')->assertOk()->json('data');
        $this->assertSame(1, $d['terminations']);
        $this->assertSame(['cause:dismissal', 'dismissal:performance'], collect($d['reasons'])->where('kind', 'termination')->pluck('key')->sort()->values()->all());
        $this->assertNotEmpty($d['departments']);
        $this->assertSame(1, $d['rehire']);
        $this->assertCount(0, $this->getJson('/api/hr/offboarding?status=all&q=%25')->json('data'));
        $this->assertNotEmpty($this->getJson('/api/hr/offboarding?status=all')->json('data'));
    }

    public function test_interview_window_and_no_default_answers(): void
    {
        $id = $this->terminate(['last_day' => '2026-10-20'])->assertCreated()->json('data.id');
        $this->clearance($id);
        $this->login('hr@uniqueness.sy');
        $this->postJson("/api/hr/offboarding/{$id}/exit", ['rating' => 4])->assertConflict()->assertJsonPath('code', 'interview_too_early');
        Carbon::setTestNow(Carbon::parse('2026-10-19 10:00:00', 'Asia/Damascus'));
        $this->login('hr@uniqueness.sy');
        $base = ['noncompete' => true, 'rights' => true, 'rehire' => true];
        $this->postJson("/api/hr/offboarding/{$id}/exit", $base)->assertUnprocessable()->assertJsonValidationErrors(['rating', 'would_return']);
        $this->postJson("/api/hr/offboarding/{$id}/exit", $base + ['declined' => true])->assertUnprocessable();
        $this->postJson("/api/hr/offboarding/{$id}/exit", $base + ['declined' => true, 'notes' => 'اعتذر الموظف عن المقابلة'])->assertOk()->assertJsonPath('data.exit.rating', null);
        $d = $this->getJson('/api/hr/offboarding/report?month=2026-10')->json('data');
        $this->assertSame(0, $d['interviews']);   // لا تدخل في المتوسط
    }

    public function test_settlement_converts_every_amount_to_the_salary_currency(): void
    {
        $id = $this->terminate()->assertCreated()->json('data.id');
        $this->clearance($id);
        $e = $this->emp('UHR-1007');
        Tenant::run($e->company_id, function () use ($e, $id) {
            $e->update(['currency' => 'SYP', 'salary' => 9000000]);
            \App\Models\Asset::where('employee_id', $e->id)->update(['value' => 100]);
            $n = \App\Models\Asset::where('employee_id', $e->id)->whereIn('status', ['assigned', 'pending_ack'])->count();
            $r = Resignation::find($id);
            $r->update(['clearance' => array_replace_recursive($r->clearance ?? [], ['finance' => ['items' => ['loans' => ['state' => 'done', 'value' => 50, 'currency' => 'USD']]]])]);
            $s = ExitFlow::settlement($r->fresh());
            $this->assertSame(['USD'], $s['rate_missing']);
            \App\Models\ExchangeRate::create(['date' => '2026-10-01', 'from' => 'USD', 'to' => 'SYP', 'rate' => 11000]);
            $s = ExitFlow::settlement($r->fresh());
            $this->assertSame([], $s['rate_missing']);
            $this->assertEquals(50 * 11000, $s['finance']);
            $this->assertEquals($n * 100 * 11000, $s['assets']);
        });
    }

    public function test_termination_is_not_announced_to_staff_by_default(): void
    {
        $this->assertSame(['none', 'all'], Tenant::run($this->emp('UHR-1007')->company_id, fn () => [Settings::policy('exit')['inform_termination'], Settings::policy('exit')['inform_resignation']]));
    }
}
