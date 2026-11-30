<?php

namespace App\Models;

/** سجل مشاهدة تفاصيل ملف من جهة (مرة لكل ملف في اليوم) — لسقف المشاهدات اليومي */
class TalentView extends Model
{
    use Concerns\BelongsToCompany;
    protected bool $audit = false;
    public $timestamps = false;
    protected function casts(): array { return ['on' => 'date', 'at' => 'datetime']; }
}
