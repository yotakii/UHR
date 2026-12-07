<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** UHR TALENT — «جواز الموهبة»: ملف مهني يملكه صاحبه (حساب عام بلا شركة) */
class TalentProfile extends Model
{
    protected function casts(): array
    {
        return ['dob' => 'date', 'education' => 'array', 'experience' => 'array', 'skills' => 'array', 'languages' => 'array', 'courses' => 'array',
            'projects' => 'array', 'preferences' => 'array', 'consents' => 'array', 'published_at' => 'datetime', 'premium_until' => 'datetime',
            'premium_alerted_at' => 'datetime', 'en_at' => 'datetime', 'en_auto' => 'array'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function premiumRequests(): HasMany { return $this->hasMany(TalentPremiumRequest::class)->latest('id'); }

    public function isPremium(): bool { return $this->premium_until && $this->premium_until->isFuture(); }
}
