<?php

namespace App\Models;

/** اتفاقية جهة التوظيف مع UHR TALENT (29d): نموذج الرسم، السقف، فترة الحماية والضمان */
class TalentAgreement extends Model
{
    protected function casts(): array { return ['fee_value' => 'float', 'cap' => 'float']; }
    public function company(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(Company::class); }
}
