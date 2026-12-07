<?php

namespace App\Services\Talent;

use App\Services\Assistant\Text;

/**
 * قواميس UHR TALENT الثنائية: اللغات (رموز ثابتة)، التخصصات الشائعة، ومطابقة المهارات مع اقتراحات المنصة —
 * حتى تُبنى السيرة الإنكليزية والبطاقة المجهولة بلغة القارئ دون ترجمة آلية.
 */
class Terms
{
    public const LANGS = [
        'ar' => ['العربية', 'Arabic'], 'en' => ['الإنكليزية', 'English'], 'fr' => ['الفرنسية', 'French'], 'de' => ['الألمانية', 'German'],
        'tr' => ['التركية', 'Turkish'], 'ru' => ['الروسية', 'Russian'], 'es' => ['الإسبانية', 'Spanish'], 'it' => ['الإيطالية', 'Italian'],
        'fa' => ['الفارسية', 'Persian'], 'ku' => ['الكردية', 'Kurdish'], 'hy' => ['الأرمنية', 'Armenian'], 'syc' => ['السريانية', 'Syriac'],
        'ady' => ['الشركسية', 'Circassian'], 'zh' => ['الصينية', 'Chinese'], 'ja' => ['اليابانية', 'Japanese'], 'ko' => ['الكورية', 'Korean'],
        'pt' => ['البرتغالية', 'Portuguese'], 'el' => ['اليونانية', 'Greek'], 'nl' => ['الهولندية', 'Dutch'], 'sv' => ['السويدية', 'Swedish'], 'sgn' => ['لغة الإشارة', 'Sign language'],
    ];

    /** أسماء بديلة شائعة تُفهم عند ترحيل الملفات القديمة أو الكتابة الحرة */
    private const LANG_ALIASES = ['انكليزي' => 'en', 'انجليزي' => 'en', 'الانجليزيه' => 'en', 'انكليزيه' => 'en', 'english' => 'en', 'arabic' => 'ar', 'عربي' => 'ar', 'francais' => 'fr', 'français' => 'fr', 'فرنسي' => 'fr',
        'deutsch' => 'de', 'الماني' => 'de', 'türkçe' => 'tr', 'turkce' => 'tr', 'تركي' => 'tr', 'русский' => 'ru', 'روسي' => 'ru', 'espanol' => 'es', 'español' => 'es', 'اسباني' => 'es', 'كردي' => 'ku', 'ارمني' => 'hy', 'سرياني' => 'syc'];

    public const MAJORS = [
        ['إدارة الأعمال', 'Business administration'], ['المحاسبة', 'Accounting'], ['التمويل والمصارف', 'Finance and banking'], ['التسويق', 'Marketing'], ['الاقتصاد', 'Economics'],
        ['إدارة الفنادق والضيافة', 'Hotel and hospitality management'], ['السياحة', 'Tourism'], ['فنون الطهي', 'Culinary arts'], ['الموارد البشرية', 'Human resources'],
        ['هندسة المعلوماتية', 'Informatics engineering'], ['هندسة البرمجيات', 'Software engineering'], ['علوم الحاسوب', 'Computer science'], ['تقانة المعلومات', 'Information technology'], ['الشبكات والاتصالات', 'Networks and communications'],
        ['الهندسة المدنية', 'Civil engineering'], ['الهندسة المعمارية', 'Architecture'], ['الهندسة الميكانيكية', 'Mechanical engineering'], ['الهندسة الكهربائية', 'Electrical engineering'],
        ['هندسة الاتصالات', 'Telecommunications engineering'], ['الهندسة الكيميائية', 'Chemical engineering'], ['الهندسة الطبية', 'Biomedical engineering'], ['الميكاترونيكس', 'Mechatronics'],
        ['الطب البشري', 'Medicine'], ['طب الأسنان', 'Dentistry'], ['الصيدلة', 'Pharmacy'], ['التمريض', 'Nursing'], ['المخابر الطبية', 'Medical laboratory'], ['التغذية', 'Nutrition'],
        ['القانون', 'Law'], ['العلوم السياسية', 'Political science'], ['الإعلام', 'Media and journalism'], ['اللغة الإنكليزية وآدابها', 'English language and literature'], ['اللغة العربية وآدابها', 'Arabic language and literature'],
        ['اللغة الفرنسية وآدابها', 'French language and literature'], ['الترجمة', 'Translation'], ['علم النفس', 'Psychology'], ['علم الاجتماع', 'Sociology'], ['التربية', 'Education'], ['معلم صف', 'Class teacher education'],
        ['الرياضيات', 'Mathematics'], ['الفيزياء', 'Physics'], ['الكيمياء', 'Chemistry'], ['علم الأحياء', 'Biology'], ['الإحصاء', 'Statistics'], ['الهندسة الزراعية', 'Agricultural engineering'],
        ['الطب البيطري', 'Veterinary medicine'], ['الفنون الجميلة', 'Fine arts'], ['التصميم الغرافيكي', 'Graphic design'], ['التصميم الداخلي', 'Interior design'], ['التاريخ', 'History'], ['الجغرافيا', 'Geography'],
        ['الفلسفة', 'Philosophy'], ['الآثار والمتاحف', 'Archaeology and museums'], ['السكرتاريا وإدارة المكاتب', 'Secretarial and office management'], ['الإدارة الصحية', 'Health administration'],
    ];

    public static function langs(): array
    {
        return array_map(fn ($k, $v) => ['code' => $k, 'ar' => $v[0], 'en' => $v[1]], array_keys(self::LANGS), self::LANGS);
    }

    public static function majors(): array
    {
        return array_map(fn ($m) => ['ar' => $m[0], 'en' => $m[1]], self::MAJORS);
    }

    /** رمز اللغة من نص حر بأي من الاسمين أو اسمها بلغتها، أو null */
    public static function langCode(?string $text): ?string
    {
        $n = self::key($text);
        if ($n === '') return null;
        foreach (self::LANGS as $code => [$ar, $en]) if ($n === self::key($ar) || $n === self::key($en) || $n === $code) return $code;
        foreach (self::LANG_ALIASES as $alias => $code) if ($n === self::key($alias)) return $code;
        return null;
    }

    /** [ar, en] لتخصص معروف يطابق النص بأي من اللغتين، أو null */
    public static function major(?string $text): ?array
    {
        $n = self::key($text);
        if ($n === '') return null;
        foreach (self::MAJORS as $m) if ($n === self::key($m[0]) || $n === self::key($m[1])) return $m;
        return null;
    }

    /** المهارة كما تُحفظ: name بالعربية حين تطابق اقتراحاً، name_en بالإنكليزية، أو كما كُتبت (اللاتينية تُعدّ إنكليزية) */
    public static function skill(string $name, ?string $en = null): array
    {
        $name = trim($name); $en = trim((string) $en) ?: null;
        $n = self::key($name);
        foreach (Passport::skillSuggestions() as $s) {
            if ($n === self::key($s['ar']) || ($s['en'] && $n === self::key($s['en']))) return ['name' => $s['ar'], 'name_en' => $en ?: ($s['en'] ?: null)];
        }
        return ['name' => $name, 'name_en' => $en ?: (self::latin($name) ? $name : null)];
    }

    public static function latin(?string $s): bool
    {
        $s = (string) $s;
        return $s !== '' && ! preg_match('/[\x{0600}-\x{06FF}]/u', $s);
    }

    private static function key(?string $s): string
    {
        return mb_strtolower(Text::norm(trim((string) $s)));
    }
}
