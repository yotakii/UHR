<?php

namespace App\Http\Controllers\Api\Hr;

use App\Http\Controllers\Controller;
use App\Http\Resources\HrCandidate;
use App\Models\Appointment;
use App\Models\AppointmentApproval;
use App\Services\Recruitment\AppointmentFlow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** «اعتماداتي»: قرارات التعيين F-31 التي دورها عند المستخدم — يعتمدها أو يرفضها من حسابه */
class ApprovalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $pay = \App\Services\Security\SalaryVault::open($user);
        $items = Appointment::with(['approvals', 'candidate.jobOpening.department', 'candidate.offer'])->latest('issued_at')->get()
            ->filter(fn ($ap) => ($cur = AppointmentFlow::current($ap)) && AppointmentFlow::canDecide($user, $cur))
            ->map(fn ($ap) => ['candidate' => HrCandidate::card($ap->candidate) + ['name_ar' => $ap->candidate->name, 'gender' => $ap->candidate->gender],
                'job' => ['title' => ['ar' => $ap->candidate->jobOpening->title_ar, 'en' => $ap->candidate->jobOpening->title_en], 'dept' => ['ar' => $ap->candidate->jobOpening->department->name_ar, 'en' => $ap->candidate->jobOpening->department->name_en]],
                'offer' => $ap->candidate->offer ? ['title' => $ap->candidate->offer->title, 'currency' => $ap->candidate->offer->currency, 'basic' => $pay ? $ap->candidate->offer->basic : null, 'housing' => $pay ? $ap->candidate->offer->housing : null,
                    'transport' => $pay ? $ap->candidate->offer->transport : null, 'fuel' => $pay ? $ap->candidate->offer->fuel : null, 'total' => $pay ? $ap->candidate->offer->total() : null, 'masked' => ! $pay, 'start_date' => $ap->candidate->offer->start_date?->toDateString(),
                    'contract' => $ap->candidate->offer->contract, 'leave_days' => $ap->candidate->offer->leave_days] : null,
                'appointment' => HrCandidate::appointment($ap, $ap->candidate, $user)])->values();
        return response()->json(['data' => $items]);
    }

    /** الحسابات التي يمكن تحويل خطوة عالقة إليها (1.10 / 2.7) */
    public function transferTargets(Request $request, int $stepId): JsonResponse
    {
        $s = \App\Models\RequestStep::with('subject')->findOrFail($stepId);
        abort_unless($s->subject && \App\Services\Workflow\Workflow::canTransfer($request->user()->loadMissing('roles'), $s), 403);
        return response()->json(['data' => \App\Services\Workflow\Workflow::transferTargets($s, $request->user())->map(fn ($u) => ['id' => $u->id, 'ar' => $u->displayName('ar'), 'en' => $u->displayName('en'), 'code' => $u->employee?->code])->sortBy('code')->values(),
            'reject_min' => (int) \App\Support\Settings::policy('leave_rules')['reject_min']]);
    }

    public function transfer(Request $request, \App\Services\Workflow\Workflow $flow, int $stepId): JsonResponse
    {
        $d = $request->validate(['user_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:500']]);
        $s = \App\Models\RequestStep::with('subject')->findOrFail($stepId);
        abort_unless($s->subject, 404);
        $flow->transfer($s, \App\Models\User::where('company_id', $s->company_id)->findOrFail($d['user_id']), $request->user()->loadMissing('roles'), (string) ($d['note'] ?? ''));
        return response()->json(['ok' => true]);
    }

    public function decide(Request $request, AppointmentFlow $flow, int $id): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])], 'reason' => ['nullable', 'string', 'max:500']]);
        $ap = $flow->decide(AppointmentApproval::whereHas('appointment')->findOrFail($id), $request->user(), $data['decision'], $data['reason'] ?? null);
        return response()->json(['data' => HrCandidate::appointment($ap->load('candidate.jobOpening.department'), $ap->candidate, $request->user())]);
    }
}
