<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** دفعة خريجين لدى المؤسسة التعليمية: قائمة مستوردة، رابط دعوة، ومعيار الأوائل الموقّع */
class TalentCohort extends Model
{
    use Concerns\BelongsToCompany;
    protected function casts(): array { return ['honors_signed_at' => 'datetime']; }
    public function members(): HasMany { return $this->hasMany(TalentCohortMember::class); }
}
