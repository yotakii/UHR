<?php

namespace App\Services\Talent;

use App\Exceptions\ApiException;
use App\Models\Candidate;
use App\Models\Company;
use App\Models\JobOpening;
use App\Models\TalentBlock;
use App\Models\TalentIntro;
use App\Models\TalentLedger;
use App\Models\TalentProfile;
use App\Models\User;
use App\Notifications\TalentMail;
use App\Services\Recruitment\MatchBands;
use App\Services\Recruitment\MatchScore;
use App\Support\Audit;
use App\Support\Counters;
use App\Support\L;
use App\Support\Notify;
use App\Support\Perm;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * طلب التعارف (العرض المعكوس، 29b): الجهة ترسل لصاحب ملف مجهول طلباً لوظيفة لديها بنطاق راتب إلزامي؛
 * صاحب الملف يقبل (فتنكشف هويته لتلك الجهة وحدها ويُنشأ ملف متقدم لديها) أو يعتذر برمز سبب أو يحظر الجهة.
 * كل حدث يُقيَّد في سجل التعارف الإلحاقي بسلسلة Hash (دليل الإحالة لعمولات 29d).
 */
class Intros
{
    public const CONTRACTS = ['full_time', 'part_time', 'seasonal', 'internship', 'remote'];
    public const DECLINE = ['salary' => ['الراتب غير مناسب', 'Salary does not fit'], 'location' => ['المكان غير مناسب', 'Location does not fit'],
        'role' => ['الدور لا يناسبني', 'The role is not for me'], 'not_looking' => ['لا أبحث عن عمل حالياً', 'Not looking right now'], 'other' => ['سبب آخر', 'Other reason']];

    public function send(User $u, array $in): TalentIntro
    {
        if (! Perm::can($u, 'talent', 'create')) throw new ApiException(L::t('لا تملك إرسال طلبات تعارف.', 'You cannot send introduction requests.'), 'forbidden', 403);
        $cfg = Passport::cfg()['intro'];
        $d = Validator::make($in, [
            'profile_id' => ['required', 'integer'], 'job_id' => ['required', 'integer'], 'contract' => ['required', Rule::in(self::CONTRACTS)],
            'salary_min' => ['required', 'numeric', 'min:1'], 'salary_max' => ['required', 'numeric', 'gte:salary_min'], 'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'start_on' => ['nullable', 'date', 'after_or_equal:today'], 'message' => ['required', 'string', 'min:20', 'max:2000'],
        ], ['salary_min.required' => L::t('نطاق الراتب إلزامي في طلب التعارف.', 'A salary range is required.'), 'salary_max.gte' => L::t('الحد الأعلى أقل من الأدنى.', 'The maximum is below the minimum.'),
            'message.min' => L::t('اكتب رسالة واضحة عن الدور (20 حرفاً على الأقل).', 'Write a clear message about the role (at least 20 characters).')])->validate();
        // لا وسائل تواصل قبل القبول: الهوية وبيانات التواصل تنكشف للجهة عبر المنصة عند القبول فقط (حماية رسم التوظيف)
        if ($cfg['block_contacts'] && ($kinds = \App\Support\ContactGuard::find($d['message']))) {
            Audit::record('talent.contact_blocked', null, null, ['where' => 'intro_message', 'kinds' => $kinds, 'profile' => (int) $d['profile_id']]);
            \App\Support\ContactGuard::check($d['message'], 'message', 'employer');
        }
        $ratio = (float) $cfg['salary_ratio'];
        if ($ratio > 0 && $d['salary_max'] > $d['salary_min'] * $ratio) throw ApiException::field('salary_max', L::t("نطاق الراتب واسع جداً: الحد الأعلى لا يتجاوز {$ratio}× الحد الأدنى.", "The range is too wide: the maximum may not exceed {$ratio}× the minimum."), 'salary_range');
        $p = Discovery::visible()->find($d['profile_id']);
        if (! $p) throw new ApiException(L::t('هذا الملف غير متاح.', 'This profile is not available.'), 'not_available', 404);
        $job = JobOpening::with('location')->where('status', 'open')->find($d['job_id']);
        if (! $job) throw ApiException::field('job_id', L::t('اختر وظيفة مفتوحة لدى جهتك.', 'Choose an open position in your organisation.'), 'job');
        if (TalentIntro::where('talent_profile_id', $p->id)->whereIn('status', TalentIntro::OPEN)->exists()) throw new ApiException(L::t('لدى جهتك طلب مفتوح لهذا الملف — انتظر الرد أو اسحبه.', 'Your organisation already has an open request for this profile — wait for the reply or withdraw it.'), 'intro_open', 409);
        if (TalentIntro::where('talent_profile_id', $p->id)->where('status', 'accepted')->exists()) throw new ApiException(L::t('قبل صاحب هذا الملف تعارفاً سابقاً مع جهتك — تابعه من ملف المتقدم.', 'This person already accepted an introduction with your organisation — continue from the applicant file.'), 'intro_accepted', 409);
        $days = (int) $cfg['block_days'];
        if ($days > 0 && TalentIntro::where('talent_profile_id', $p->id)->where('status', 'declined')->where('responded_at', '>', now()->subDays($days))->exists()) {
            throw new ApiException(L::t("اعتذر صاحب الملف عن طلب سابق من جهتك — لا يمكن إرسال طلب جديد قبل {$days} يوماً من الاعتذار.", "The person declined an earlier request — a new one is possible {$days} days after the decline."), 'intro_blocked', 409);
        }
        $limit = (int) $cfg['daily_intros'];
        if (TalentIntro::where('created_at', '>=', now()->startOfDay())->count() >= $limit) throw new ApiException(L::t("بلغت جهتك حد طلبات التعارف اليومي ({$limit}).", "Your organisation reached today's request limit ({$limit})."), 'intro_limit', 429);
        $snap = Discovery::card($p, true);
        return DB::transaction(function () use ($u, $d, $p, $job, $snap, $cfg) {
            $i = TalentIntro::create(['ref' => 'TMP-'.bin2hex(random_bytes(8)), 'talent_profile_id' => $p->id, 'job_opening_id' => $job->id, 'sent_by' => $u->id, 'contract' => $d['contract'],
                'governorate' => $job->location?->governorate, 'salary_min' => $d['salary_min'], 'salary_max' => $d['salary_max'], 'currency' => $d['currency'],
                'start_on' => $d['start_on'] ?? null, 'message' => trim($d['message']), 'status' => 'sent', 'expires_at' => now()->addDays((int) $cfg['expire_days']),
                'snapshot' => $snap, 'snapshot_hash' => hash('sha256', json_encode($snap, JSON_UNESCAPED_UNICODE))]);
            $i->update(['ref' => sprintf('INT-%d-%05d', now()->year, $i->id)]);   // رقم فريد من المعرّف (بلا قفل عدّاد)
            self::ledger($i, 'sent', $u->id, ['job' => $job->code, 'salary' => [$i->salary_min, $i->salary_max, $i->currency], 'snapshot_hash' => $i->snapshot_hash]);
            $co = Company::find(Tenant::id());
            $until = $i->expires_at->toDateString();
            Notify::user($p->user_id, "طلب تعارف جديد من {$co->name_ar} لوظيفة {$job->title_ar} — الرد قبل {$until}", "New introduction request from {$co->name_en} for {$job->title_en} — reply by {$until}", "talent-intro:{$i->id}");
            $p->user?->notify(new TalentMail('طلب تعارف جديد · New introduction request',
                ['title' => "طلب تعارف من {$co->name_ar}", 'body' => "ترغب {$co->name_ar} في التعارف معك لوظيفة «{$job->title_ar}» بنطاق راتب {$i->salary_min}–{$i->salary_max} {$i->currency}. هويتك لا تنكشف إلا إذا قبلت. الرد قبل {$until}."],
                ['title' => "Introduction request from {$co->name_en}", 'body' => "{$co->name_en} would like to meet you for «{$job->title_en}», salary {$i->salary_min}–{$i->salary_max} {$i->currency}. Your identity stays hidden unless you accept. Reply by {$until}."],
                '/my/passport?tab=intros'));
            Audit::record('talent.intro_sent', $i, null, ['profile' => $p->id, 'job' => $job->code]);
            return $i;
        });
    }

    public function withdraw(User $u, TalentIntro $i): TalentIntro
    {
        if (! in_array($i->status, TalentIntro::OPEN, true)) throw new ApiException(L::t('لا يمكن سحب طلب تمت الإجابة عنه.', 'An answered request cannot be withdrawn.'), 'intro_state', 409);
        $i->update(['status' => 'withdrawn']);
        self::ledger($i, 'withdrawn', $u->id, []);
        return $i->refresh();
    }

    /** صندوق صاحب الملف: الطلبات المرسلة تصبح «مشاهَدة» عند فتح الصندوق */
    public function inbox(TalentProfile $p): array
    {
        $rows = TalentIntro::allCompanies()->with(['jobOpening' => fn ($q) => $q->withoutGlobalScopes(), 'company'])
            ->where('talent_profile_id', $p->id)->latest('id')->limit(50)->get();
        foreach ($rows->where('status', 'sent') as $i) {
            $i->update(['status' => 'viewed', 'viewed_at' => now()]);
            self::ledger($i, 'viewed', $p->user_id, []);
        }
        $blocked = TalentBlock::where('talent_profile_id', $p->id)->with('company')->get();
        return ['intros' => $rows->map(fn ($i) => self::row($i, true))->values()->all(),
            'blocked' => $blocked->map(fn ($b) => ['id' => $b->company_id, 'name' => ['ar' => $b->company?->name_ar, 'en' => $b->company?->name_en]])->values()->all(),
            'decline_codes' => collect(self::DECLINE)->map(fn ($v, $k) => ['key' => $k, 'ar' => $v[0], 'en' => $v[1]])->values()->all()];
    }

    /** القبول: يتطلب الجنس (لنماذج الشركة فقط) والجوال، فتُنشأ صفحة المتقدم لدى الجهة وتنكشف الهوية لها وحدها */
    public function accept(TalentProfile $p, TalentIntro $i, array $in): TalentIntro
    {
        $d = Validator::make($in, ['gender' => ['required', Rule::in(['M', 'F'])], 'phone' => ['required', 'string', 'regex:/^[+0-9 ()-]{7,30}$/']],
            ['gender.required' => L::t('اختر الجنس — يُستخدم في نماذج الجهة الرسمية فقط.', 'Choose your gender — used only in the organisation’s official forms.')])->validate();
        $this->open($i);
        if (! empty($d['phone']) && $d['phone'] !== $p->phone) $p->update(['phone' => trim($d['phone'])]);
        return Tenant::run($i->company_id, function () use ($p, $i, $d) {
            return DB::transaction(function () use ($p, $i, $d) {
                $job = JobOpening::with('location')->findOrFail($i->job_opening_id);
                $u = $p->user;
                $cand = Candidate::where('user_id', $u->id)->whereNotIn('stage', ['rejected', 'hired'])->latest('id')->first();
                if (! $cand) {
                    $cand = Candidate::create(self::candidateAttrs($p, $job, $d['gender'], $i) + ['ref' => Counters::candidateRef()]);
                    $m = MatchScore::total($cand, $job);
                    $cand->update(['match_score' => $m, 'match_band' => MatchBands::of($m)]);
                    $cand->log("تعارف مقبول عبر UHR TALENT ({$i->ref}) — بنطاق راتب {$i->salary_min}–{$i->salary_max} {$i->currency}", "Introduction accepted via UHR TALENT ({$i->ref})", 'ok');
                } else {
                    $cand->log("قبل طلب تعارف عبر UHR TALENT ({$i->ref}) لوظيفة {$job->title_ar}", "Accepted a UHR TALENT introduction ({$i->ref}) for {$job->title_en}", 'info');
                }
                $i->update(['status' => 'accepted', 'responded_at' => now(), 'candidate_id' => $cand->id]);
                self::ledger($i, 'accepted', $u->id, ['candidate' => $cand->ref]);
                Notify::hr("قبل {$p->name} طلب التعارف ({$i->ref}) لوظيفة {$job->title_ar} — ملفه الآن في لوحة المتقدمين", ($p->name_en ?: $p->name)." accepted introduction {$i->ref} for {$job->title_en}", "cand:{$cand->id}");
                if ($i->sent_by) Notify::user($i->sent_by, "قبل {$p->name} طلب التعارف لوظيفة {$job->title_ar}", ($p->name_en ?: $p->name)." accepted your introduction for {$job->title_en}", "cand:{$cand->id}");
                return $i->refresh();
            });
        });
    }

    public function decline(TalentProfile $p, TalentIntro $i, array $in): TalentIntro
    {
        $d = Validator::make($in, ['code' => ['required', Rule::in(array_keys(self::DECLINE))], 'note' => ['required_if:code,other', 'nullable', 'string', 'max:500']])->validate();
        Passport::guard($d['note'] ?? null, 'note');   // ملاحظة الاعتذار تصل للجهة
        $this->open($i);
        $i->update(['status' => 'declined', 'decline_code' => $d['code'], 'decline_note' => trim((string) ($d['note'] ?? '')) ?: null, 'responded_at' => now()]);
        self::ledger($i, 'declined', $p->user_id, ['code' => $d['code']]);
        $why = self::DECLINE[$d['code']];
        if ($i->sent_by) Tenant::run($i->company_id, fn () => Notify::user($i->sent_by, "اعتذر صاحب الملف {$i->snapshot['alias']} عن طلب التعارف ({$i->ref}): {$why[0]}", "Profile {$i->snapshot['alias']} declined introduction {$i->ref}: {$why[1]}", 'talent'));
        return $i->refresh();
    }

    /** حظر جهة: لا ترى الملف ولا ترسل طلبات، وتُغلق طلباتها المفتوحة */
    public function block(TalentProfile $p, int $companyId, bool $on): void
    {
        if (! $on) { TalentBlock::where('talent_profile_id', $p->id)->where('company_id', $companyId)->delete(); return; }
        if (! TalentIntro::allCompanies()->where('talent_profile_id', $p->id)->where('company_id', $companyId)->exists()) throw new ApiException(L::t('لا يمكن حظر جهة لم تتواصل معك.', 'You can only block an organisation that contacted you.'), 'not_contacted', 422);
        TalentBlock::firstOrCreate(['talent_profile_id' => $p->id, 'company_id' => $companyId]);
        foreach (TalentIntro::allCompanies()->where('talent_profile_id', $p->id)->where('company_id', $companyId)->whereIn('status', TalentIntro::OPEN)->get() as $i) {
            $i->update(['status' => 'declined', 'decline_code' => 'blocked', 'responded_at' => now()]);
            self::ledger($i, 'declined', $p->user_id, ['code' => 'blocked']);
        }
        Audit::record('talent.blocked', $p, null, ['company' => $companyId]);
    }

    /** انتهاء المهلة دون رد + تذكير قبلها مرة واحدة (أمر talent:sweep) */
    public function sweep(): array
    {
        $cfg = Passport::cfg()['intro'];
        $exp = 0; $rem = 0;
        foreach (TalentIntro::allCompanies()->with('profile')->whereIn('status', TalentIntro::OPEN)->where('expires_at', '<', now())->get() as $i) {
            $i->update(['status' => 'expired']);
            self::ledger($i, 'expired', null, []);
            if ($i->sent_by) Tenant::run($i->company_id, fn () => Notify::user($i->sent_by, "انتهت مهلة طلب التعارف {$i->ref} دون رد", "Introduction {$i->ref} expired without a reply", 'talent'));
            $exp++;
        }
        $h = (int) $cfg['remind_hours'];
        if ($h > 0) foreach (TalentIntro::allCompanies()->with('profile')->whereIn('status', TalentIntro::OPEN)->whereNull('reminded_at')->where('expires_at', '<=', now()->addHours($h))->get() as $i) {
            if ($i->profile) Notify::user($i->profile->user_id, "تذكير: طلب تعارف ينتظر ردك قبل {$i->expires_at->toDateString()}", "Reminder: an introduction request awaits your reply before {$i->expires_at->toDateString()}", "talent-intro:{$i->id}");
            $i->update(['reminded_at' => now()]);
            $rem++;
        }
        return ['expired' => $exp, 'reminded' => $rem];
    }

    private function open(TalentIntro $i): void
    {
        if (! in_array($i->status, TalentIntro::OPEN, true)) throw new ApiException(L::t('هذا الطلب لم يعد مفتوحاً.', 'This request is no longer open.'), 'intro_state', 409);
        if ($i->expires_at->isPast()) throw new ApiException(L::t('انتهت مهلة الرد على هذا الطلب.', 'The reply period for this request has ended.'), 'intro_expired', 409);
    }

    /** قيد إلحاقي في سجل التعارف: hash = sha256(prev | event | payload_hash | at) */
    public static function ledger(TalentIntro $i, string $event, ?int $actor, array $payload): TalentLedger
    {
        return DB::transaction(function () use ($i, $event, $actor, $payload) {
            $prev = TalentLedger::lockForUpdate()->latest('id')->value('hash');
            $at = now();
            $ph = self::payloadHash($event, ['intro' => $i->ref] + $payload);
            return TalentLedger::create(['talent_intro_id' => $i->id, 'company_id' => $i->company_id, 'talent_profile_id' => $i->talent_profile_id, 'event' => $event, 'actor_id' => $actor,
                'payload' => ['intro' => $i->ref] + $payload, 'payload_hash' => $ph, 'prev_hash' => $prev, 'hash' => hash('sha256', ($prev ?? '').'|'.$event.'|'.$ph.'|'.$at->toIso8601String()), 'at' => $at]);
        });
    }

    /** Hash ثابت للمحتوى: المفاتيح مرتّبة (jsonb لا يحفظ ترتيبها) */
    private static function payloadHash(string $event, array $payload): string
    {
        // المفاتيح مرتّبة والأرقام نصوص (250.0 و 250 سواء بعد القراءة من jsonb)
        $canon = function ($v) use (&$canon) { if (is_int($v) || is_float($v)) return (string) $v; if (! is_array($v)) return $v; if (! array_is_list($v)) ksort($v); return array_map($canon, $v); };
        return hash('sha256', $event.'|'.json_encode($canon($payload), JSON_UNESCAPED_UNICODE));
    }

    /** فحص سلامة السلسلة: أول قيد لا يطابق = مكان العبث */
    public static function verifyLedger(): array
    {
        $prev = null; $n = 0;
        foreach (TalentLedger::orderBy('id')->cursor() as $r) {
            $ph = self::payloadHash($r->event, $r->payload);
            $ok = $r->prev_hash === $prev && $r->payload_hash === $ph && $r->hash === hash('sha256', ($prev ?? '').'|'.$r->event.'|'.$ph.'|'.$r->at->toIso8601String());
            if (! $ok) return ['ok' => false, 'count' => $n, 'broken_at' => $r->id];
            $prev = $r->hash; $n++;
        }
        return ['ok' => true, 'count' => $n, 'broken_at' => null];
    }

    private static function candidateAttrs(TalentProfile $p, JobOpening $job, string $gender, TalentIntro $i): array
    {
        $map = ['secondary' => 0, 'diploma' => 1, 'other' => 1, 'bachelor' => 2, 'master' => 3, 'phd' => 4];
        $edu = collect($p->education ?? [])->sortByDesc(fn ($e) => $map[$e['degree']] ?? 0)->values();
        $top = $edu->first();
        $en = collect($p->languages ?? [])->first(fn ($l) => in_array(mb_strtolower($l['lang']), ['english', 'الإنكليزية', 'الانكليزية', 'الإنجليزية', 'الانجليزية'], true));
        $years = intdiv(array_sum(array_map(fn ($e) => $e['type'] === 'work' ? Discovery::months($e) : 0, $p->experience ?? [])), 12);
        return ['job_opening_id' => $job->id, 'stage' => 'screening', 'stage_at' => now()->toDateString(), 'user_id' => $p->user_id,
            'name' => $p->name, 'name_en' => $p->name_en, 'gender' => $gender, 'email' => $p->user->email, 'mobile' => $p->phone, 'linkedin' => $p->linkedin,
            'education' => $edu->map(fn ($e) => ['phase' => MatchScore::DEGREES[$map[$e['degree']] ?? 1]['ar'], 'institute' => $e['institution'], 'major' => $e['major'], 'year' => (string) ($e['year'] ?? ''), 'grade' => Passport::gradeText($e['grade'] ?? null)])->all(),
            'experience' => array_map(fn ($e) => ['company' => $e['org'], 'position' => $e['role'], 'from' => substr((string) ($e['from'] ?? ''), 0, 4), 'to' => $e['current'] ? '' : substr((string) ($e['to'] ?? ''), 0, 4), 'tasks' => (string) ($e['description'] ?? ''), 'reason' => ''], $p->experience ?? []),
            'refs' => [], 'english' => $en ? ['native' => 'excellent', 'fluent' => 'excellent', 'good' => 'good', 'basic' => 'fair'][$en['level']] : 'weak', 'arabic' => 'native',
            'shifts' => false, 'travel' => false, 'public_sector' => false, 'conviction' => false,
            'salary' => (float) ($p->preferences['salary'] ?? $i->salary_min), 'availability' => $p->preferences['available_from'] ?? null, 'source' => 'talent',
            'years_exp' => $years, 'degree_level' => $top ? ($map[$top['degree']] ?? 1) : 0, 'match_score' => 0, 'consent_at' => now(), 'keep_cv' => false, 'cv_file_id' => null];
    }

    public static function row(TalentIntro $i, bool $forCandidate): array
    {
        $j = $i->jobOpening;
        $out = ['id' => $i->id, 'ref' => $i->ref, 'status' => $i->status, 'contract' => $i->contract, 'salary_min' => $i->salary_min, 'salary_max' => $i->salary_max, 'currency' => $i->currency,
            'governorate' => ($g = \App\Services\Codes\CodeCatalog::GOVERNORATES[$i->governorate] ?? null) ? ['ar' => $g[0], 'en' => $g[1]] : null,
            'start_on' => $i->start_on?->toDateString(), 'message' => $i->message, 'expires_at' => $i->expires_at?->toIso8601String(), 'viewed_at' => $i->viewed_at?->toIso8601String(),
            'responded_at' => $i->responded_at?->toIso8601String(), 'decline_code' => $i->decline_code, 'created_at' => $i->created_at?->toIso8601String(),
            'job' => $j ? ['id' => $j->id, 'code' => $j->code, 'title' => ['ar' => $j->title_ar, 'en' => $j->title_en]] : null];
        if ($forCandidate) {
            $c = $i->company;
            $out += ['company' => $c ? ['id' => $c->id] + $c->card() : null, 'note' => null];
        } else {
            $out += ['alias' => $i->snapshot['alias'] ?? null, 'headline' => $i->snapshot['headline'] ?? null, 'profile_id' => $i->talent_profile_id,
                'candidate_id' => $i->status === 'accepted' ? $i->candidate_id : null, 'name' => $i->status === 'accepted' ? $i->candidate?->name : null,
                'decline_note' => $i->decline_note, 'sender' => $i->sender?->displayName('ar')];
        }
        return $out;
    }
}
