<?php

namespace App\Services\Cv;

use App\Exceptions\ApiException;
use App\Models\Candidate;
use App\Models\CvUpload;
use App\Models\JobOpening;
use App\Models\Role;
use App\Models\StoredFile;
use App\Models\User;
use App\Notifications\CvAddedToJob;
use App\Services\Accounts\Invites;
use App\Services\Policies\TextExtractor;
use App\Services\Recruitment\MatchBands;
use App\Services\Recruitment\MatchScore;
use App\Support\Audit;
use App\Support\Counters;
use App\Support\L;
use App\Support\Like;
use App\Support\Notify;
use App\Support\Settings;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * سير ذاتية من ملفات الشركة (تقرير العميل 1.14): تُرفع دفعة واحدة، ويُستخرج منها ما أمكن (الاسم، البريد، الجوال، الخبرة، المؤهل)
 * لتراجعه الموارد البشرية. لا تختلط بالمتقدمين حتى تُضاف السيرة إلى شاغر: عندها يُنشأ ملف متقدم ويُبلَّغ صاحبها بالبريد.
 */
class CvUploads
{
    public const EXT = ['pdf' => ['application/pdf'], 'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'doc' => ['application/msword', 'application/octet-stream', 'application/x-ole-storage', 'application/cdfv2', 'application/CDFV2'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png']];

    public static function maxMb(): int { return (int) Settings::docs()['max_mb']; }

    public function query(array $f): Builder
    {
        $q = CvUpload::with(['file', 'candidate.jobOpening', 'uploader.employee'])->where('status', ($f['status'] ?? 'active') === 'archived' ? 'archived' : 'active');
        if (isset($f['degree']) && $f['degree'] !== '') $q->where('degree_level', '>=', (int) $f['degree']);
        if (isset($f['years']) && $f['years'] !== '') $q->where('years_exp', '>=', (int) $f['years']);
        foreach (preg_split('/\s+/u', trim((string) ($f['q'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) as $w) {
            $like = Like::of($w);
            $q->where(fn ($x) => $x->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like)->orWhere('major', 'ilike', $like)->orWhere('last_position', 'ilike', $like)
                ->orWhere('city', 'ilike', $like)->orWhere('note', 'ilike', $like)->orWhere('text', 'ilike', $like));
        }
        return $q->latest('id');
    }

    public function store(UploadedFile $file, User $by): CvUpload
    {
        $ext = mb_strtolower($file->getClientOriginalExtension());
        if (! isset(self::EXT[$ext]) || ! in_array($file->getMimeType(), self::EXT[$ext], true)) throw ApiException::field('file', L::t('الصيغ المقبولة: PDF أو Word أو صورة.', 'Accepted formats: PDF, Word or an image.'), 'bad_type');
        $hash = hash_file('sha256', $file->getRealPath());
        if ($old = CvUpload::where('hash', $hash)->first()) throw new ApiException(L::t("هذا الملف مرفوع سابقاً باسم «{$old->name}».", "This file was already uploaded as “{$old->name}”."), 'duplicate', 409);
        $text = null;
        try { $text = (new TextExtractor())->extract($file->getRealPath(), $ext); } catch (\Throwable $e) { report($e); }
        $text = $text === null ? null : self::clean($text);
        $info = self::parse($text ?? '', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
        $path = $file->store('cv-uploads/'.now()->format('Y/m'), 'local');
        $f = StoredFile::create(['disk' => 'local', 'path' => $path, 'name' => mb_substr($file->getClientOriginalName(), -190), 'size' => $file->getSize(), 'mime' => $file->getMimeType(), 'uploaded_by' => $by->id]);
        $u = CvUpload::create($info + ['file_id' => $f->id, 'hash' => $hash, 'text' => $text === null ? null : mb_substr($text, 0, 60000), 'uploaded_by' => $by->id, 'status' => 'active']);
        Audit::record('cvdb.uploaded', $u, null, ['name' => $u->name, 'file' => $f->name]);
        return $u;
    }

    /** نص صالح للحفظ والبحث: أشكال الحروف العربية الموصولة في PDF ← حروفها الأصلية، بلا محارف تحكم */
    public static function clean(string $t): string
    {
        $t = mb_convert_encoding($t, 'UTF-8', 'UTF-8');
        if (class_exists(\Normalizer::class)) $t = \Normalizer::normalize($t, \Normalizer::FORM_KC) ?: $t;
        return trim(preg_replace(['/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '/\n{3,}/'], ['', '', "\n\n"], $t));
    }

    /** ما يمكن استخراجه من النص — اقتراح للمراجعة، والحقل غير المؤكد يُترك فارغاً */
    public static function parse(string $text, string $filename): array
    {
        $t = strtr($text, array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], array_map('strval', range(0, 9))));
        $email = preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $t, $m) ? mb_strtolower($m[0]) : null;
        $mobile = preg_match('/(?<![\d])(?:\+|00)?\d(?:[\s().-]?\d){7,14}(?!\d)/', $t, $m) ? trim($m[0]) : null;
        $years = preg_match_all('/(\d{1,2})\s*\+?\s*(?:سنة|سنوات|عاماً|أعوام|years?|yrs?)/iu', $t, $m) ? min(40, max(array_map('intval', $m[1]))) : null;
        $deg = null;
        foreach ([4 => 'دكتوراه|\bph\.?d\b|doctorate', 3 => 'ماجستير|\bmaster|\bmba\b|\bm\.?sc\b', 2 => 'بكالوريوس|إجازة في|إجازة جامعية|\bbachelor|\bb\.?sc\b|\bb\.?a\b', 1 => 'معهد متوسط|معهد تقاني|دبلوم|\bdiploma'] as $lvl => $re) if (preg_match("/{$re}/iu", $t)) { $deg = $lvl; break; }
        return ['name' => self::name($t) ?? self::fromFile($filename), 'email' => $email && strlen($email) <= 190 ? $email : null, 'mobile' => $mobile ? mb_substr($mobile, 0, 40) : null, 'years_exp' => $years, 'degree_level' => $deg];
    }

    private static function name(string $t): ?string
    {
        foreach (array_slice(array_values(array_filter(array_map('trim', explode("\n", $t)))), 0, 6) as $line) {
            $line = trim(preg_replace('/^(?:الاسم(?: الكامل)?|name|full name)\s*[:：-]\s*/iu', '', $line));
            if (! preg_match('/^[\p{L}\p{M}.\'’-]+(?:\s+[\p{L}\p{M}.\'’-]+){1,4}$/u', $line) || mb_strlen($line) > 60) continue;
            if (preg_match('/سيرة|السيرة|ذاتية|معلومات|بيانات|الخبر|مهندس|مدير|محاسب|curriculum|vitae|resume|profile|contact|personal|engineer|manager|developer|experience|summary|objective/iu', $line)) continue;
            return $line;
        }
        return null;
    }

    private static function fromFile(string $f): string
    {
        $n = trim(preg_replace(['/\b(?:cv|resume|curriculum|vitae)\b|السيرة|سيرة|الذاتية|ذاتية/iu', '/[_\-.()\[\]\d]+/u', '/\s+/u'], [' ', ' ', ' '], str_replace('_', ' ', $f)));
        return mb_substr($n !== '' ? $n : ($f !== '' ? $f : 'CV'), 0, 190);
    }

    public function update(CvUpload $u, array $d): CvUpload
    {
        $u->update($d);
        Audit::record('cvdb.upload_updated', $u, null, ['name' => $u->name, 'fields' => array_keys($d)]);
        return $u;
    }

    public function archive(CvUpload $u, bool $restore): CvUpload
    {
        $u->update($restore ? ['status' => 'active', 'archived_at' => null] : ['status' => 'archived', 'archived_at' => now()]);
        Audit::record($restore ? 'cvdb.upload_restored' : 'cvdb.upload_archived', $u, null, ['name' => $u->name]);
        return $u;
    }

    /** حذف نهائي: السيرة وملفها — ويبقى الملف إن أُضيفت إلى شاغر لأنه صار جزءاً من ملف المتقدم */
    public function delete(CvUpload $u): void
    {
        $f = $u->file; $id = $u->id;
        $keep = $f && Candidate::where('cv_file_id', $f->id)->exists();
        DB::transaction(function () use ($u, $f, $keep) { $u->delete(); if ($f && ! $keep) $f->delete(); });
        if ($f && ! $keep) Storage::disk($f->disk)->delete($f->path);
        Audit::record('cvdb.upload_deleted', null, null, ['id' => $id]);   // بلا بيانات شخصية
    }

    /** إضافة إلى شاغر: ملف متقدم في «الفرز» وحساب ينتظر التفعيل، ورسالة لصاحب السيرة */
    public function toJob(CvUpload $u, array $d, User $by): Candidate
    {
        $job = JobOpening::with('company')->findOrFail($d['job_id']);
        if ($job->status !== 'open') throw ApiException::field('job_id', L::t('هذا الشاغر غير مفتوح.', 'This job is not open.'), 'job_closed');
        $email = mb_strtolower(trim($d['email']));
        if (Candidate::where('job_opening_id', $job->id)->whereRaw('lower(email) = ?', [$email])->exists()) throw ApiException::field('job_id', L::t('لصاحب هذا البريد طلب على الشاغر نفسه.', 'This email already has an application for this job.'), 'already_applied');
        $acc = User::whereRaw('lower(email) = ?', [$email])->first();
        if ($acc && $acc->company_id) throw ApiException::field('email', L::t('هذا البريد لحساب موظف. الموظف يتقدّم من «الترشيح الداخلي».', 'This email belongs to a staff account. Employees apply through internal mobility.'), 'staff_email');
        if ($acc && ! $acc->hasRole('candidate')) throw ApiException::field('email', L::t('هذا البريد مستخدم لحساب آخر.', 'This email is used by another account.'), 'email_taken');

        return DB::transaction(function () use ($u, $d, $by, $job, $email, $acc) {
            $new = ! $acc;
            if ($new) {
                $acc = User::create(['email' => $email, 'password' => Invites::unusable(), 'name' => trim($d['name']), 'company_id' => null, 'locale' => app()->getLocale(), 'invited_at' => now()]);
                $acc->roles()->attach(Role::where('key', 'candidate')->value('id'));
            }
            $deg = (int) $d['degree_level'];
            $c = Candidate::create(['ref' => Counters::candidateRef(), 'job_opening_id' => $job->id, 'stage' => 'screening', 'stage_at' => now()->toDateString(), 'user_id' => $acc->id,
                'name' => trim($d['name']), 'gender' => $d['gender'], 'email' => $email, 'mobile' => trim($d['mobile']), 'address' => $u->city,
                'education' => [['phase' => MatchScore::DEGREES[$deg]['ar'], 'institute' => '', 'major' => (string) $u->major, 'year' => '', 'grade' => '']],
                'experience' => $u->last_position ? [['company' => '', 'position' => $u->last_position, 'from' => '', 'to' => '', 'tasks' => '', 'reason' => '']] : [], 'refs' => [],
                'salary' => 0, 'source' => 'upload', 'years_exp' => (int) $d['years_exp'], 'degree_level' => $deg, 'match_score' => 0, 'keep_cv' => false, 'cv_file_id' => $u->file_id]);
            $m = MatchScore::total($c, $job);
            $c->update(['match_score' => $m, 'match_band' => MatchBands::of($m)]);
            $c->log("أُضيفت السيرة من ملفات الشركة إلى الشاغر — {$by->displayName('ar')}", "CV added to the job from the company files — {$by->displayName('en')}");
            $u->update(['candidate_id' => $c->id, 'name' => trim($d['name']), 'email' => $email, 'mobile' => trim($d['mobile']), 'degree_level' => $deg, 'years_exp' => (int) $d['years_exp']]);
            Audit::record('cvdb.upload_to_job', $c, null, ['job' => $job->code, 'upload' => $u->id]);
            Notify::hr("أُضيفت سيرة {$c->name} إلى المتقدمين لوظيفة {$job->title_ar}", "{$c->name}'s CV was added to the applicants for {$job->title_en}", "cand:{$c->id}");
            $url = $new ? app(Invites::class)->issue($acc, 'invite', null, false) : rtrim((string) config('app.frontend_url'), '/').'/my';
            $co = $job->company;
            $acc->notify((new CvAddedToJob($url, $new, $job->title_ar, $job->title_en, $co->name_ar, $co->name_en, $c->ref))->afterCommit());
            return $c;
        });
    }

    public static function row(CvUpload $u): array
    {
        $c = $u->candidate;
        return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'mobile' => $u->mobile, 'city' => $u->city, 'major' => $u->major, 'last_position' => $u->last_position,
            'degree' => $u->degree_level, 'years' => $u->years_exp, 'note' => $u->note, 'status' => $u->status, 'searchable' => $u->text !== null, 'file' => $u->file ? ['id' => $u->file->id, 'name' => $u->file->name] : null,
            'candidate' => $c ? ['id' => $c->id, 'job' => ['ar' => $c->jobOpening->title_ar, 'en' => $c->jobOpening->title_en]] : null,
            'by' => $u->uploader ? ['ar' => $u->uploader->displayName('ar'), 'en' => $u->uploader->displayName('en')] : null, 'at' => $u->created_at?->toDateString()];
    }
}
