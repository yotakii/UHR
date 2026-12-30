<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** مهمة عمل (ملاحظتا 61/62): مكلَّف، أولوية، موعد، تقدّم، واعتماد الإنجاز من المكلِّف — ونقاط عند الإنجاز */
class WorkTask extends Model
{
    use Concerns\BelongsToCompany;

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];
    public const STATUSES = ['todo', 'in_progress', 'review', 'done', 'cancelled'];

    protected static function booted(): void
    {
        // المكلِّف والمكلَّف قد يكونان على بوابة الموظف (بلا قناة الشركة): نُعلمهما بالتغيير على قناتيهما لتتحدث الشاشة المفتوحة فوراً
        static::saved(fn (self $t) => $t->tellPeople());
        static::deleted(fn (self $t) => $t->tellPeople());
    }

    public function tellPeople(): void
    {
        $assignee = $this->employee_id ? User::where('employee_id', $this->employee_id)->value('id') : null;
        \App\Support\Realtime::users([$this->created_by, $assignee], 'work_tasks');
    }

    /** كل نسخ المهمة المكلَّف بها أكثر من موظف (ومنها هذه) */
    public function siblings(): HasMany { return $this->hasMany(self::class, 'group_id', 'group_id')->orderBy('id'); }

    protected function casts(): array { return ['late' => 'boolean', 'due_on' => 'date', 'started_at' => 'datetime', 'submitted_at' => 'datetime', 'completed_at' => 'datetime', 'alerted_at' => 'datetime']; }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function kpi(): BelongsTo { return $this->belongsTo(Kpi::class); }
    public function comments(): HasMany { return $this->hasMany(WorkTaskComment::class)->orderBy('id'); }
}
