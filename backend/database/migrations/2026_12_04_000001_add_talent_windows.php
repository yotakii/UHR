<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UHR TALENT (29e): نوافذ التوظيف لدفعات المؤسسة (تواريخ، قطاعات، وصول مبكر معلن لشركاء)،
 * وتقييمات الكفاءة V3 التي تسجّلها المؤسسة لخريجيها الموثّقين.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_windows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();     // المؤسسة التعليمية
            $t->string('title', 160);
            $t->text('description')->nullable();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->jsonb('cohort_ids');
            $t->jsonb('sectors')->nullable();
            $t->unsignedSmallInteger('early_days')->default(0);                 // وصول مبكر للشركاء قبل البداية
            $t->jsonb('partner_ids')->nullable();                                // جهات التوظيف الشريكة (معلنة)
            $t->string('status', 20)->default('draft');                         // draft | published | closed
            $t->timestamp('early_notified_at')->nullable();
            $t->timestamp('opened_notified_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'starts_on', 'ends_on']);
        });

        Schema::create('talent_assessments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();     // المؤسسة المقيِّمة
            $t->foreignId('talent_profile_id')->constrained()->cascadeOnDelete();
            $t->string('skill', 80);
            $t->unsignedTinyInteger('score');                                    // 0..100
            $t->boolean('passed');
            $t->date('assessed_on');
            $t->string('note', 300)->nullable();
            $t->string('status', 20)->default('valid');                         // valid | revoked
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['talent_profile_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_assessments');
        Schema::dropIfExists('talent_windows');
    }
};
