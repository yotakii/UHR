<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تقييم كفاءة V3 تسجّله المؤسسة التعليمية لخريج موثّق لديها (مهارة، درجة، نجاح) */
class TalentAssessment extends Model
{
    use Concerns\BelongsToCompany;
    protected function casts(): array { return ['passed' => 'boolean', 'assessed_on' => 'date']; }
    public function profile(): BelongsTo { return $this->belongsTo(TalentProfile::class, 'talent_profile_id'); }
}
