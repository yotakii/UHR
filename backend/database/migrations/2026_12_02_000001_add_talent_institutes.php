<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UHR TALENT (29c): المعاهد والجامعات (جهة بخطة institute)، الدفعات وقوائم الخريجين المستوردة،
 * روابط الدعوة، وطلبات التوثيق (V2 «موثّق من المعهد») وترشيح الأوائل.
 */
return new class extends Migration
{
    public function up(): void
    {
        // طلب تسجيل: جهة توظيف أو مؤسسة تعليمية
        Schema::table('talent_employer_requests', function (Blueprint $t) {
            $t->string('type', 20)->default('employer');       // employer | institution
            $t->string('inst_kind', 30)->nullable();            // university | institute_public | institute_private | training_center | tourism_school
        });

        Schema::create('talent_institutions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('kind', 30);
            $t->string('governorate', 20)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('talent_cohorts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('name', 160);
            $t->string('program', 160);
            $t->unsignedSmallInteger('year');
            $t->string('status', 20)->default('open');           // open | closed
            $t->string('invite_token', 40)->unique();
            $t->string('honors_rule', 300)->nullable();          // المعيار المعلن لترشيح الأوائل
            $t->string('honors_signed_name', 120)->nullable();
            $t->foreignId('honors_signed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('honors_signed_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('talent_cohort_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('talent_cohort_id')->constrained()->cascadeOnDelete();
            $t->string('student_no', 40);
            $t->string('name', 160);
            $t->string('major', 160);
            $t->string('degree', 20);
            $t->unsignedSmallInteger('grad_year')->nullable();
            $t->string('grade', 40)->nullable();
            $t->boolean('honors')->default(false);
            $t->foreignId('talent_profile_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('claimed_at')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'student_no']);
        });

        Schema::create('talent_verifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();       // المؤسسة التعليمية
            $t->foreignId('talent_profile_id')->constrained()->cascadeOnDelete();
            $t->jsonb('entry');                                                   // {degree, institution, major, year} كما طلب صاحب الملف توثيقه
            $t->string('student_no', 40);
            $t->foreignId('talent_cohort_member_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 20)->default('pending');                       // pending | verified | rejected | revoked | cancelled
            $t->boolean('honors')->default(false);
            $t->string('note', 500)->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index(['talent_profile_id', 'status']);
            $t->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['talent_verifications', 'talent_cohort_members', 'talent_cohorts', 'talent_institutions'] as $tb) Schema::dropIfExists($tb);
        Schema::table('talent_employer_requests', fn (Blueprint $t) => $t->dropColumn(['type', 'inst_kind']));
    }
};
