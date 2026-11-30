<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UHR TALENT (29a): «جواز الموهبة» — ملف مهني يملكه صاحبه (حساب المتقدم العام، بلا شركة)،
 * وطلبات «الظهور المميّز» بدفع يدوي يثبّته مشرف المنصة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('status', 20)->default('draft');          // draft | published | paused
            $t->unsignedTinyInteger('step')->default(1);         // آخر خطوة وصلها في المعالج
            $t->unsignedTinyInteger('completeness')->default(0);
            $t->string('name', 120);
            $t->string('name_en', 120)->nullable();
            $t->string('headline', 160)->nullable();
            $t->string('headline_en', 160)->nullable();
            $t->text('about')->nullable();
            $t->string('phone', 30)->nullable();
            $t->date('dob')->nullable();                          // للتحقق من العمر فقط — لا يظهر لأحد ولا يدخل المطابقة
            $t->string('governorate', 20)->nullable();            // رمز من قائمة المحافظات
            $t->string('city', 80)->nullable();
            $t->string('linkedin', 200)->nullable();
            $t->jsonb('education')->nullable();
            $t->jsonb('experience')->nullable();
            $t->jsonb('skills')->nullable();
            $t->jsonb('languages')->nullable();
            $t->jsonb('courses')->nullable();
            $t->jsonb('projects')->nullable();
            $t->jsonb('preferences')->nullable();                 // الوظائف، القطاعات، المحافظات، الانتقال، العقود، الراتب المتوقع (خاص)
            $t->jsonb('consents')->nullable();                    // profile | showcase | marketing => {at, version} أو null
            $t->foreignId('photo_file_id')->nullable()->constrained('files')->nullOnDelete();
            $t->foreignId('cv_file_id')->nullable()->constrained('files')->nullOnDelete();
            $t->timestamp('published_at')->nullable();
            $t->timestamp('premium_until')->nullable();
            $t->timestamp('premium_alerted_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'premium_until']);
        });

        Schema::create('talent_premium_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('talent_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('package', 30);
            $t->jsonb('package_label');                           // {ar, en} وقت الطلب
            $t->unsignedSmallInteger('days');
            $t->decimal('amount', 14, 2);
            $t->string('currency', 3);
            $t->foreignId('receipt_file_id')->nullable()->constrained('files')->nullOnDelete();
            $t->string('payer_note', 500)->nullable();
            $t->string('status', 20)->default('pending');         // pending | paid | rejected | cancelled
            $t->decimal('paid_amount', 14, 2)->nullable();
            $t->string('reference', 80)->nullable();
            $t->date('paid_on')->nullable();
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_premium_requests');
        Schema::dropIfExists('talent_profiles');
    }
};
