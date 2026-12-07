<?php

namespace App\Services\Talent;

use App\Exceptions\ApiException;
use App\Models\JobOpening;
use App\Models\TalentBlock;
use App\Models\TalentProfile;
use App\Models\TalentShortlist;
use App\Models\TalentView;
use App\Models\User;
use App\Services\Assistant\Text;
use App\Services\Codes\CodeCatalog;
use App\Support\L;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;

/**
 * «اكتشاف المواهب» لجهة التوظيف (29b): الملفات المنشورة بموافقة العرض، مجهولة الهوية (T1) — لا اسم ولا صورة ولا تواصل ولا جهة عمل
 * ولا عمر ولا راتب متوقع. المميّزون أولاً بشارة معلنة، والملاءمة لوظيفة الجهة مفسّرة ولا تتأثر بالاشتراك.
 */
class Discovery
{
    /** رتبة المؤهل للمقارنة مع degree الشاغر (MatchScore::DEGREES: 0 ثانوية … 4 دكتوراه) */
    public const DEGREE_RANK = ['secondary' => 0, 'diploma' => 1, 'other' => 1, 'bachelor' => 2, 'master' => 3, 'phd' => 4];

    /** الملفات التي تراها الجهة: منشورة + موافقة عرض + ليست محظورة من صاحبها */
    public static function visible(?int $companyId = null): Builder
    {
        $cid = $companyId ?? Tenant::id();
        return TalentProfile::where('status', 'published')->whereRaw("(consents->'showcase') is not null and jsonb_typeof(consents->'showcase') = 'object'")
            ->whereNotIn('id', TalentBlock::where('company_id', $cid)->select('talent_profile_id'));
    }

    /** @return array{rows: array, total: int} */
    public function search(User $u, array $f): array
    {
        $q = self::visible();
        if (! empty($f['governorate'])) $q->where(fn ($w) => $w->where('governorate', $f['governorate'])->orWhereRaw("preferences->'governorates' ? ?", [$f['governorate']])->orWhereRaw("(preferences->>'relocate')::boolean"));
        if (! empty($f['contract'])) $q->whereRaw("preferences->'contracts' ? ?", [$f['contract']]);
        if (! empty($f['window'])) {
            $w = collect(Windows::visibleFor(Tenant::id()))->firstWhere('id', (int) $f['window']);
            $q->whereIn('id', $w ? Windows::profileIds($w) : [0]);
        }
        $rows = $q->get();
        Institutes::preload($rows->pluck('id')->all());
        $job = ! empty($f['job']) ? JobOpening::with('location')->find($f['job']) : null;
        $terms = ! empty($f['q']) ? Text::terms($f['q']) : [];
        $minDeg = isset($f['degree']) && $f['degree'] !== '' ? (int) $f['degree'] : null;
        $short = TalentShortlist::pluck('note', 'talent_profile_id');
        $out = [];
        foreach ($rows as $p) {
            if ($minDeg !== null && self::degree($p) < $minDeg) continue;
            if (! empty($f['language']) && ! collect($p->languages ?? [])->contains(fn ($l) => Text::norm($l['lang']) === Text::norm($f['language']))) continue;
            if ($terms) { $hay = self::haystack($p); if (count(array_filter($terms, fn ($t) => str_contains($hay, $t))) < count($terms)) continue; }
            if (! empty($f['shortlist']) && ! $short->has($p->id)) continue;
            if (! empty($f['verified']) && ! Institutes::badges($p)) continue;
            $card = self::card($p) + ['shortlisted' => $short->has($p->id), 'note' => $short[$p->id] ?? null];
            if ($job) $card['match'] = self::match($p, $job);
            $out[] = $card;
        }
        Institutes::preload(null);
        // المميّزون أولاً، ثم الملاءمة (إن اختيرت وظيفة) ثم الأحدث
        usort($out, fn ($a, $b) => [$b['premium'], $b['match']['score'] ?? 0, $b['updated_at']] <=> [$a['premium'], $a['match']['score'] ?? 0, $a['updated_at']]);
        return ['rows' => array_slice($out, 0, 200), 'total' => count($out)];
    }

    /** تفاصيل ملف للجهة: تُحتسب في سقف المشاهدات اليومي (مرة لكل ملف في اليوم) */
    public function show(User $u, int $id, ?int $jobId): array
    {
        $p = self::visible()->findOrFail($id);
        $limit = (int) Passport::cfg()['intro']['daily_views'];
        $today = now()->toDateString();
        $seen = TalentView::where('talent_profile_id', $p->id)->whereDate('on', $today)->exists();
        if (! $seen) {
            if (TalentView::whereDate('on', $today)->count() >= $limit) throw new ApiException(L::t("بلغت جهتك حد المشاهدات اليومي ({$limit} ملفاً). يتجدد غداً.", "Your organisation reached today's view limit ({$limit} profiles). It resets tomorrow."), 'view_limit', 429);
            TalentView::create(['talent_profile_id' => $p->id, 'user_id' => $u->id, 'on' => $today, 'at' => now()]);
        }
        $job = $jobId ? JobOpening::with('location')->find($jobId) : null;
        $sl = TalentShortlist::where('talent_profile_id', $p->id)->first();
        return self::card($p, true) + ['shortlisted' => (bool) $sl, 'note' => $sl?->note, 'match' => $job ? self::match($p, $job) : null,
            'intros' => \App\Models\TalentIntro::with('jobOpening')->where('talent_profile_id', $p->id)->latest('id')->get()->map(fn ($i) => Intros::row($i, false))->values()];
    }

    public function shortlist(User $u, int $id, bool $on, ?string $note): void
    {
        self::visible()->findOrFail($id);
        if (! $on) { TalentShortlist::where('talent_profile_id', $id)->delete(); return; }
        TalentShortlist::updateOrCreate(['talent_profile_id' => $id], ['user_id' => $u->id, 'note' => trim((string) $note) ?: null]);
    }

    public static function degree(TalentProfile $p): int
    {
        return (int) collect($p->education ?? [])->map(fn ($e) => self::DEGREE_RANK[$e['degree']] ?? 0)->max();
    }

    public static function months(array $e): int
    {
        if (empty($e['from'])) return 0;
        $to = ! empty($e['current']) || empty($e['to']) ? now()->format('Y-m') : $e['to'];
        [$y1, $m1] = array_map('intval', explode('-', $e['from'])); [$y2, $m2] = array_map('intval', explode('-', $to));
        return max(1, ($y2 - $y1) * 12 + ($m2 - $m1) + 1);
    }

    private static function haystack(TalentProfile $p): string
    {
        $bits = [$p->headline, $p->headline_en, ...array_column($p->skills ?? [], 'name'), ...array_column($p->skills ?? [], 'name_en'), ...array_column($p->education ?? [], 'major'),
            ...array_column($p->education ?? [], 'major_en'), ...array_column($p->experience ?? [], 'role'), ...array_column($p->experience ?? [], 'role_en'), ...($p->preferences['roles'] ?? []), ...array_column($p->courses ?? [], 'title'), ...array_column($p->projects ?? [], 'title')];
        return implode(' ', array_map(fn ($t) => implode(' ', Text::terms((string) $t)), $bits));
    }

    /** البطاقة المجهولة (T1) — $full يضيف الدورات والمشاريع ووصف الخبرة دون اسم الجهة */
    public static function card(TalentProfile $p, bool $full = false): array
    {
        $gov = fn ($c) => ($g = CodeCatalog::GOVERNORATES[$c] ?? null) ? ['code' => $c, 'ar' => $g[0], 'en' => $g[1]] : null;
        $edu = collect($p->education ?? [])->sortByDesc(fn ($e) => self::DEGREE_RANK[$e['degree']] ?? 0)->values();
        $exp = array_map(fn ($e) => ['type' => $e['type'], 'role' => $e['role'], 'role_en' => $e['role_en'] ?? null, 'months' => self::months($e), 'current' => (bool) ($e['current'] ?? false)]
            + ($full ? ['description' => $e['description'] ?? null, 'description_en' => $e['description_en'] ?? null] : []), $p->experience ?? []);
        $pref = $p->preferences ?? [];
        $out = ['id' => $p->id, 'alias' => 'TAL-'.str_pad((string) $p->id, 5, '0', STR_PAD_LEFT), 'headline' => ['ar' => $p->headline ?: $p->headline_en, 'en' => $p->headline_en ?: $p->headline],
            'governorate' => $gov($p->governorate), 'education' => $edu->map(fn ($e) => ['degree' => $e['degree'], 'major' => $e['major'], 'major_en' => $e['major_en'] ?? null, 'institution' => $e['institution'], 'institution_en' => $e['institution_en'] ?? null, 'year' => $e['year'] ?? null, 'ongoing' => (bool) ($e['ongoing'] ?? false),
                'verified' => collect(Institutes::badges($p))->contains(fn ($b) => Institutes::same($b['entry'], $e))])->all(),
            'experience' => $exp, 'experience_months' => array_sum(array_column(array_filter($exp, fn ($e) => $e['type'] === 'work'), 'months')),
            'skills' => $p->skills ?? [], 'languages' => array_map(fn ($l) => $l + ['code' => null, 'lang_en' => ($c = $l['code'] ?? null) ? (Terms::LANGS[$c][1] ?? null) : null], $p->languages ?? []),
            'preferences' => ['roles' => $pref['roles'] ?? [], 'contracts' => $pref['contracts'] ?? [], 'governorates' => array_values(array_filter(array_map($gov, $pref['governorates'] ?? []))),
                'relocate' => (bool) ($pref['relocate'] ?? false), 'available_from' => $pref['available_from'] ?? null],
            'completeness' => $p->completeness, 'premium' => $p->isPremium(), 'updated_at' => $p->updated_at?->toIso8601String(),
            'assessments' => Windows::assessments($p),
            'verified' => array_map(fn ($b) => ['index' => $b['index'], 'level' => $b['level'], 'institution' => $b['institution'], 'honors' => $b['honors']], Institutes::badges($p))];
        if ($full) $out += ['courses' => $p->courses ?? [], 'projects' => array_map(fn ($x) => ['title' => $x['title'], 'title_en' => $x['title_en'] ?? null, 'description' => $x['description'] ?? null, 'description_en' => $x['description_en'] ?? null], $p->projects ?? [])];
        return $out;
    }

    /** ملاءمة مفسّرة لوظيفة الجهة: المهارات/المتطلبات، المسمى، المؤهل، المكان، اللغات — بأوزان إعداد المنصة */
    public static function match(TalentProfile $p, JobOpening $job): array
    {
        $w = Passport::cfg()['match'];
        $reqText = implode(' ', [$job->title_ar, $job->title_en, $job->summary_ar, $job->summary_en, ...collect($job->requirements ?? [])->flatMap(fn ($r) => is_array($r) ? array_values($r) : [$r])->all()]);
        $req = array_flip(Text::terms($reqText));
        $reasons = [];
        // المهارات: نسبة مهارات الملف الموجودة في نص الشاغر (مهارة واحدة على الأقل من كلماتها)
        $skills = $p->skills ?? [];
        $hit = array_values(array_filter($skills, fn ($s) => (bool) array_intersect(Text::terms($s['name'].' '.($s['name_en'] ?? '')), array_keys($req))));
        $sk = $skills ? min(1, count($hit) / max(1, min(count($skills), 5))) : 0;
        if ($hit) $reasons[] = ['ok' => true, 'ar' => 'مهارات مطلوبة: '.implode('، ', array_column($hit, 'name')), 'en' => 'Required skills: '.implode(', ', array_column($hit, 'name'))];
        else $reasons[] = ['ok' => false, 'ar' => 'لا توجد مهارات مطابقة لنص الوظيفة', 'en' => 'No skills match the job text'];
        // المسمى: الوظائف التي يبحث عنها أو أدوار خبرته مقابل مسمى الشاغر
        $title = array_flip(Text::terms($job->title_ar.' '.$job->title_en));
        $roles = [...($p->preferences['roles'] ?? []), ...array_column($p->experience ?? [], 'role'), ...array_filter(array_column($p->experience ?? [], 'role_en')), ...array_column($p->education ?? [], 'major'), ...array_filter(array_column($p->education ?? [], 'major_en'))];
        $roleHit = collect($roles)->first(fn ($r) => (bool) array_intersect(Text::terms($r), array_keys($title)));
        $ro = $roleHit ? 1 : 0;
        $reasons[] = $roleHit ? ['ok' => true, 'ar' => "قريب من المسمى: {$roleHit}", 'en' => "Close to the title: {$roleHit}"] : ['ok' => false, 'ar' => 'لم يذكر مسمى قريباً', 'en' => 'No close role mentioned'];
        // المؤهل
        $deg = self::degree($p); $need = (int) $job->degree;
        $dg = $deg >= $need ? 1 : ($deg === $need - 1 ? 0.5 : 0);
        $reasons[] = ['ok' => $dg >= 1, 'ar' => $dg >= 1 ? 'المؤهل يحقق المطلوب' : 'المؤهل أقل من المطلوب', 'en' => $dg >= 1 ? 'Meets the required degree' : 'Below the required degree'];
        // المكان: محافظة الشاغر = محافظته أو ضمن تفضيلاته أو مستعد للانتقال
        $jg = $job->location?->governorate;
        $pl = ! $jg || $p->governorate === $jg || in_array($jg, $p->preferences['governorates'] ?? [], true) ? 1 : (! empty($p->preferences['relocate']) ? 0.7 : 0);
        $reasons[] = ['ok' => $pl >= 0.7, 'ar' => $pl === 1 ? 'المكان مناسب' : ($pl > 0 ? 'مستعد للانتقال' : 'خارج المحافظات التي يفضلها'), 'en' => $pl === 1 ? 'Location fits' : ($pl > 0 ? 'Willing to relocate' : 'Outside preferred governorates')];
        // اللغات: الإنكليزية بمستوى جيد فأعلى
        $en = collect($p->languages ?? [])->first(fn ($l) => ($l['code'] ?? null) === 'en' || Terms::langCode($l['lang'] ?? null) === 'en');
        $lg = $en ? (in_array($en['level'], ['good', 'fluent', 'native'], true) ? 1 : 0.5) : 0;
        $reasons[] = ['ok' => $lg >= 1, 'ar' => $en ? 'الإنكليزية: '.['basic' => 'مبتدئ', 'good' => 'جيد', 'fluent' => 'طليق', 'native' => 'اللغة الأم'][$en['level']] : 'لم يذكر الإنكليزية', 'en' => $en ? 'English: '.$en['level'] : 'No English listed'];
        $total = array_sum($w) ?: 100;
        $score = (int) round(100 * ($sk * $w['skills'] + $ro * $w['role'] + $dg * $w['degree'] + $pl * $w['place'] + $lg * $w['languages']) / $total);
        return ['score' => $score, 'reasons' => $reasons];
    }
}
