<?php

namespace App\Support;

/** نص بحث حر داخل LIKE: الرموز % و _ و \ تُعامل كنص عادي (الملاحظة 2.13: البحث عن «%» كان يعيد كل السجلات) */
class Like
{
    public static function of(?string $s): string { return '%'.addcslashes(trim((string) $s), '%_\\').'%'; }
}
