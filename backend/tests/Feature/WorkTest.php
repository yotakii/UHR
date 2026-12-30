<?php

namespace Tests\Feature;

use App\Models\DevelopmentPlan;
use App\Models\Employee;
use App\Models\PerformanceReview;
use App\Models\PointLog;
use App\Services\Work\Points;
use App\Support\Tenant;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** دفعة الملاحظات 15g: المهام، مؤشرات الأداء، النقاط من الأداء، وخطط تطوير الإدارة والشركة */
class WorkTest extends TestCase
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
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => '123456'])->assertOk();
    }

    private function emp(string $email): Employee { return Employee::allCompanies()->where('email', $email)->firstOrFail(); }

    private function points(Employee $e, string $source): int { return (int) PointLog::allCompanies()->where('employee_id', $e->id)->where('source', $source)->sum('points'); }

    public function test_manager_assigns_task_employee_submits_and_points_are_added(): void
    {
        $samer = $this->emp('samer.halabi@uniqueness.sy'); $other = $this->emp('hani.samman@uniqueness.sy');
        $this->login('alaa.sheikhani@uniqueness.sy');
        $this->postJson('/api/work/tasks', ['title' => 'مهمة خارج الفريق', 'employee_id' => $other->id, 'priority' => 'normal'])->assertUnprocessable()->assertJsonPath('code', 'out_of_scope');
        $id = $this->postJson('/api/work/tasks', ['title' => 'تحديث خادم البريد', 'employee_id' => $samer->id, 'priority' => 'high', 'due_on' => '2026-10-20'])->assertCreated()->json('data.id');
        $this->getJson('/api/work/tasks?view=team')->assertOk()->assertJsonPath('data.0.id', $id);

        $this->login('samer.halabi@uniqueness.sy');
        $this->getJson('/api/work/tasks')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.can.progress', true);
        $this->postJson("/api/work/tasks/{$id}/progress", ['status' => 'in_progress', 'progress' => 10])->assertOk();
        $this->postJson("/api/work/tasks/{$id}/progress", ['status' => 'in_progress', 'progress' => 50])->assertOk()->assertJsonPath('data.status', 'in_progress')->assertJsonPath('data.progress', 50);
        // المكلِّف على بوابة الموظف يُعلَم لحظياً على قناته الشخصية (لا قناة الشركة)
        $alaa = \App\Models\User::where('email', 'alaa.sheikhani@uniqueness.sy')->value('id');
        $samerUser = \App\Models\User::where('email', 'samer.halabi@uniqueness.sy')->value('id');
        \Illuminate\Support\Facades\Event::fake([\App\Events\Changed::class]);
        $this->postJson("/api/work/tasks/{$id}/progress", ['status' => 'in_progress', 'progress' => 50])->assertOk();
        \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\Changed::class, fn ($e) => $e->users === [$alaa] && $e->tables === ['work_tasks']);
        \Illuminate\Support\Facades\Event::assertNotDispatched(\App\Events\Changed::class, fn ($e) => $e->users === [$samerUser]);   // لا يُعلَم من غيّر بنفسه
        // المكلِّف يرى النسبة نفسها في القائمة والتفاصيل
        $this->login('alaa.sheikhani@uniqueness.sy');
        $this->getJson('/api/work/tasks?view=team')->assertOk()->assertJsonPath('data.0.progress', 50);
        $this->getJson('/api/work/tasks?view=created')->assertOk()->assertJsonPath('data.0.progress', 50);
        $this->getJson("/api/work/tasks/{$id}")->assertOk()->assertJsonPath('data.progress', 50);
        $this->login('samer.halabi@uniqueness.sy');
        $this->postJson("/api/work/tasks/{$id}/progress", ['status' => 'done', 'note' => 'تم التحديث واختباره'])->assertOk()->assertJsonPath('data.status', 'review');
        $this->postJson("/api/work/tasks/{$id}/decide", ['approve' => true])->assertForbidden();   // لا يعتمد مهمته بنفسه
        $this->assertSame(0, $this->points($samer, 'task'));

        $this->login('alaa.sheikhani@uniqueness.sy');
        $this->postJson("/api/work/tasks/{$id}/decide", ['approve' => false, 'note' => 'ق'])->assertUnprocessable();
        $this->postJson("/api/work/tasks/{$id}/decide", ['approve' => true])->assertOk()->assertJsonPath('data.status', 'done')->assertJsonPath('data.points', 10);
        $this->assertSame(10, $this->points($samer, 'task'));
        $this->postJson("/api/work/tasks/{$id}/cancel", ['note' => 'لا داعي لها الآن'])->assertStatus(409);

        // المهمة الذاتية للمدراء فقط افتراضياً (3.3)؛ وعند السماح للجميع وبنقاط: تُنجز مباشرة بنصف النقاط إن تأخرت
        $this->login('samer.halabi@uniqueness.sy');
        $this->getJson('/api/work/tasks')->assertJsonPath('can.self', false);
        $this->postJson('/api/work/tasks', ['title' => 'مهمة لنفسي', 'employee_id' => $samer->id, 'priority' => 'urgent', 'due_on' => '2026-10-20'])->assertUnprocessable()->assertJsonPath('code', 'self_task_off');
        Tenant::run($samer->company_id, fn () => \App\Support\Settings::put('points', ['self_tasks' => 'everyone', 'self_points' => true]));
        $self = $this->postJson('/api/work/tasks', ['title' => 'قراءة دليل الأمان', 'employee_id' => $samer->id, 'priority' => 'normal', 'due_on' => '2026-10-01'])->assertCreated()->json('data.id');
        $this->postJson("/api/work/tasks/{$self}/progress", ['status' => 'done'])->assertOk()->assertJsonPath('data.status', 'done');
        $this->assertSame(10 + 2, $this->points($samer, 'task'));   // 5 × 0.5 = 2.5 ← 2
        $this->getJson('/api/me/rewards')->assertOk()->assertJsonPath('points', (int) $samer->points + 12);   // الرصيد في متجر المكافآت
        $this->postJson("/api/work/tasks/{$self}/comments", ['body' => 'ملاحظة'])->assertOk();
        // قائمة بأكثر من مهمة من منشئين مختلفين (كانت تسقط بقراءة كسولة لموظف المنشئ)
        $this->getJson('/api/work/tasks?status=all')->assertOk()->assertJsonCount(2, 'data');
        $this->login('dana.shami@uniqueness.sy');
        $this->getJson("/api/work/tasks/{$id}")->assertNotFound();   // ليست له
    }

    /** تقرير الاختبار V.01: 3.2 خصم التأخر، 3.4 مصدر النقاط، 3.6 مهمة لعدة موظفين */
    public function test_shared_task_late_deduction_and_point_sources(): void
    {
        $samer = $this->emp('samer.halabi@uniqueness.sy');
        $this->login('alaa.sheikhani@uniqueness.sy');
        $this->postJson('/api/work/tasks', ['title' => 'مهمة بلا موعد', 'employee_ids' => [$samer->id], 'priority' => 'high'])->assertUnprocessable()->assertJsonValidationErrors('due_on');
        $this->postJson('/api/work/tasks', ['title' => 'مهمة بلا موظف', 'employee_ids' => [], 'priority' => 'high', 'due_on' => '2026-10-14'])->assertUnprocessable();
        $mate = collect($this->getJson('/api/work/tasks')->json('people'))->firstWhere('id', '!=', $samer->id);
        $this->assertNotNull($mate);
        $out = $this->emp('hani.samman@uniqueness.sy')->id;
        // موظف خارج النطاق يُسقط التكليف كله
        $this->postJson('/api/work/tasks', ['title' => 'جرد الأجهزة', 'employee_ids' => [$samer->id, $out], 'priority' => 'high', 'due_on' => '2026-10-14'])->assertUnprocessable();
        $this->assertSame(0, \App\Models\WorkTask::allCompanies()->where('title', 'جرد الأجهزة')->count());
        $r = $this->postJson('/api/work/tasks', ['title' => 'جرد الأجهزة', 'employee_ids' => [$samer->id, $mate['id']], 'priority' => 'high', 'due_on' => '2026-10-13'])
            ->assertCreated()->assertJsonPath('count', 2)->assertJsonPath('data.group.total', 2);
        $id = $r->json('data.id');
        $this->putJson("/api/work/tasks/{$id}", ['title' => 'جرد أجهزة القسم', 'priority' => 'high', 'due_on' => '2026-10-13', 'apply_group' => true])->assertOk();
        $this->assertSame(2, \App\Models\WorkTask::allCompanies()->where('title', 'جرد أجهزة القسم')->count());

        // سُلّمت في موعدها واعتُمدت بعده: بلا خصم
        Carbon::setTestNow(Carbon::parse('2026-10-13 15:00:00', 'Asia/Damascus'));
        $this->login('samer.halabi@uniqueness.sy');
        $this->getJson("/api/work/tasks/{$id}")->assertOk()->assertJsonPath('data.group.people.0.status', null);   // لا يرى حالة زملائه
        $this->postJson("/api/work/tasks/{$id}/progress", ['status' => 'done'])->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-10-15 10:00:00', 'Asia/Damascus'));
        $this->login('alaa.sheikhani@uniqueness.sy');
        $this->postJson("/api/work/tasks/{$id}/decide", ['approve' => true])->assertOk()->assertJsonPath('data.points', 10)->assertJsonPath('data.late', false)->assertJsonPath('data.group.done', 1);

        // سُلّمت بعد موعدها: نصف النقاط مع بيان السبب
        $late = $this->postJson('/api/work/tasks', ['title' => 'تقرير الأعطال', 'employee_id' => $samer->id, 'priority' => 'urgent', 'due_on' => '2026-10-14'])->assertCreated()->json('data.id');
        $this->login('samer.halabi@uniqueness.sy');
        $this->postJson("/api/work/tasks/{$late}/progress", ['status' => 'done'])->assertOk();
        $this->login('alaa.sheikhani@uniqueness.sy');
        $this->postJson("/api/work/tasks/{$late}/decide", ['approve' => true])->assertOk()->assertJsonPath('data.points', 7)->assertJsonPath('data.points_base', 15)->assertJsonPath('data.late', true);
        $this->assertSame(17, $this->points($samer, 'task'));

        // المهمة الخاصة للمدير: متاحة وبلا نقاط افتراضياً
        $me = $this->getJson('/api/work/tasks')->assertJsonPath('can.self', true)->json('me');
        $self = $this->postJson('/api/work/tasks', ['title' => 'مراجعة الميزانية', 'employee_id' => $me, 'priority' => 'urgent', 'due_on' => '2026-10-20'])->assertCreated()->json('data.id');
        $this->postJson("/api/work/tasks/{$self}/progress", ['status' => 'done'])->assertOk()->assertJsonPath('data.points', 0);

        $this->login('samer.halabi@uniqueness.sy');
        $rw = $this->getJson('/api/me/rewards')->assertOk();
        $rw->assertJsonPath('log.0.source', 'task')->assertJsonPath('log.0.points', 7);
        $this->assertStringContainsString('7 من 15', $rw->json('log.0.reason.ar'));
        $this->assertSame(17, collect($rw->json('sources'))->firstWhere('source', 'task')['points']);
    }

    public function test_kpis_scopes_entries_and_points(): void
    {
        $samer = $this->emp('samer.halabi@uniqueness.sy');
        $this->login('alaa.sheikhani@uniqueness.sy');
        $k = $this->postJson('/api/work/kpis', ['scope' => 'employee', 'employee_id' => $samer->id, 'name_ar' => 'التذاكر المغلقة', 'unit' => 'count', 'target' => 100, 'direction' => 'higher', 'period' => 'month'])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/work/kpis', ['scope' => 'company', 'name_ar' => 'رضا العملاء', 'unit' => 'percent', 'target' => 90, 'direction' => 'higher', 'period' => 'quarter'])->assertForbidden();
        $dept = $samer->department_id;
        $this->postJson('/api/work/kpis', ['scope' => 'department', 'department_id' => $dept, 'name_ar' => 'زمن الاستجابة', 'unit' => 'hours', 'target' => 4, 'direction' => 'lower', 'period' => 'month'])->assertCreated();
        $this->postJson("/api/work/kpis/{$k}/entries", ['period' => '2026-11', 'actual' => 50])->assertUnprocessable();   // فترة لم تبدأ
        $this->postJson("/api/work/kpis/{$k}/entries", ['period' => '2026-10', 'actual' => 115])->assertOk()->assertJsonPath('data.latest.achievement', 115);
        $this->assertSame(30, $this->points($samer, 'kpi'));
        $this->postJson("/api/work/kpis/{$k}/entries", ['period' => '2026-10', 'actual' => 120])->assertOk();
        $this->assertSame(30, $this->points($samer, 'kpi'));   // مرة واحدة للفترة

        $this->login('samer.halabi@uniqueness.sy');
        $this->postJson("/api/work/kpis/{$k}/entries", ['period' => '2026-09', 'actual' => 90])->assertForbidden();
        $this->login('hr@uniqueness.sy');
        $this->postJson('/api/work/kpis', ['scope' => 'company', 'name_ar' => 'رضا العملاء', 'unit' => 'percent', 'target' => 90, 'direction' => 'higher', 'period' => 'quarter'])->assertCreated();
        $this->login('samer.halabi@uniqueness.sy');
        $scopes = collect($this->getJson('/api/work/kpis')->assertOk()->json('data'))->pluck('scope')->unique()->sort()->values()->all();
        $this->assertSame(['company', 'department', 'employee'], $scopes);
        $this->login('dana.shami@uniqueness.sy');
        $this->assertSame(['company'], collect($this->getJson('/api/work/kpis')->json('data'))->pluck('scope')->unique()->values()->all());
    }

    public function test_review_points_settings_and_department_company_plans(): void
    {
        $samer = $this->emp('samer.halabi@uniqueness.sy');
        $this->login('hr@uniqueness.sy');
        $this->putJson('/api/work/points', ['enabled' => true, 'task' => ['low' => 1, 'normal' => 4, 'high' => 8, 'urgent' => 12], 'late_factor' => 0.5,
            'kpi_met' => 15, 'kpi_exceed' => 25, 'exceed_pct' => 110, 'review' => ['high' => 60, 'mid' => 30, 'low' => 0]])->assertOk()->assertJsonPath('data.review.high', 60);
        $this->putJson('/api/work/points', ['enabled' => true])->assertUnprocessable();
        $full = $this->getJson('/api/work/points')->assertOk()->assertJsonPath('data.self_tasks', 'managers')->json('data');
        $full['about']['high']['ar'] = 'مهمة لعميل رئيسي'; $full['self_tasks'] = 'none';
        $this->putJson('/api/work/points', $full)->assertOk()->assertJsonPath('data.about.high.ar', 'مهمة لعميل رئيسي')->assertJsonPath('data.self_tasks', 'none');
        $full['about']['high']['ar'] = '';
        $this->putJson('/api/work/points', $full)->assertUnprocessable();
        Tenant::run($samer->company_id, function () use ($samer) {
            $r = PerformanceReview::with('employee')->where('employee_id', $samer->id)->firstOrFail();
            $r->performance = 3;
            $this->assertSame(60, Points::review($r));
            $this->assertSame(0, Points::review($r));   // مرة واحدة
        });

        // خطة للشركة (الموارد البشرية) وخطة لإدارة (رئيسها)
        $plan = ['scope' => 'company', 'title' => 'خطة التحول الرقمي', 'gaps' => 'مهارات رقمية', 'goals' => [['text' => 'تدريب كل الموظفين على النظام']],
            'activities' => [['title' => 'ورشة تدريبية عامة', 'kind' => 'course', 'due_on' => '2026-12-01']]];
        $id = $this->postJson('/api/development/plans', $plan)->assertCreated()->assertJsonPath('data.scope', 'company')->assertJsonPath('data.employee', null)->json('data.id');
        $this->login('samer.halabi@uniqueness.sy');
        $this->assertNotContains($id, collect($this->getJson('/api/development')->json('plans'))->pluck('id')->all());   // مسودة
        $this->login('hr@uniqueness.sy');
        $this->postJson("/api/development/plans/{$id}/activate")->assertOk()->assertJsonPath('data.status', 'active');
        $this->login('samer.halabi@uniqueness.sy');
        $this->assertContains($id, collect($this->getJson('/api/development')->json('plans'))->pluck('id')->all());
        $this->postJson('/api/development/plans', ['scope' => 'department', 'department_id' => $samer->department_id] + $plan)->assertForbidden();
        $this->login('alaa.sheikhani@uniqueness.sy');
        $this->postJson('/api/development/plans', ['scope' => 'department', 'department_id' => $samer->department_id] + $plan)->assertCreated()->assertJsonPath('data.department.id', $samer->department_id);
        $this->postJson('/api/development/plans', $plan)->assertForbidden();   // خطة الشركة للموارد البشرية
        $this->assertSame(2, DevelopmentPlan::allCompanies()->whereIn('scope', ['company', 'department'])->count());
    }
}
