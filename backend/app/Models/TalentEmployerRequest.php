<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب تسجيل جهة توظيف من البوابة — تعتمده المنصة فتُنشأ الجهة (plan = talent) */
class TalentEmployerRequest extends Model
{
    protected function casts(): array { return ['decided_at' => 'datetime']; }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
}
