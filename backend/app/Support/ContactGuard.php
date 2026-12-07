<?php

namespace App\Support;

use App\Exceptions\ApiException;

/**
 * يمنع وسائل التواصل في النصوص الحرة التي تمر عبر UHR TALENT (رسالة طلب التعارف، ملاحظة الاعتذار، نصوص البطاقة المجهولة)
 * حتى لا يتواصل الطرفان خارج المنصة قبل القبول: البريد (ولو مموّهاً)، أرقام الهواتف (بالأرقام العربية أو الهندية أو بالكلمات)،
 * الروابط والنطاقات، أسماء تطبيقات المراسلة والحسابات، وعبارات طلب رقم أو بريد الطرف الآخر.
 * المبالغ المكتوبة بفواصل الآلاف (1,500,000) والسنوات والنسب لا تُعدّ أرقام هواتف.
 */
class ContactGuard
{
    private const APPS = ['whatsapp', 'whats app', 'watsapp', 'wats app', 'telegram', 'viber', 'instagram', 'insta', 'facebook', 'messenger', 'snapchat', 'tiktok', 'skype', 'imo', 'wechat',
        'واتس', 'واتساب', 'وتساب', 'واتسب', 'تلغرام', 'تليغرام', 'تيليغرام', 'تيلغرام', 'تلجرام', 'تيليجرام', 'فايبر', 'فيبر', 'سيغنال', 'سيجنال', 'انستغرام', 'انستا', 'انستجرام', 'فيسبوك', 'فيس بوك', 'ماسنجر', 'مسنجر', 'سناب', 'تيك توك', 'سكايب'];

    private const ASKS = ['رقمك', 'رقم جوالك', 'رقم هاتفك', 'رقم موبايلك', 'رقم تلفونك', 'موبايلك', 'جوالك', 'تلفونك', 'هاتفك', 'ايميلك', 'إيميلك', 'بريدك', 'حسابك على', 'رقمي', 'ايميلي', 'إيميلي', 'بريدي',
        'اتصل بي', 'اتصلي بي', 'اتصل على', 'اتصلي على', 'كلمني', 'كلميني', 'راسلني', 'راسليني', 'تواصل معي على', 'تواصلي معي على', 'تواصل معنا على', 'تواصلي معنا على',
        'your number', 'your phone', 'your mobile', 'your email', 'your e-mail', 'your contact', 'my number', 'my phone', 'my email', 'call me', 'text me', 'contact me on', 'reach me on', 'reach us on', 'contact us on'];

    private const WORDS = ['صفر' => 0, 'زيرو' => 0, 'واحد' => 1, 'اثنان' => 2, 'اثنين' => 2, 'اتنين' => 2, 'ثلاثة' => 3, 'ثلاثه' => 3, 'تلاتة' => 3, 'تلاته' => 3, 'ثلاث' => 3,
        'اربعة' => 4, 'اربعه' => 4, 'أربعة' => 4, 'أربعه' => 4, 'اربع' => 4, 'خمسة' => 5, 'خمسه' => 5, 'خمس' => 5, 'ستة' => 6, 'سته' => 6, 'ست' => 6,
        'سبعة' => 7, 'سبعه' => 7, 'سبع' => 7, 'ثمانية' => 8, 'ثمانيه' => 8, 'تمانية' => 8, 'تمانيه' => 8, 'ثمان' => 8, 'تسعة' => 9, 'تسعه' => 9, 'تسع' => 9,
        'zero' => 0, 'oh' => 0, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9];

    /** أنواع وسائل التواصل الموجودة في النص: email | phone | link | app | ask */
    public static function find(?string $text): array
    {
        $t = self::prepare((string) $text);
        if ($t === '') return [];
        $kinds = [];
        // البريد: صريح أو مموّه (at / [at] / آت ، dot / نقطة)
        if (preg_match('/[a-z0-9._%+\-]+\s*(@|\(at\)|\[at\]|\sat\s|\sآت\s)\s*[a-z0-9\-]+\s*(\.|\(dot\)|\[dot\]|\sdot\s|\sنقطه\s|\sنقطة\s)\s*[a-z]{2,}/u', $t)
            || preg_match('/\b(gmail|hotmail|yahoo|icloud|protonmail)\b|جيميل|هوتميل|ياهو/u', $t)) $kinds[] = 'email';
        // الروابط والنطاقات (أسماء تقنيات مثل ASP.NET ليست روابط)
        $t = preg_replace('/\b(asp|vb|ado|dot)\.net\b/u', 'dotnet', $t);
        if (preg_match('~(https?://|www\.|\b[a-z0-9\-]+\.(com|net|org|sy|me|io|co|info|biz|app|link|ly|page|site|online|store|xyz)\b|wa\.me|t\.me|bit\.ly)~u', $t)) $kinds[] = 'link';
        // الهواتف: 9 أرقام فأكثر، أو 7–8 تبدأ بصفر أو + أو 00 — مع تجاهل المبالغ بفواصل الآلاف
        $noAmounts = preg_replace(['/(?<![\d+])\d{1,3}(?:,\d{3})+(?:\.\d+)?(?!\d)/u',
            '/(?<!\d)\d{1,2}[\/\-.]\d{1,2}[\/\-.]\d{2,4}(?!\d)/u', '/(?<!\d)\d{4}[\/\-.]\d{1,2}(?:[\/\-.]\d{1,2})?(?!\d)/u', '/(?<!\d)\d{1,2}[\/\-.]\d{4}(?!\d)/u'], ' ', $t);
        if (preg_match_all('/\+?\d(?:[\s\-\.\(\)\/_]{0,3}\d){6,}/u', $noAmounts, $m)) {
            foreach ($m[0] as $run) {
                $digits = preg_replace('/\D/', '', $run);
                $n = strlen($digits);
                if ($n >= 9 || ($n >= 7 && (str_starts_with(ltrim($run), '+') || $digits[0] === '0'))) { $kinds[] = 'phone'; break; }
            }
        }
        if (! in_array('phone', $kinds, true) && self::wordDigits($t) >= 7) $kinds[] = 'phone';
        // حسابات بالمعرّف @name
        if (preg_match('/(^|\s)@[a-z0-9_.]{3,}/u', $t)) $kinds[] = 'app';
        foreach (self::APPS as $a) if (self::has($t, $a, true)) { $kinds[] = 'app'; break; }
        foreach (self::ASKS as $a) if (self::has($t, $a)) { $kinds[] = 'ask'; break; }
        return array_values(array_unique($kinds));
    }

    /** يرفض الحقل (422 تحت اسمه) إن وُجدت وسيلة تواصل */
    public static function check(?string $text, string $field, string $who = 'employer'): void
    {
        $k = self::find($text);
        if (! $k) return;
        throw ApiException::field($field, $who === 'employer'
            ? L::t('لا يمكن أن تتضمن الرسالة أرقام هواتف أو عناوين بريد أو روابط أو حسابات تواصل أو طلباً لها — تظهر بيانات تواصل صاحب الملف لجهتكم تلقائياً عند قبوله الطلب.', 'The message may not contain phone numbers, emails, links, messaging accounts or a request for them — the person’s contact details appear to your organisation automatically when they accept.')
            : L::t('لا يمكن أن يتضمن هذا النص أرقام هواتف أو عناوين بريد أو روابط أو حسابات تواصل — تُشارك بيانات تواصلك مع الجهة تلقائياً عند قبولك طلبها فقط.', 'This text may not contain phone numbers, emails, links or messaging accounts — your contact details are shared with an employer automatically only when you accept its request.'),
            'contact_in_text');
    }

    /** أرقام عربية/فارسية → لاتينية، أحرف صغيرة، توحيد الهمزات والمسافات */
    private static function prepare(string $s): string
    {
        $s = strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '＠' => '@', '٫' => '.', '٬' => ',', '،' => ' ', 'ـ' => '']);
        $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $s);   // التشكيل
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا']);
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower($s)));
    }

    private static function has(string $t, string $phrase, bool $prefixes = false): bool
    {
        $p = strtr(mb_strtolower($phrase), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا']);
        // أسماء التطبيقات تقبل سوابق عربية ملتصقة: «عالواتس»، «بالتلغرام» (ليس العبارات: «الرقمي» ليست «رقمي»)
        return (bool) preg_match('/(^|[^\p{L}])'.($prefixes ? '(?:[وبفلع]?ال|[وبفلع]|عل)?' : '').preg_quote($p, '/').'([^\p{L}]|$)/u', $t);
    }

    /** أطول سلسلة متتالية من أرقام مكتوبة بالكلمات (صفر تسعة ثلاثة…) ولو اختلطت بأرقام — كلمتان على الأقل */
    private static function wordDigits(string $t): int
    {
        $best = 0; $run = 0; $words = 0;
        foreach (preg_split('/[\s\-\.,\/]+/u', $t) as $w) {
            if (! isset(self::WORDS[$w]) && str_starts_with($w, 'و') && isset(self::WORDS[mb_substr($w, 1)])) $w = mb_substr($w, 1);   // «وتسعة» (لا «واحد»)
            if (isset(self::WORDS[$w])) { $run++; $words++; }
            elseif (preg_match('/^\d+$/', $w)) $run += strlen($w);
            else { if ($words >= 2) $best = max($best, $run); $run = 0; $words = 0; }
        }
        return $words >= 2 ? max($best, $run) : $best;
    }
}
