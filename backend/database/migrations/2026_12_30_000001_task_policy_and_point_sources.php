<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** ملاحظات تقرير الاختبار V.01 (1.13، 3.1–3.6): مهمة واحدة لعدة موظفين، أثر التأخر على النقاط، ومصدر كل حركة نقاط */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_tasks', function (Blueprint $t) {
            $t->uuid('group_id')->nullable()->index();          // المهام المكلَّف بها أكثر من موظف معاً
            $t->boolean('late')->default(false);                // سُلّمت بعد موعدها
            $t->integer('points_base')->nullable();             // نقاط الأولوية قبل خصم التأخر
        });
        // الحركات القديمة بلا مصدر
        DB::table('point_logs')->whereNull('source')->whereNotNull('candidate_id')->update(['source' => 'referral', 'source_id' => DB::raw('candidate_id')]);
        DB::table('point_logs')->whereNull('source')->where(fn ($q) => $q->where('reason_ar', 'like', 'حجز نقاط%')->orWhere('reason_ar', 'like', 'إعادة نقاط%'))->update(['source' => 'store']);
        DB::table('point_logs')->whereNull('source')->where('reason_ar', 'like', 'مكافأة التقييم%')->update(['source' => 'award']);
    }

    public function down(): void
    {
        Schema::table('work_tasks', fn (Blueprint $t) => $t->dropColumn(['group_id', 'late', 'points_base']));
    }
};
