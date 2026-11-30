<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UHR TALENT (29d): اتفاقية لكل جهة (نموذج الرسوم، السقف، فترة الحماية والضمان)، التوظيفات الناتجة عن تعارف مقبول،
 * الرسوم (عمولة التوظيف) بتحصيل يدوي، ومتابعة الاستمرار 30/90/180 مع ضمان الاستبدال.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_agreements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('fee_model', 20);                 // percent (من الراتب السنوي) | fixed
            $t->decimal('fee_value', 14, 2);
            $t->decimal('cap', 14, 2)->nullable();       // سقف الرسم (0/null = بلا سقف)
            $t->string('currency', 3);
            $t->unsignedSmallInteger('protection_days');
            $t->unsignedSmallInteger('guarantee_days');
            $t->string('note', 500)->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('talent_placements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('talent_intro_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('talent_profile_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('candidate_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $t->string('source', 20);                      // hire (قرار التعيين في UHR) | manual (سجّلته المنصة)
            $t->decimal('monthly_salary', 14, 2);
            $t->string('salary_currency', 3);
            $t->date('start_date');
            $t->boolean('protected');                      // التوظيف داخل فترة الحماية
            $t->jsonb('agreement');                        // نسخة الاتفاقية وقت التوظيف
            $t->jsonb('evidence')->nullable();             // توقيع العرض، رقم قرار التعيين، ملاحظة المنصة
            $t->string('status', 20)->default('active');   // active | completed | left_early
            $t->jsonb('checkpoints')->nullable();           // {30: {at, active}, 90: …, 180: …}
            $t->date('left_on')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('talent_fees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('talent_placement_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('ref', 30)->unique();               // FEE-2026-00001
            $t->decimal('basis', 14, 2)->nullable();       // الراتب السنوي بعملة الاتفاقية
            $t->decimal('amount', 14, 2)->nullable();
            $t->string('currency', 3);
            $t->jsonb('fx')->nullable();                    // {from, rate, date}
            $t->string('status', 20);                      // needs_rate | due | invoiced | paid | credited | waived
            $t->string('invoice_no', 60)->nullable();
            $t->date('due_on')->nullable();
            $t->decimal('paid_amount', 14, 2)->nullable();
            $t->string('paid_reference', 80)->nullable();
            $t->date('paid_on')->nullable();
            $t->string('note', 500)->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('status');
        });
    }

    public function down(): void
    {
        foreach (['talent_fees', 'talent_placements', 'talent_agreements'] as $tb) Schema::dropIfExists($tb);
    }
};
