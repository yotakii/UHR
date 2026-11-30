<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** خريج في قائمة الدفعة المستوردة (رقم جامعي، اسم، تخصص…) — يرتبط بملفه المهني عند طلب التوثيق */
class TalentCohortMember extends Model
{
    use Concerns\BelongsToCompany;
    protected bool $audit = false;
    protected function casts(): array { return ['honors' => 'boolean', 'claimed_at' => 'datetime']; }
    public function cohort(): BelongsTo { return $this->belongsTo(TalentCohort::class, 'talent_cohort_id'); }
    public function profile(): BelongsTo { return $this->belongsTo(TalentProfile::class, 'talent_profile_id'); }
}
