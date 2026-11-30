<?php

namespace App\Models;

/** نافذة توظيف لدفعات مؤسسة تعليمية (29e): تواريخ، قطاعات، ووصول مبكر معلن لجهات شريكة */
class TalentWindow extends Model
{
    use Concerns\BelongsToCompany;
    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'cohort_ids' => 'array', 'sectors' => 'array', 'partner_ids' => 'array',
            'early_notified_at' => 'datetime', 'opened_notified_at' => 'datetime'];
    }
}
