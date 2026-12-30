<?php

namespace App\Support;

use App\Exceptions\ApiException;
use App\Models\CodeItem;
use App\Models\Employee;
use App\Models\JobOpening;

/**
 * تطابق المسمى الوظيفي بين العربية والإنكليزية (تقرير العميل 1.4: «مهندس معماري» / structural engineer).
 *  - terms: الاختصاص في العربية يخالف الاختصاص المذكور في الإنكليزية (معماري ≠ structural)؛
 *  - codes: المسميان يخالفان المسمى المختار من دليل الترميز.
 * الحفظ يتوقف حتى يُصحَّح المسمى أو يؤكد المستخدم أنه صحيح كما هو.
 */
class TitleCheck
{
    /** [كلمات عربية، كلمات إنكليزية (بداية كلمة)، التسمية الإنكليزية المقترحة] */
    private const TERMS = [
        ['معماري', 'architect', 'Architect'], ['انشائي', 'structural', 'Structural'], ['مدني', 'civil', 'Civil'], ['ميكانيك', 'mechanic', 'Mechanical'],
        ['كهرب', 'electric', 'Electrical'], ['محاسب', 'account|bookkeep', 'Accountant'], ['مالي', 'financ|cfo|account|treasur', 'Finance'],
        ['مبيعات', 'sales|business dev', 'Sales'], ['تسويق', 'market', 'Marketing'], ['موارد بشري|توظيف', 'hr\b|human|people|recruit|talent|hiring', 'Human resources'],
        ['مشتريات', 'procure|purchas|buyer|sourcing', 'Procurement'], ['مستودع|مخزن|مخازن', 'warehouse|store|storage|inventory|stock', 'Warehouse'],
        ['قانون|محام', 'legal|law|attorney|counsel', 'Legal'], ['مدقق|تدقيق', 'audit|proofread', 'Auditor'], ['سائق', 'driver|chauffeur', 'Driver'],
        ['سكرتير', 'secretar|assistant', 'Secretary'], ['استقبال', 'reception|front desk', 'Receptionist'], ['مبرمج|برمج', 'develop|program|software|coder', 'Developer'],
        ['مترجم|ترجم', 'translat|interpret', 'Translator'], ['مدرب|تدريب', 'train|coach|instruct|intern', 'Trainer'], ['طبيب', 'doctor|physician', 'Doctor'],
        ['ممرض', 'nurs', 'Nurse'], ['جرافيك|غرافيك', 'graphic|design', 'Graphic designer'], ['شبكات', 'network', 'Network'],
    ];

    private static function hits(string $text, int $side): array
    {
        $t = $side === 0 ? \App\Services\Policies\TextExtractor::norm($text) : mb_strtolower($text);
        $out = [];
        foreach (self::TERMS as $i => $x) if (preg_match($side === 0 ? '/'.\App\Services\Policies\TextExtractor::norm($x[0]).'/u' : "/\\b(?:{$x[1]})/u", $t)) $out[] = $i;
        return $out;
    }

    /** مخالفة بين المسميين: ['reason' => terms|codes, 'suggest' => ?string] أو null */
    public static function issue(string $ar, string $en, ?CodeItem $job = null): ?array
    {
        if ($job && (trim($ar) !== trim($job->name_ar) || mb_strtolower(trim($en)) !== mb_strtolower(trim($job->name_en)))) return ['reason' => 'codes', 'suggest_ar' => $job->name_ar, 'suggest' => $job->name_en];
        $a = self::hits($ar, 0); $e = self::hits($en, 1);
        // اختصاص عربي بلا مقابل، مع ذكر اختصاص إنكليزي آخر — غياب المقابل وحده لا يُعد خطأً (مسمى غير معروف للنظام)
        if (! $a || ! $e || array_intersect($a, $e)) return null;
        return ['reason' => 'terms', 'suggest_ar' => null, 'suggest' => self::TERMS[$a[0]][2]];
    }

    public static function message(array $i): string
    {
        return $i['reason'] === 'codes'
            ? L::t("المسمى يخالف المسمى المختار من دليل الترميز: «{$i['suggest_ar']}» / {$i['suggest']}.", "The title differs from the codebook job you selected: “{$i['suggest_ar']}” / {$i['suggest']}.")
            : L::t("المسمى الإنكليزي لا يطابق العربي — المتوقع أن يتضمن: {$i['suggest']}.", "The English title does not match the Arabic one — expected to include: {$i['suggest']}.");
    }

    public static function mark(string $ar, string $en): string { return md5(trim($ar).'|'.mb_strtolower(trim($en))); }

    /** يوقف الحفظ عند المخالفة ما لم يؤكد المستخدم المسميين — يعيد بصمة التأكيد لتُحفظ في title_ok */
    public static function guard(string $ar, string $en, mixed $confirmed, ?int $jobId = null): ?string
    {
        if (filter_var($confirmed, FILTER_VALIDATE_BOOLEAN)) return self::mark($ar, $en);
        if ($i = self::issue($ar, $en, $jobId ? CodeItem::find($jobId) : null)) throw ApiException::field('title_en', self::message($i), 'title_mismatch');
        return null;
    }

    /** تأكيد من قائمة المراجعة: المسمى صحيح كما هو */
    public static function confirm(string $kind, int $id, \Illuminate\Database\Eloquent\Builder $employees): void
    {
        $m = match ($kind) { 'employee' => $employees->findOrFail($id), 'job' => JobOpening::findOrFail($id), 'code' => CodeItem::whereNotNull('company_id')->findOrFail($id) };
        [$ar, $en] = $kind === 'code' ? [$m->name_ar, $m->name_en] : [$m->title_ar, $m->title_en];
        $m->update(['title_ok' => self::mark($ar, $en)]);
    }

    /** كل المسميات غير المتطابقة: الموظفون ضمن نطاق المستخدم، والشواغر المفتوحة، ومسميات الدليل */
    public static function report(\Illuminate\Database\Eloquent\Builder $employees): array
    {
        $jobs = \App\Models\CodeList::where('key', 'jobs')->exists() ? \App\Services\Codes\Codes::items('jobs') : [];
        $row = fn (string $kind, int $id, string $label, string $ar, string $en, array $i) => ['kind' => $kind, 'id' => $id, 'label' => $label, 'title_ar' => $ar, 'title_en' => $en, 'reason' => $i['reason'],
            'suggest_ar' => $i['suggest_ar'], 'suggest_en' => $i['suggest'], 'message' => self::message($i)];
        $out = [];
        $byAr = []; $cache = [];
        $list = $employees->get();
        $ok = fn ($m, string $ar, string $en) => $m->title_ok !== null && $m->title_ok === self::mark($ar, $en);
        foreach ($list as $e) {
            $byAr[trim($e->title_ar)][mb_strtolower(trim($e->title_en))][] = $e;
            $j = $e->job_id ? ($cache[$e->job_id] ??= CodeItem::find($e->job_id)) : null;
            if (! $ok($e, $e->title_ar, $e->title_en) && $i = self::issue($e->title_ar, $e->title_en, $j)) $out["employee:{$e->id}"] = $row('employee', $e->id, L::t($e->name, $e->name_en), $e->title_ar, $e->title_en, $i);
        }
        // المسمى العربي نفسه بأكثر من ترجمة: الأقل استخداماً يُقترح له الأكثر استخداماً
        foreach ($byAr as $ar => $ens) {
            if (count($ens) < 2) continue;
            uasort($ens, fn ($a, $b) => count($b) <=> count($a));
            $top = reset($ens)[0]->title_en;
            foreach (array_slice($ens, 1) as $es) foreach ($es as $e) if (! $ok($e, $e->title_ar, $e->title_en)) $out["employee:{$e->id}"] ??= ['kind' => 'employee', 'id' => $e->id, 'label' => L::t($e->name, $e->name_en), 'title_ar' => $e->title_ar, 'title_en' => $e->title_en,
                'reason' => 'mixed', 'suggest_ar' => $ar, 'suggest_en' => $top, 'message' => L::t("المسمى العربي نفسه مترجم لدى موظفين آخرين: {$top}.", "The same Arabic title is translated for other employees as: {$top}.")];
        }
        foreach (JobOpening::where('status', 'open')->get() as $o) if (! $ok($o, $o->title_ar, $o->title_en) && $i = self::issue($o->title_ar, $o->title_en)) $out["job:{$o->id}"] = $row('job', $o->id, $o->code, $o->title_ar, $o->title_en, $i);
        $okCodes = CodeItem::whereIn('id', array_column($jobs, 'id'))->whereNotNull('title_ok')->pluck('title_ok', 'id');
        foreach ($jobs as $c) if (($okCodes[$c['id']] ?? null) !== self::mark($c['ar'], $c['en']) && $i = self::issue($c['ar'], $c['en'])) $out["code:{$c['id']}"] = $row('code', $c['id'], $c['code'], $c['ar'], $c['en'], $i);
        return array_values($out);
    }
}
