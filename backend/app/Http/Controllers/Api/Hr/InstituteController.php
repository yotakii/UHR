<?php

namespace App\Http\Controllers\Api\Hr;

use App\Http\Controllers\Controller;
use App\Models\TalentCohort;
use App\Models\TalentVerification;
use App\Services\Talent\Institutes;
use App\Support\Perm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** المؤسسة التعليمية (UHR TALENT 29c): الدفعات، استيراد القوائم، رابط الدعوة، الأوائل، وطلبات التوثيق */
class InstituteController extends Controller
{
    public function __construct(private Institutes $inst) {}

    public function index(Request $request): JsonResponse
    {
        $cohorts = TalentCohort::withCount(['members', 'members as claimed_count' => fn ($q) => $q->whereNotNull('talent_profile_id')])->orderByDesc('year')->orderByDesc('id')->get();
        $u = $request->user();
        return response()->json(['stats' => $this->inst->stats(), 'cohorts' => $cohorts->map(fn ($c) => Institutes::cohortRow($c))->values(),
            'can' => ['edit' => Perm::can($u, 'institute', 'edit'), 'decide' => Perm::can($u, 'institute', 'decide'), 'create' => Perm::can($u, 'institute', 'create')]]);
    }

    public function cohort(int $id): JsonResponse
    {
        return response()->json(['data' => Institutes::cohortRow(TalentCohort::with('members')->withCount('members')->findOrFail($id), true)]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => Institutes::cohortRow($this->inst->saveCohort(null, $request->user(), $request->all()))], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => Institutes::cohortRow($this->inst->saveCohort(TalentCohort::findOrFail($id), $request->user(), $request->all()))]);
    }

    public function invite(int $id): JsonResponse
    {
        return response()->json(['data' => Institutes::cohortRow($this->inst->rotateInvite(TalentCohort::findOrFail($id)))]);
    }

    public function template(): BinaryFileResponse
    {
        return response()->download($this->inst->template(), 'uhr-cohort-template.xlsx')->deleteFileAfterSend();
    }

    public function import(Request $request, int $id): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120']]);
        return response()->json(['data' => $this->inst->import(TalentCohort::findOrFail($id), $request->file('file'), $request->boolean('commit'))]);
    }

    public function honors(Request $request, int $id): JsonResponse
    {
        $c = $this->inst->honors(TalentCohort::findOrFail($id), $request->user(), $request->all());
        return response()->json(['data' => Institutes::cohortRow($c->load('members')->loadCount('members'), true)]);
    }

    public function verifications(Request $request): JsonResponse
    {
        $s = $request->validate(['status' => ['nullable', 'in:pending,verified,rejected,revoked,all']])['status'] ?? 'pending';
        $rows = TalentVerification::with(['profile', 'member.cohort'])->when($s !== 'all', fn ($q) => $q->where('status', $s))->latest('id')->limit(300)->get();
        return response()->json(['data' => $rows->map(fn ($v) => Institutes::requestRow($v))->values(), 'pending' => TalentVerification::where('status', 'pending')->count()]);
    }

    public function decide(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['decision' => ['required', 'in:verified,rejected,revoked'], 'note' => ['nullable', 'string', 'max:500']]);
        $r = $this->inst->decide(TalentVerification::with('member.cohort')->findOrFail($id), $request->user(), $v['decision'], $v['note'] ?? null);
        return response()->json(['data' => Institutes::requestRow($r->load(['profile', 'member.cohort']))]);
    }

    // 29e
    public function windows(): JsonResponse
    {
        $partners = \App\Models\Company::where('status', 'active')->where('plan', '!=', 'institute')->orderBy('name_ar')->get(['id', 'name_ar', 'name_en']);
        return response()->json(['data' => \App\Models\TalentWindow::latest('starts_on')->get()->map(fn ($w) => \App\Services\Talent\Windows::row($w, true))->values(),
            'cohorts' => TalentCohort::orderByDesc('year')->get(['id', 'name', 'year']), 'partners' => $partners->map(fn ($c) => ['id' => $c->id, 'ar' => $c->name_ar, 'en' => $c->name_en])->values(),
            'sectors' => \App\Services\Talent\Employers::SECTORS]);
    }

    public function storeWindow(Request $request, \App\Services\Talent\Windows $w): JsonResponse
    {
        return response()->json(['data' => \App\Services\Talent\Windows::row($w->save(null, $request->user(), $request->all()), true)], 201);
    }

    public function updateWindow(Request $request, \App\Services\Talent\Windows $w, int $id): JsonResponse
    {
        return response()->json(['data' => \App\Services\Talent\Windows::row($w->save(\App\Models\TalentWindow::findOrFail($id), $request->user(), $request->all()), true)]);
    }

    public function windowStatus(Request $request, \App\Services\Talent\Windows $w, int $id): JsonResponse
    {
        $v = $request->validate(['status' => ['required', 'in:published,closed,draft']]);
        return response()->json(['data' => \App\Services\Talent\Windows::row($w->status(\App\Models\TalentWindow::findOrFail($id), $v['status']), true)]);
    }

    public function outcomes(): JsonResponse
    {
        return response()->json(['data' => \App\Services\Talent\Windows::outcomes()]);
    }

    public function assessments(): JsonResponse
    {
        $rows = \App\Models\TalentAssessment::with('profile')->latest('id')->limit(300)->get();
        $graduates = TalentVerification::with('profile')->where('status', 'verified')->get()->unique('talent_profile_id')
            ->map(fn ($v) => ['id' => $v->talent_profile_id, 'name' => $v->profile?->name, 'major' => $v->entry['major'] ?? null])->values();
        return response()->json(['data' => $rows->map(fn ($a) => ['id' => $a->id, 'profile_id' => $a->talent_profile_id, 'name' => $a->profile?->name, 'skill' => $a->skill, 'score' => $a->score, 'passed' => $a->passed,
            'assessed_on' => $a->assessed_on->toDateString(), 'note' => $a->note, 'status' => $a->status])->values(), 'graduates' => $graduates]);
    }

    public function assess(Request $request, \App\Services\Talent\Windows $w): JsonResponse
    {
        $a = $w->assess($request->user(), $request->all());
        return response()->json(['data' => ['id' => $a->id]], 201);
    }

    public function revokeAssessment(\App\Services\Talent\Windows $w, int $id): JsonResponse
    {
        $w->revokeAssessment(\App\Models\TalentAssessment::findOrFail($id));
        return response()->json(['ok' => true]);
    }

    public function matched(Request $request): JsonResponse
    {
        return response()->json(['verified' => $this->inst->verifyMatched($request->user())]);
    }
}
