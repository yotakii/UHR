<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** رسم التوظيف (العمولة) على الجهة — لا رسوم على صاحب الملف أبداً (BR-03). تحصيل يدوي */
class TalentFee extends Model
{
    use Concerns\BelongsToCompany;
    protected function casts(): array { return ['basis' => 'float', 'amount' => 'float', 'paid_amount' => 'float', 'fx' => 'array', 'due_on' => 'date', 'paid_on' => 'date']; }
    public function placement(): BelongsTo { return $this->belongsTo(TalentPlacement::class, 'talent_placement_id'); }
}
