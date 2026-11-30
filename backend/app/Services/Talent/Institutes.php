<?php

namespace App\Services\Talent;

use App\Exceptions\ApiException;
use App\Models\TalentCohort;
use App\Models\TalentCohortMember;
use App\Models\TalentInstitution;
use App\Models\TalentProfile;
use App\Models\TalentVerification;
use App\Models\User;
use App\Notifications\TalentMail;
use App\Services\Assistant\Text;
use App\Support\Audit;
use App\Support\L;
use App\Support\Notify;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer;

/**
 * المؤسسات التعليمية (29c): الدفعات وقوائم الخريجين المستوردة وروابط الدعوة، وطلبات التوثيق V2 «موثّق من المعهد»،
 * وترشيح الأوائل بمعيار معلن وتوقيع. المؤسسة ترى من الملف المهني ما طُلب توثيقه فقط (المؤهل والاسم والرقم الجامعي).
 */
class Institutes
{
    public const KINDS = ['university', 'institute_public', 'institute_private', 'training_center', 'tourism_school'];
    public const COLUMNS = ['student_no' => ['الرقم الجامعي', 'EXAMPLE-0001'], 'name' => ['الاسم الكامل', 'مثال — احذف هذا السطر'], 'major' => ['التخصص', 'إدارة فندقية'],
        'degree' => ['المؤهل (secondary/diploma/bachelor/master/phd)', 'diploma'], 'grad_year' => ['سنة التخرج', '2026'], 'grade' => ['التقدير', 'جيد جداً'], 'honors' => ['من الأوائل (1/0)', '0']];
    public const MAX_ROWS = 3000;

    // ─── جهة المؤسسة (داخل Tenant المؤسسة) ───

    public function saveCohort(?TalentCohort $c, User $u, array $in): TalentCohort
    {
        $d = Validator::make($in, ['name' => ['required', 'string', 'min:3', 'max:160'], 'program' => ['required', 'string', 'max:160'], 'year' => ['required', 'integer', 'between:1990,'.(now()->year + 6)],
            'honors_rule' => ['nullable', 'string', 'max:300'], 'status' => ['nullable', Rule::in(['open', 'closed'])]])->validate();
        if ($c) { $c->update($d); return $c->refresh(); }
        $c = TalentCohort::create($d + ['invite_token' => Str::random(24), 'created_by' => $u->id, 'status' => 'open']);
        Audit::record('talent.cohort_created', $c);
        return $c;
    }

    public function rotateInvite(TalentCohort $c): TalentCohort { $c->update(['invite_token' => Str::random(24)]); return $c->refresh(); }

    public function template(): string
    {
        $path = storage_path('app/private/tmp/cohort-template-'.Str::random(8).'.xlsx');
        @mkdir(dirname($path), 0775, true);
        $w = new Writer(); $w->openToFile($path);
        $w->addRow(Row::fromValues(array_map(fn ($k, $c) => "{$k} — {$c[0]}", array_keys(self::COLUMNS), self::COLUMNS)));
        $w->addRow(Row::fromValues(array_column(self::COLUMNS, 1)));
        $w->close();
        return $path;
    }

    /** استيراد قائمة الدفعة: الكل أو لا شيء، مع تقرير الأخطاء لكل سطر. الرقم الجامعي فريد في المؤسسة (يُحدَّث إن وُجد) */
    public function import(TalentCohort $c, UploadedFile $file, bool $commit): array
    {
        $rows = $this->read($file);
        $errors = []; $clean = []; $seen = [];
        foreach ($rows as $line => $r) {
            $e = [];
            $no = trim((string) ($r['student_no'] ?? ''));
            if ($no === '' || mb_strlen($no) > 40) $e[] = L::t('الرقم الجامعي مطلوب', 'Student number is required');
            elseif (isset($seen[$no])) $e[] = L::t('رقم مكرر في الملف (السطر '.$seen[$no].')', 'Duplicate number in the file (row '.$seen[$no].')');
            if (mb_strlen(trim((string) ($r['name'] ?? ''))) < 3) $e[] = L::t('الاسم مطلوب', 'Name is required');
            if (trim((string) ($r['major'] ?? '')) === '') $e[] = L::t('التخصص مطلوب', 'Major is required');
            $deg = strtolower(trim((string) ($r['degree'] ?? '')));
            if (! in_array($deg, Passport::DEGREES, true)) $e[] = L::t('المؤهل غير معروف', 'Unknown degree');
            $year = trim((string) ($r['grad_year'] ?? ''));
            if ($year !== '' && (! ctype_digit($year) || (int) $year < 1970 || (int) $year > now()->year + 6)) $e[] = L::t('سنة التخرج غير صحيحة', 'Invalid graduation year');
            if ($e) { $errors[] = ['row' => $line, 'student_no' => $no, 'errors' => $e]; continue; }
            $seen[$no] = $line;
            $clean[] = ['student_no' => $no, 'name' => trim($r['name']), 'major' => trim($r['major']), 'degree' => $deg, 'grad_year' => $year !== '' ? (int) $year : $c->year,
                'grade' => trim((string) ($r['grade'] ?? '')) ?: null, 'honors' => in_array(strtolower(trim((string) ($r['honors'] ?? ''))), ['1', 'yes', 'نعم', 'true'], true)];
        }
        $existing = TalentCohortMember::whereIn('student_no', array_column($clean, 'student_no'))->pluck('talent_cohort_id', 'student_no');
        $out = ['rows' => count($rows), 'valid' => count($clean), 'new' => count(array_filter($clean, fn ($x) => ! isset($existing[$x['student_no']]))), 'errors' => $errors, 'imported' => false];
        if (! $commit || $errors || ! $clean) return $out;
        DB::transaction(function () use ($c, $clean) {
            foreach ($clean as $x) TalentCohortMember::updateOrCreate(['student_no' => $x['student_no']], $x + ['talent_cohort_id' => $c->id]);
        });
        Audit::record('talent.cohort_imported', $c, null, ['rows' => count($clean)]);
        return ['imported' => true] + $out;
    }

    private function read(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['xlsx', 'csv'], true)) throw ApiException::field('file', L::t('ارفع ملف Excel بصيغة xlsx أو csv.', 'Upload an Excel file (xlsx or csv).'), 'bad_file');
        $reader = $ext === 'csv' ? new CsvReader() : new XlsxReader();
        try { $reader->open($file->getRealPath()); } catch (\Throwable) { throw ApiException::field('file', L::t('تعذّرت قراءة الملف.', 'The file could not be read.'), 'bad_file'); }
        $keys = null; $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $i => $row) {
                $cells = array_map(fn ($v) => is_string($v) ? trim($v) : (is_scalar($v) ? (string) $v : ''), $row->toArray());
                if ($keys === null) {
                    $keys = array_map(fn ($h) => strtolower(trim(explode(' — ', (string) $h)[0])), $cells);
                    if (! in_array('student_no', $keys, true) || ! in_array('name', $keys, true)) { $reader->close(); throw ApiException::field('file', L::t('الملف لا يطابق القالب — نزّل القالب واملأه.', 'The file does not match the template — download the template and fill it.'), 'bad_template'); }
                    continue;
                }
                if (! array_filter($cells, fn ($v) => $v !== '')) continue;
                $r = []; foreach ($keys as $j => $k) if (isset(self::COLUMNS[$k])) $r[$k] = $cells[$j] ?? '';
                if (($r['student_no'] ?? '') === self::COLUMNS['student_no'][1]) continue;   // سطر المثال
                $rows[$i] = $r;
                if (count($rows) > self::MAX_ROWS) { $reader->close(); throw ApiException::field('file', L::t('الحد الأقصى '.self::MAX_ROWS.' سطر.', 'At most '.self::MAX_ROWS.' rows.'), 'too_many_rows'); }
            }
            break;
        }
        $reader->close();
        return $rows;
    }

    /** ترشيح الأوائل: تحديد الأعضاء + المعيار المعلن + توقيع المسؤول باسمه؛ يُطبَّق على التوثيقات المؤكدة */
    public function honors(TalentCohort $c, User $u, array $in): TalentCohort
    {
        $d = Validator::make($in, ['member_ids' => ['present', 'array'], 'member_ids.*' => ['integer'], 'rule' => ['required', 'string', 'min:10', 'max:300'], 'signed_name' => ['required', 'string', 'min:3', 'max:120']],
            ['rule.required' => L::t('اكتب المعيار المعلن للترشيح (مثلاً: أعلى 10% بالمعدل التراكمي).', 'Write the published criterion (e.g. top 10% by GPA).')])->validate();
        DB::transaction(function () use ($c, $u, $d) {
            $c->members()->update(['honors' => false]);
            $c->members()->whereIn('id', $d['member_ids'])->update(['honors' => true]);
            $c->update(['honors_rule' => trim($d['rule']), 'honors_signed_name' => trim($d['signed_name']), 'honors_signed_by' => $u->id, 'honors_signed_at' => now()]);
            // التوثيقات المؤكدة لأعضاء الدفعة تأخذ حالة «الأوائل» الجديدة
            $ids = $c->members()->pluck('honors', 'id');
            foreach (TalentVerification::whereIn('talent_cohort_member_id', $ids->keys())->where('status', 'verified')->get() as $v) $v->update(['honors' => (bool) $ids[$v->talent_cohort_member_id]]);
        });
        Audit::record('talent.honors_signed', $c, null, ['count' => count($d['member_ids']), 'signed' => $d['signed_name']]);
        return $c->refresh();
    }

    public function decide(TalentVerification $v, User $u, string $decision, ?string $note): TalentVerification
    {
        if (! in_array($decision, ['verified', 'rejected', 'revoked'], true)) throw new ApiException(L::t('قرار غير معروف.', 'Unknown decision.'), 'decision', 422);
        if ($decision === 'revoked' ? $v->status !== 'verified' : $v->status !== 'pending') throw new ApiException(L::t('حالة الطلب لا تسمح بهذا الإجراء.', 'The request state does not allow this.'), 'state', 409);
        if ($decision !== 'verified' && mb_strlen(trim((string) $note)) < 10) throw ApiException::field('note', L::t('اكتب السبب (10 أحرف على الأقل) — يصل لصاحب الملف.', 'Write the reason (at least 10 characters) — it is sent to the person.'), 'reason_required');
        $member = $v->member;
        $honors = $decision === 'verified' && $member && $member->honors && $member->cohort?->honors_signed_at;
        $v->update(['status' => $decision, 'note' => trim((string) $note) ?: null, 'decided_by' => $u->id, 'decided_at' => now(), 'honors' => (bool) $honors]);
        Audit::record('talent.verification_'.$decision, $v, null, ['profile' => $v->talent_profile_id, 'note' => $v->note]);
        $p = TalentProfile::with('user')->find($v->talent_profile_id);
        $inst = \App\Models\Company::find($v->company_id);
        $msg = ['verified' => ["وثّقت {$inst->name_ar} مؤهلك «{$v->entry['major']}» — تظهر شارة «موثّق من المعهد» في ملفك", "{$inst->name_en} verified your qualification «{$v->entry['major']}»"],
            'rejected' => ["لم تؤكد {$inst->name_ar} مؤهلك «{$v->entry['major']}»: {$v->note}", "{$inst->name_en} could not confirm «{$v->entry['major']}»: {$v->note}"],
            'revoked' => ["سحبت {$inst->name_ar} توثيق مؤهلك «{$v->entry['major']}»: {$v->note}", "{$inst->name_en} withdrew the verification of «{$v->entry['major']}»: {$v->note}"]][$decision];
        if ($p) {
            Tenant::run(null, fn () => Notify::user($p->user_id, $msg[0], $msg[1], 'talent'));
            $p->user?->notify(new TalentMail('توثيق المؤهل · Qualification verification', ['title' => 'توثيق مؤهلك', 'body' => $msg[0]], ['title' => 'Your qualification', 'body' => $msg[1]]));
        }
        return $v->refresh();
    }

    /** اعتماد جماعي: الطلبات المعلقة المطابقة للقائمة المستوردة (الرقم الجامعي + الاسم) */
    public function verifyMatched(User $u): int
    {
        $n = 0;
        foreach (TalentVerification::with('member.cohort')->where('status', 'pending')->whereNotNull('talent_cohort_member_id')->get() as $v) {
            if (! self::nameMatches($v->member?->name, TalentProfile::whereKey($v->talent_profile_id)->value('name'))) continue;
            $this->decide($v, $u, 'verified', null); $n++;
        }
        return $n;
    }

    public function stats(): array
    {
        $cohorts = TalentCohort::withCount(['members', 'members as claimed_count' => fn ($q) => $q->whereNotNull('talent_profile_id')])->orderByDesc('year')->get();
        $verified = TalentVerification::where('status', 'verified')->pluck('talent_profile_id')->unique();
        $published = TalentProfile::whereIn('id', $verified)->where('status', 'published')->count();
        $intros = \App\Models\TalentIntro::allCompanies()->whereIn('talent_profile_id', $verified);
        return ['members' => (int) $cohorts->sum('members_count'), 'claimed' => (int) $cohorts->sum('claimed_count'), 'verified' => $verified->count(), 'published' => $published,
            'pending' => TalentVerification::where('status', 'pending')->count(), 'intros' => (clone $intros)->count(), 'accepted' => (clone $intros)->where('status', 'accepted')->count()];
    }

    // ─── جهة صاحب الملف (بلا Tenant) ───

    /** المؤسسات المعتمدة للاختيار عند طلب التوثيق */
    public static function directory(): array
    {
        return TalentInstitution::with('company')->where('active', true)->get()->filter(fn ($i) => $i->company?->status === 'active')
            ->map(fn ($i) => ['id' => $i->company_id, 'name' => ['ar' => $i->company->name_ar, 'en' => $i->company->name_en], 'kind' => $i->kind])->sortBy('name.ar')->values()->all();
    }

    public static function cohortByToken(string $token): ?TalentCohort
    {
        return TalentCohort::allCompanies()->where('invite_token', $token)->where('status', 'open')->first();
    }

    /** طلب توثيق مؤهل: الموافقة على مشاركة المؤهل والاسم والرقم الجامعي مع المؤسسة ضمنية في الطلب */
    public function request(TalentProfile $p, array $in): TalentVerification
    {
        $d = Validator::make($in, ['institution_id' => ['required', 'integer'], 'index' => ['required', 'integer', 'min:0'], 'student_no' => ['required', 'string', 'max:40'], 'cohort' => ['nullable', 'string', 'max:40']])->validate();
        $inst = TalentInstitution::with('company')->where('company_id', $d['institution_id'])->where('active', true)->first();
        if (! $inst || $inst->company?->status !== 'active') throw ApiException::field('institution_id', L::t('اختر مؤسسة تعليمية من القائمة.', 'Choose an institution from the list.'), 'institution');
        $e = ($p->education ?? [])[$d['index']] ?? null;
        if (! $e) throw ApiException::field('index', L::t('اختر مؤهلاً من ملفك.', 'Choose a qualification from your profile.'), 'entry');
        $entry = ['degree' => $e['degree'], 'institution' => $e['institution'], 'major' => $e['major'], 'year' => $e['year'] ?? null];
        return Tenant::run($inst->company_id, function () use ($p, $d, $entry, $inst) {
            if (TalentVerification::where('talent_profile_id', $p->id)->where('status', 'pending')->exists()) throw new ApiException(L::t('لديك طلب توثيق قيد المراجعة لدى هذه المؤسسة.', 'You already have a pending request with this institution.'), 'verification_pending', 409);
            if (collect(self::badges($p))->contains(fn ($b) => $b['institution_id'] === $inst->company_id && self::same($b['entry'], $entry))) throw new ApiException(L::t('هذا المؤهل موثّق مسبقاً.', 'This qualification is already verified.'), 'already_verified', 409);
            $no = trim($d['student_no']);
            $member = TalentCohortMember::where('student_no', $no)->first();
            if (! empty($d['cohort']) && ($c = self::cohortByToken($d['cohort'])) && $c->company_id !== $inst->company_id) $member = null;
            if ($member && ! $member->talent_profile_id) $member->update(['talent_profile_id' => $p->id, 'claimed_at' => now()]);
            elseif ($member && $member->talent_profile_id !== $p->id) $member = null;   // رقم مُطالب به من ملف آخر — مراجعة يدوية
            $v = TalentVerification::create(['talent_profile_id' => $p->id, 'entry' => $entry, 'student_no' => $no, 'talent_cohort_member_id' => $member?->id, 'status' => 'pending']);
            Audit::record('talent.verification_requested', $v, null, ['profile' => $p->id, 'matched' => (bool) $member]);
            Notify::hr("طلب توثيق مؤهل جديد من {$p->name} (رقم {$no})".($member ? ' — مطابق للقائمة المستوردة' : ''), "New verification request from ".($p->name_en ?: $p->name)." (no. {$no})", 'institute');
            return $v;
        });
    }

    public function cancel(TalentProfile $p, int $id): void
    {
        $v = TalentVerification::allCompanies()->where('talent_profile_id', $p->id)->where('status', 'pending')->findOrFail($id);
        $v->update(['status' => 'cancelled']);
    }

    /** الشارات السارية: توثيق مؤكد لمؤهل ما زال في الملف بالبيانات نفسها (تعديل المؤهل يُسقط الشارة) */
    /** @var array<int, \Illuminate\Support\Collection>|null تحميل مسبق لقوائم البحث (استعلام واحد لكل الملفات) */
    private static ?array $pre = null;

    public static function preload(?array $profileIds): void
    {
        if ($profileIds === null) { self::$pre = null; return; }
        self::$pre = TalentVerification::allCompanies()->whereIn('talent_profile_id', $profileIds ?: [0])->where('status', 'verified')->get()->groupBy('talent_profile_id')->all();
    }

    public static function badges(TalentProfile $p): array
    {
        $rows = self::$pre !== null ? collect(self::$pre[$p->id] ?? []) : TalentVerification::allCompanies()->where('talent_profile_id', $p->id)->where('status', 'verified')->get();
        if ($rows->isEmpty()) return [];
        $names = \App\Models\Company::whereIn('id', $rows->pluck('company_id'))->get(['id', 'name_ar', 'name_en'])->keyBy('id');
        $out = [];
        foreach ($p->education ?? [] as $i => $e) {
            $v = $rows->first(fn ($r) => self::same($r->entry, $e));
            if ($v) $out[] = ['index' => $i, 'level' => 'V2', 'institution_id' => $v->company_id, 'institution' => ['ar' => $names[$v->company_id]->name_ar ?? '', 'en' => $names[$v->company_id]->name_en ?? ''],
                'honors' => (bool) $v->honors, 'at' => $v->decided_at?->toIso8601String(), 'entry' => $v->entry];
        }
        return $out;
    }

    public static function same(array $a, array $b): bool
    {
        $n = fn ($x) => Text::norm((string) $x);
        return ($a['degree'] ?? null) === ($b['degree'] ?? null) && $n($a['major'] ?? '') === $n($b['major'] ?? '') && $n($a['institution'] ?? '') === $n($b['institution'] ?? '') && (int) ($a['year'] ?? 0) === (int) ($b['year'] ?? 0);
    }

    public static function nameMatches(?string $a, ?string $b): bool
    {
        if (! $a || ! $b) return false;
        $ta = array_slice(Text::terms($a), 0, 2); $tb = Text::terms($b);
        return $ta && count(array_intersect($ta, $tb)) === count($ta);
    }

    public static function mine(TalentProfile $p): array
    {
        $rows = TalentVerification::allCompanies()->where('talent_profile_id', $p->id)->whereIn('status', ['pending', 'rejected', 'verified', 'revoked'])->latest('id')->limit(20)->get();
        $names = \App\Models\Company::whereIn('id', $rows->pluck('company_id'))->get(['id', 'name_ar', 'name_en'])->keyBy('id');
        return $rows->map(fn ($v) => ['id' => $v->id, 'status' => $v->status, 'entry' => $v->entry, 'student_no' => $v->student_no, 'note' => $v->note, 'honors' => $v->honors,
            'institution' => ['ar' => $names[$v->company_id]->name_ar ?? '', 'en' => $names[$v->company_id]->name_en ?? ''], 'created_at' => $v->created_at?->toIso8601String()])->all();
    }

    public static function requestRow(TalentVerification $v): array
    {
        $p = $v->profile; $m = $v->member;
        return ['id' => $v->id, 'status' => $v->status, 'entry' => $v->entry, 'student_no' => $v->student_no, 'note' => $v->note, 'honors' => $v->honors,
            'name' => $p?->name, 'name_en' => $p?->name_en, 'created_at' => $v->created_at?->toIso8601String(), 'decided_at' => $v->decided_at?->toIso8601String(),
            'member' => $m ? ['id' => $m->id, 'name' => $m->name, 'major' => $m->major, 'degree' => $m->degree, 'grad_year' => $m->grad_year, 'grade' => $m->grade, 'honors' => $m->honors,
                'cohort' => $m->cohort?->name, 'name_match' => self::nameMatches($m->name, $p?->name)] : null];
    }

    public static function cohortRow(TalentCohort $c, bool $members = false): array
    {
        $out = ['id' => $c->id, 'name' => $c->name, 'program' => $c->program, 'year' => $c->year, 'status' => $c->status, 'invite_url' => rtrim(config('app.frontend_url'), '/').'/talent/join?cohort='.$c->invite_token,
            'honors_rule' => $c->honors_rule, 'honors_signed_name' => $c->honors_signed_name, 'honors_signed_at' => $c->honors_signed_at?->toIso8601String(),
            'members_count' => $c->members_count ?? null, 'claimed_count' => $c->claimed_count ?? null];
        if ($members) {
            $ver = TalentVerification::whereIn('talent_cohort_member_id', $c->members->pluck('id'))->get()->groupBy('talent_cohort_member_id');
            $out['members'] = $c->members->sortBy('name')->map(fn ($m) => ['id' => $m->id, 'student_no' => $m->student_no, 'name' => $m->name, 'major' => $m->major, 'degree' => $m->degree,
                'grad_year' => $m->grad_year, 'grade' => $m->grade, 'honors' => $m->honors, 'claimed' => (bool) $m->talent_profile_id,
                'verification' => optional(($ver[$m->id] ?? collect())->sortByDesc('id')->first())->status])->values()->all();
        }
        return $out;
    }
}
