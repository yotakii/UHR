<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** شركة على المنصة: Atmata (المالكة) والشركات العميلة — SRS §10.3، §10.15 */
class Company extends Model
{
    protected function casts(): array
    {
        return ['portal_enabled' => 'boolean', 'portal_review' => 'boolean', 'is_platform' => 'boolean', 'trial_sample' => 'boolean', 'trial_notified' => 'array',
            'trial_started_at' => 'datetime', 'trial_ends_at' => 'datetime', 'trial_locked_at' => 'datetime', 'trial_converted_at' => 'datetime'];
    }

    public function jobs(): HasMany { return $this->hasMany(JobOpening::class); }
    public function users(): HasMany { return $this->hasMany(User::class); }

    public function active(): bool { return $this->status === 'active'; }

    /** حالة التجربة الفعلية من التواريخ: null (شركة عادية أو محوّلة) · trial · read_only · locked */
    public function trialStatus(): ?string
    {
        if ($this->trial_state !== 'trial' || ! $this->trial_ends_at) return null;
        if ($this->trial_locked_at) return 'locked';
        if (now()->lt($this->trial_ends_at)) return 'trial';
        return now()->lt($this->readOnlyUntil()) ? 'read_only' : 'locked';
    }

    public function readOnlyUntil(): ?\Illuminate\Support\Carbon
    {
        return $this->trial_ends_at?->copy()->addDays((int) ($this->trial_read_only_days ?? 0));
    }

    /** أيام تقويمية حتى يوم النهاية (يوم النهاية نفسه = 1) */
    public function trialDaysLeft(): int
    {
        return $this->trialStatus() === 'trial' ? max(1, (int) now()->startOfDay()->diffInDays($this->trial_ends_at->copy()->startOfDay())) : 0;
    }

    /** ما تحتاجه الواجهة لشريط التجربة وشاشة القفل */
    public function trialInfo(): ?array
    {
        $s = $this->trialStatus();
        if (! $s) return null;
        $cfg = \App\Support\Settings::platformMerged('trial');
        return ['status' => $s, 'ends_at' => $this->trial_ends_at->toIso8601String(), 'read_only_until' => $this->readOnlyUntil()->toIso8601String(),
            'days_left' => $this->trialDaysLeft(),
            'contact' => ['ar' => $cfg['contact_ar'], 'en' => $cfg['contact_en'], 'email' => $cfg['contact_email'], 'phone' => $cfg['contact_phone']]];
    }

    /** شكل الشركة للواجهة العامة */
    public function card(): array
    {
        return [
            'slug' => $this->slug, 'name' => ['ar' => $this->name_ar, 'en' => $this->name_en],
            'short' => ['ar' => $this->short_ar ?: $this->name_ar, 'en' => $this->short_en ?: $this->name_en],
            'brand_latin' => $this->brand_latin, 'brand_color' => $this->brand_color, 'logo' => $this->logo_path ? '/api/public/companies/'.$this->slug.'/logo?v='.$this->updated_at?->timestamp : null,
        ];
    }
}
