<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب تسجيل جهة توظيف من البوابة — تعتمده المنصة فتُنشأ الجهة (plan = talent) */
class TalentEmployerRequest extends Model
{
    /** المراحل التي ما زال الطلب فيها مفتوحاً (تمنع طلباً ثانياً بنفس البريد) */
    public const OPEN = ['pending', 'reviewing', 'info'];

    protected function casts(): array { return ['decided_at' => 'datetime', 'reviewing_at' => 'datetime', 'info_requested_at' => 'datetime', 'info_replied_at' => 'datetime']; }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
}
