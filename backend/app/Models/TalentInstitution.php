<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** مؤسسة تعليمية على UHR TALENT (29c) — جهة بخطة institute */
class TalentInstitution extends Model
{
    protected function casts(): array { return ['active' => 'boolean']; }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
}
