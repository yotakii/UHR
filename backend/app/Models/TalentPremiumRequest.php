<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب «ظهور مميّز»: باقة بمدة ومبلغ، دفع يدوي يثبّته مشرف المنصة */
class TalentPremiumRequest extends Model
{
    protected function casts(): array
    {
        return ['package_label' => 'array', 'amount' => 'float', 'paid_amount' => 'float', 'paid_on' => 'date', 'starts_at' => 'datetime',
            'ends_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function profile(): BelongsTo { return $this->belongsTo(TalentProfile::class, 'talent_profile_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function decider(): BelongsTo { return $this->belongsTo(User::class, 'decided_by'); }
}
