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

    public function matched(Request $request): JsonResponse
    {
        return response()->json(['verified' => $this->inst->verifyMatched($request->user())]);
    }
}
