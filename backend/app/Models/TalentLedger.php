<?php

namespace App\Models;

/** سجل التعارف (29b): إلحاقي فقط — لا تعديل ولا حذف؛ كل قيد يحمل Hash القيد السابق */
class TalentLedger extends Model
{
    protected bool $audit = false;
    protected $table = 'talent_ledger';
    public $timestamps = false;

    protected function casts(): array { return ['payload' => 'array', 'at' => 'datetime']; }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('talent_ledger is append-only'));
        static::deleting(fn () => throw new \LogicException('talent_ledger is append-only'));
    }
}
