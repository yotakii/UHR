<?php

namespace App\Http\Controllers\Api\Hr;

use App\Http\Controllers\Controller;
use App\Models\CvUpload;
use App\Models\JobOpening;
use App\Services\Cv\CvUploads;
use App\Services\Recruitment\MatchScore;
use App\Support\Audit;
use App\Support\L;
use App\Support\Perm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** سير ذاتية من ملفات الشركة (تقرير العميل 1.14) */
class CvUploadController extends Controller
{
    public function __construct(private CvUploads $svc) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:80'], 'degree' => ['nullable', 'integer', 'between:0,4'], 'years' => ['nullable', 'integer', 'between:0,40'], 'status' => ['nullable', 'in:active,archived'], 'page' => ['nullable', 'integer', 'min:1']]);
        $page = $this->svc->query($f)->paginate(40);
        Audit::record('cvdb.search', null, null, ['source' => 'uploads', 'filters' => array_diff_key($f, ['page' => 1]), 'count' => $page->count(), 'total' => $page->total(), 'page' => $page->currentPage()]);
        return response()->json(['data' => collect($page->items())->map(fn ($u) => CvUploads::row($u)), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage()],
            'degrees' => array_values(MatchScore::DEGREES), 'extensions' => array_keys(CvUploads::EXT), 'max_mb' => CvUploads::maxMb(),
            'jobs' => JobOpening::where('status', 'open')->orderBy('id')->get()->map(fn ($j) => ['id' => $j->id, 'code' => $j->code, 'ar' => $j->title_ar, 'en' => $j->title_en]),
            'can' => ['edit' => Perm::can($request->user(), 'candidates', 'edit')]]);
    }

    public function store(Request $request): JsonResponse
    {
        $mb = CvUploads::maxMb();
        $request->validate(['file' => ['required', 'file', 'max:'.$mb * 1024], 'consent' => ['accepted']], ['consent.accepted' => L::t('أكّد أن للشركة حق الاحتفاظ بهذه السير.', 'Confirm the company may keep these CVs.'),
            'file.max' => L::t("حجم الملف أكبر من {$mb} ميغابايت.", "The file is larger than {$mb} MB."), 'file.uploaded' => L::t('تعذّر رفع الملف؛ قد يكون حجمه أكبر من المسموح.', 'The file could not be uploaded; it may be too large.')]);
        return response()->json(['data' => CvUploads::row($this->svc->store($request->file('file'), $request->user())->load(['file', 'candidate', 'uploader.employee']))], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:190'], 'email' => ['nullable', 'email', 'max:190'], 'mobile' => ['nullable', 'string', 'max:40'], 'city' => ['nullable', 'string', 'max:80'],
            'major' => ['nullable', 'string', 'max:150'], 'last_position' => ['nullable', 'string', 'max:150'], 'degree_level' => ['nullable', 'integer', 'between:0,4'], 'years_exp' => ['nullable', 'integer', 'between:0,60'], 'note' => ['nullable', 'string', 'max:500']]);
        return $this->one($this->svc->update(CvUpload::findOrFail($id), $d));
    }

    public function archive(Request $request, int $id): JsonResponse { return $this->one($this->svc->archive(CvUpload::findOrFail($id), $request->boolean('restore'))); }

    public function toJob(Request $request, int $id): JsonResponse
    {
        $u = CvUpload::findOrFail($id);
        $d = $request->validate(['job_id' => ['required', 'integer'], 'name' => ['required', 'string', 'max:190'], 'gender' => ['required', 'in:M,F'], 'email' => ['required', 'email', 'max:190'],
            'mobile' => ['required', 'string', 'regex:/^[+0-9 ().-]{7,40}$/'], 'degree_level' => ['required', 'integer', 'between:0,4'], 'years_exp' => ['required', 'integer', 'between:0,60']]);
        return response()->json(['data' => ['candidate_id' => $this->svc->toJob($u, $d, $request->user())->id]], 201);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->svc->delete(CvUpload::with('file')->findOrFail($id));
        return response()->json(['data' => null]);
    }

    private function one(CvUpload $u): JsonResponse { return response()->json(['data' => CvUploads::row($u->refresh()->load(['file', 'candidate.jobOpening', 'uploader.employee']))]); }
}
