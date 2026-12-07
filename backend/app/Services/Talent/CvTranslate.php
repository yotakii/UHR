<?php

namespace App\Services\Talent;

use App\Exceptions\ApiException;
use App\Jobs\TranslateTalentCv;
use App\Models\TalentProfile;
use App\Services\Ai\AiClient;
use App\Support\L;
use Illuminate\Support\Facades\Log;

/**
 * ترجمة تلقائية للسيرة الإنكليزية (ملاحظة العميل): يملأ النموذج المحلي الحقول الإنكليزية الفارغة فقط من نصها العربي،
 * ولا يغيّر ما كتبه صاحب الملف. الحقول المترجمة تُعلَّم (en_auto) ليراجعها، وتسقط العلامة عند حفظ قسمها.
 */
class CvTranslate
{
    /** حقول القائمة: [المصدر => الهدف] */
    private const LISTS = [
        'education' => ['major' => 'major_en', 'institution' => 'institution_en'],
        'experience' => ['role' => 'role_en', 'org' => 'org_en', 'description' => 'description_en'],
        'skills' => ['name' => 'name_en'],
        'languages' => ['lang' => 'lang_en'],
        'courses' => ['title' => 'title_en'],
        'projects' => ['title' => 'title_en', 'description' => 'description_en'],
    ];

    public function __construct(private AiClient $ai) {}

    private static function arabic(?string $v): bool { return $v !== null && preg_match('/\p{Arabic}/u', $v) === 1; }

    /** ما ينقصه نص إنكليزي: [مفتاح => النص العربي] — المفتاح هو مكان الحقل الهدف */
    public static function missing(TalentProfile $p): array
    {
        $out = [];
        if (! $p->name_en && self::arabic($p->name)) $out['name_en'] = $p->name;
        foreach (['headline', 'about'] as $k) if (! $p->{$k.'_en'} && self::arabic($p->{$k})) $out[$k.'_en'] = $p->{$k};
        foreach (self::LISTS as $list => $fields) {
            foreach ((array) $p->{$list} as $i => $row) {
                if ($list === 'languages' && ! empty($row['code'])) continue;   // اللغة المعروفة لها اسم إنكليزي جاهز
                foreach ($fields as $src => $dst) if (empty($row[$dst]) && self::arabic($row[$src] ?? null)) $out["{$list}.{$i}.{$dst}"] = $row[$src];
            }
        }
        return $out;
    }

    public function queue(TalentProfile $p): TalentProfile
    {
        if (in_array($p->en_status, ['pending', 'running'], true)) return $p;
        if (! self::missing($p)) throw new ApiException(L::t('كل نصوص سيرتك لها نص إنكليزي — لا شيء للترجمة.', 'Every part of your CV already has English text — nothing to translate.'), 'nothing_to_translate', 422);
        if (! $this->ai->available()) throw new ApiException(L::t('الترجمة التلقائية غير متاحة الآن — حاول لاحقاً أو اكتب النصوص الإنكليزية بنفسك.', 'Automatic translation is not available right now — try later or write the English text yourself.'), 'translate_unavailable', 409);
        $p->update(['en_status' => 'pending']);
        TranslateTalentCv::dispatch($p->id)->onQueue('ai');
        return $p->refresh();
    }

    public function run(TalentProfile $p): void
    {
        $p->update(['en_status' => 'running']);
        $todo = self::missing($p);
        $done = [];
        $old = config('services.ollama.num_predict');
        config(['services.ollama.num_predict' => 900]);
        try {
            // دفعات قصيرة: كل دفعة حتى 8 نصوص أو 1500 حرف — حتى يكفي طول الإجابة ولا يضيع شيء
            $batch = []; $len = 0;
            $flush = function () use (&$batch, &$len, &$done) {
                if ($batch) $done += $this->translate($batch);
                $batch = []; $len = 0;
            };
            foreach ($todo as $k => $text) {
                $text = mb_substr(trim($text), 0, 1500);
                if ($batch && (count($batch) >= 8 || $len + mb_strlen($text) > 1500)) $flush();
                $batch[$k] = $text; $len += mb_strlen($text);
            }
            $flush();
        } finally {
            config(['services.ollama.num_predict' => $old]);
        }
        self::apply($p->refresh(), $done);
    }

    /** @param array<string, string> $batch @return array<string, string> */
    private function translate(array $batch): array
    {
        $items = []; $n = 0; $keys = [];
        foreach ($batch as $k => $text) { $n++; $keys[$n] = $k; $items[] = ['id' => $n, 'kind' => self::kind($k), 'ar' => $text]; }
        $system = 'You translate Arabic CV text into professional English for a job CV. Rules: person names are transliterated (e.g. محمد → Mohammad); '
            .'organisation and university names use their known English name or a faithful transliteration; job titles, majors and skills use standard English CV terms; '
            .'keep numbers and dates; do not add or invent anything; reply in English only.';
        $prompt = "Translate each item. Return {\"items\":[{\"id\":number,\"en\":\"...\"}]} with one entry per id.\n".json_encode($items, JSON_UNESCAPED_UNICODE);
        try {
            $out = $this->ai->json($system, $prompt, ['type' => 'object', 'properties' => ['items' => ['type' => 'array', 'items' => ['type' => 'object',
                'properties' => ['id' => ['type' => 'integer'], 'en' => ['type' => 'string']], 'required' => ['id', 'en']]]], 'required' => ['items']]);
        } catch (\Throwable $e) {
            Log::warning('talent translate failed', ['error' => $e->getMessage()]);
            return [];
        }
        $res = [];
        foreach ((array) ($out['items'] ?? []) as $it) {
            $k = $keys[(int) ($it['id'] ?? 0)] ?? null; $en = trim((string) ($it['en'] ?? ''));
            if ($k && $en !== '' && ! self::arabic($en)) $res[$k] = mb_substr($en, 0, $k === 'about_en' ? 1500 : (str_ends_with($k, 'description_en') ? 800 : 160));
        }
        return $res;
    }

    private static function kind(string $k): string
    {
        return match (true) {
            $k === 'name_en' => 'person name', str_ends_with($k, 'institution_en') || str_ends_with($k, 'org_en') => 'organisation name',
            str_ends_with($k, 'major_en') => 'field of study', str_ends_with($k, 'role_en') => 'job title', str_starts_with($k, 'skills') => 'skill',
            str_starts_with($k, 'languages') => 'language name', $k === 'headline_en' => 'professional headline', default => 'text',
        };
    }

    /** يكتب الترجمة في الحقول التي ما زالت فارغة فقط (قد يكون صاحب الملف كتبها أثناء الترجمة) */
    public static function apply(TalentProfile $p, array $done): void
    {
        $data = []; $auto = (array) ($p->en_auto ?? []);
        foreach ($done as $k => $en) {
            $parts = explode('.', $k);
            if (count($parts) === 1) {
                if (! $p->{$k}) { $data[$k] = $en; $auto[] = $k; }
                continue;
            }
            [$list, $i, $f] = $parts;
            $rows = $data[$list] ?? (array) $p->{$list};
            if (isset($rows[$i]) && empty($rows[$i][$f])) { $rows[$i][$f] = $en; $data[$list] = $rows; $auto[] = $k; }
        }
        $left = count(self::missing($p->fill($data)));
        $p->fill(['en_status' => $done || ! $left ? 'done' : 'failed', 'en_at' => now(), 'en_auto' => array_values(array_unique($auto)) ?: null])->save();
    }

    /** حفظ قسم = راجعه صاحبه: تسقط علامة «مترجم تلقائياً» عن حقوله */
    public static function reviewed(TalentProfile $p, string $section): void
    {
        $prefix = match ($section) { 'personal' => ['name_en', 'headline_en', 'about_en'], default => [$section.'.'] };
        $keep = array_values(array_filter((array) ($p->en_auto ?? []), fn ($k) => ! array_filter($prefix, fn ($x) => $k === $x || (str_ends_with($x, '.') && str_starts_with($k, $x)))));
        $p->en_auto = $keep ?: null;
    }
}
