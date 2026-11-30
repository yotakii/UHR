<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** صاحب الملف حظر جهة: لا ترى ملفه ولا ترسل له طلبات */
class TalentBlock extends Model
{
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
}
