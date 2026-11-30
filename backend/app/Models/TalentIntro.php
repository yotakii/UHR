<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب تعارف من جهة توظيف لصاحب ملف مهني (29b) — الهوية لا تنكشف إلا بقبوله، ولتلك الجهة وحدها */
class TalentIntro extends Model
{
    use Concerns\BelongsToCompany;

    public const OPEN = ['sent', 'viewed'];

    protected function casts(): array
    {
        return ['salary_min' => 'float', 'salary_max' => 'float', 'start_on' => 'date', 'viewed_at' => 'datetime', 'responded_at' => 'datetime',
            'expires_at' => 'datetime', 'reminded_at' => 'datetime', 'snapshot' => 'array'];
    }

    public function profile(): BelongsTo { return $this->belongsTo(TalentProfile::class, 'talent_profile_id'); }
    public function jobOpening(): BelongsTo { return $this->belongsTo(JobOpening::class); }
    public function sender(): BelongsTo { return $this->belongsTo(User::class, 'sent_by'); }
    public function candidate(): BelongsTo { return $this->belongsTo(Candidate::class); }
    public function placement(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(TalentPlacement::class); }
}
