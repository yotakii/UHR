<?php

namespace App\Http\Controllers\Api\Hr;

use App\Http\Controllers\Controller;
use App\Models\JobOpening;
use App\Models\TalentIntro;
use App\Models\TalentShortlist;
use App\Models\TalentView;
use App\Services\Talent\Discovery;
use App\Services\Talent\Intros;
use App\Services\Talent\Passport;
use App\Support\Perm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** «اكتشاف المواهب» لجهة التوظيف (29b): بحث في الملفات المجهولة، التفاصيل بسقف يومي، القائمة المختصرة، وطلبات التعارف */
class TalentDiscoveryController extends Controller
{
    public function __construct(private Discovery $discovery, private Intros $intros) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'job' => ['nullable', 'integer'], 'governorate' => ['nullable', 'string', 'max:20'],
            'degree' => ['nullable', 'integer', 'between:0,4'], 'contract' => ['nullable', 'string', 'max:20'], 'language' => ['nullable', 'string', 'max:40'], 'shortlist' => ['nullable', 'boolean'], 'verified' => ['nullable', 'boolean'], 'window' => ['nullable', 'integer']]);
        $res = $this->discovery->search($request->user(), $f);
        $cfg = Passport::cfg()['intro'];
        return response()->json(['data' => $res['rows'], 'total' => $res['total'],
            'jobs' => JobOpening::where('status', 'open')->orderBy('title_ar')->get(['id', 'code', 'title_ar', 'title_en', 'salary_min', 'salary_max', 'currency', 'employment_type'])
                ->map(fn ($j) => ['id' => $j->id, 'code' => $j->code, 'title' => ['ar' => $j->title_ar, 'en' => $j->title_en], 'salary_min' => (float) $j->salary_min, 'salary_max' => (float) $j->salary_max, 'currency' => trim((string) $j->currency)])->values(),
            'governorates' => Passport::governorates(),
            'limits' => ['views' => (int) $cfg['daily_views'], 'views_used' => TalentView::whereDate('on', now()->toDateString())->count(),
                'intros' => (int) $cfg['daily_intros'], 'intros_used' => TalentIntro::where('created_at', '>=', now()->startOfDay())->count(), 'salary_ratio' => (float) $cfg['salary_ratio'], 'expire_days' => (int) $cfg['expire_days']],
            'counts' => ['shortlist' => TalentShortlist::count(), 'open' => TalentIntro::whereIn('status', TalentIntro::OPEN)->count(), 'accepted' => TalentIntro::where('status', 'accepted')->count()],
            'can' => ['send' => Perm::can($request->user(), 'talent', 'create')],
            'agreement' => \App\Services\Talent\Placements::agreement(\App\Support\Tenant::id()),
            'windows' => array_map(fn ($w) => \App\Services\Talent\Windows::row($w), \App\Services\Talent\Windows::visibleFor(\App\Support\Tenant::id()))]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->discovery->show($request->user(), $id, $request->integer('job') ?: null)]);
    }

    public function shortlist(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['on' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->discovery->shortlist($request->user(), $id, (bool) $v['on'], $v['note'] ?? null);
        return response()->json(['ok' => true]);
    }

    public function intros(Request $request): JsonResponse
    {
        $s = $request->validate(['status' => ['nullable', 'in:open,accepted,closed,all']])['status'] ?? 'all';
        $rows = TalentIntro::with(['jobOpening', 'candidate', 'sender.employee', 'placement.fee'])->latest('id')
            ->when($s === 'open', fn ($q) => $q->whereIn('status', TalentIntro::OPEN))->when($s === 'accepted', fn ($q) => $q->where('status', 'accepted'))
            ->when($s === 'closed', fn ($q) => $q->whereIn('status', ['declined', 'expired', 'withdrawn']))->limit(300)->get();
        return response()->json(['data' => $rows->map(fn ($i) => Intros::row($i, false) + ['placement' => $i->placement ? \App\Services\Talent\Placements::row($i->placement->setRelation('intro', $i), false) : null])->values(), 'decline_codes' => collect(Intros::DECLINE)->map(fn ($v, $k) => ['key' => $k, 'ar' => $v[0], 'en' => $v[1]])->values()]);
    }

    public function send(Request $request): JsonResponse
    {
        $i = $this->intros->send($request->user(), $request->all());
        return response()->json(['data' => Intros::row($i->load(['jobOpening', 'candidate', 'sender.employee']), false)], 201);
    }

    public function withdraw(Request $request, int $id): JsonResponse
    {
        $i = $this->intros->withdraw($request->user(), TalentIntro::findOrFail($id));
        return response()->json(['data' => Intros::row($i->load(['jobOpening', 'candidate', 'sender.employee']), false)]);
    }
}
