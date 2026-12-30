<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سيرة ذاتية رفعتها الشركة من ملفاتها (تقرير العميل 1.14) — لا تُدقَّق تلقائياً كي لا يُنسخ نص السيرة إلى سجل التدقيق */
class CvUpload extends Model
{
    use Concerns\BelongsToCompany;

    protected bool $audit = false;

    protected function casts(): array { return ['archived_at' => 'datetime', 'degree_level' => 'integer', 'years_exp' => 'integer']; }
    public function file(): BelongsTo { return $this->belongsTo(StoredFile::class, 'file_id'); }
    public function candidate(): BelongsTo { return $this->belongsTo(Candidate::class); }
    public function uploader(): BelongsTo { return $this->belongsTo(User::class, 'uploaded_by'); }
}
