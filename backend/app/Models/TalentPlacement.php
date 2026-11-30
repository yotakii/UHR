<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** توظيف ناتج عن تعارف مقبول (29d) — دليله في سجل التعارف ونسخة الاتفاقية وقته */
class TalentPlacement extends Model
{
    use Concerns\BelongsToCompany;
    protected function casts(): array { return ['monthly_salary' => 'float', 'start_date' => 'date', 'protected' => 'boolean', 'agreement' => 'array', 'evidence' => 'array', 'checkpoints' => 'array', 'left_on' => 'date']; }
    public function intro(): BelongsTo { return $this->belongsTo(TalentIntro::class, 'talent_intro_id'); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function profile(): BelongsTo { return $this->belongsTo(TalentProfile::class, 'talent_profile_id'); }
    public function fee(): HasOne { return $this->hasOne(TalentFee::class); }
}
