<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب توثيق مؤهل (V2): صاحب الملف يطلبه برقمه الجامعي، والمؤسسة تؤكده أو ترفضه أو تسحبه */
class TalentVerification extends Model
{
    use Concerns\BelongsToCompany;
    protected function casts(): array { return ['entry' => 'array', 'honors' => 'boolean', 'decided_at' => 'datetime']; }
    public function profile(): BelongsTo { return $this->belongsTo(TalentProfile::class, 'talent_profile_id'); }
    public function member(): BelongsTo { return $this->belongsTo(TalentCohortMember::class, 'talent_cohort_member_id'); }
}
