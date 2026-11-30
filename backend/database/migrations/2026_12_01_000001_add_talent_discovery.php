<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UHR TALENT (29b): اكتشاف المواهب لجهات التوظيف وطلبات التعارف (العرض المعكوس)،
 * سجل التعارف الإلحاقي بسلسلة Hash، القوائم المختصرة، سجل المشاهدات، حظر الجهات، وتسجيل جهات التوظيف من البوابة.
 */
return new class extends Migration
{
    public function up(): void
    {
        // full = كل وحدات UHR · talent = جهة توظيف عبر UHR TALENT فقط (الوظائف، المتقدمون، اكتشاف المواهب، المستخدمون، الإعدادات)
        Schema::table('companies', fn (Blueprint $t) => $t->string('plan', 20)->default('full'));

        Schema::create('talent_intros', function (Blueprint $t) {
            $t->id();
            $t->string('ref', 30)->unique();                       // INT-2026-00001
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('talent_profile_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('job_opening_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('contract', 20);
            $t->string('governorate', 20)->nullable();
            $t->decimal('salary_min', 14, 2);
            $t->decimal('salary_max', 14, 2);
            $t->string('currency', 3);
            $t->date('start_on')->nullable();
            $t->text('message');
            $t->string('status', 20)->default('sent');             // sent | viewed | accepted | declined | expired | withdrawn
            $t->string('decline_code', 30)->nullable();
            $t->string('decline_note', 500)->nullable();
            $t->timestamp('viewed_at')->nullable();
            $t->timestamp('responded_at')->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('reminded_at')->nullable();
            $t->jsonb('snapshot');                                  // البطاقة المجهولة كما رأتها الجهة
            $t->string('snapshot_hash', 64);
            $t->foreignId('candidate_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['talent_profile_id', 'status']);
            $t->index(['company_id', 'status']);
        });

        // سجل التعارف: إلحاقي فقط، كل قيد يحمل Hash القيد السابق (كشف العبث)
        Schema::create('talent_ledger', function (Blueprint $t) {
            $t->id();
            $t->foreignId('talent_intro_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('talent_profile_id')->nullable();
            $t->string('event', 30);
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->jsonb('payload');
            $t->string('payload_hash', 64);
            $t->string('prev_hash', 64)->nullable();
            $t->string('hash', 64);
            $t->timestamp('at');
            $t->index(['company_id', 'talent_profile_id']);
        });

        Schema::create('talent_shortlists', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('talent_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note', 1000)->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'talent_profile_id']);
        });

        Schema::create('talent_views', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('talent_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->date('on');
            $t->timestamp('at');
            $t->unique(['company_id', 'talent_profile_id', 'on']);
        });

        Schema::create('talent_blocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('talent_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['talent_profile_id', 'company_id']);
        });

        // طلبات تسجيل جهات التوظيف من البوابة (تُعتمد من المنصة فتُنشأ الجهة وحساب مديرها برابط تفعيل)
        Schema::create('talent_employer_requests', function (Blueprint $t) {
            $t->id();
            $t->string('name_ar', 160);
            $t->string('name_en', 160)->nullable();
            $t->string('sector', 80);
            $t->string('governorate', 20);
            $t->string('cr_no', 60);
            $t->string('website', 200)->nullable();
            $t->string('contact_name', 120);
            $t->string('contact_title', 120)->nullable();
            $t->string('email', 160);
            $t->string('phone', 30);
            $t->foreignId('doc_file_id')->nullable()->constrained('files')->nullOnDelete();
            $t->text('note')->nullable();
            $t->string('status', 20)->default('pending');           // pending | approved | rejected
            $t->string('decision_note', 500)->nullable();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index('status');
        });
    }

    public function down(): void
    {
        foreach (['talent_employer_requests', 'talent_blocks', 'talent_views', 'talent_shortlists', 'talent_ledger', 'talent_intros'] as $tb) Schema::dropIfExists($tb);
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn('plan'));
    }
};
