<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** تقرير العميل V.01 — الدفعة الثالثة: 1.6 تذكير تسجيل الخروج، 1.14 رفع السير الذاتية من ملفات الشركة */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_days', fn (Blueprint $t) => $t->timestamp('checkout_reminded_at')->nullable());
        // 1.4: بصمة المسمى (عربي|إنكليزي) الذي أكّد المستخدم أنه صحيح — لا يعود إلى قائمة المراجعة ما لم يتغيّر
        foreach (['employees', 'job_openings', 'code_items'] as $x) Schema::table($x, fn (Blueprint $t) => $t->char('title_ok', 32)->nullable());
        Schema::create('cv_uploads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('file_id')->nullable()->constrained('files')->nullOnDelete();
            $t->char('hash', 64);
            $t->string('name', 190);
            $t->string('email', 190)->nullable();
            $t->string('mobile', 40)->nullable();
            $t->string('city', 80)->nullable();
            $t->string('major', 150)->nullable();
            $t->string('last_position', 150)->nullable();
            $t->unsignedTinyInteger('degree_level')->nullable();
            $t->unsignedTinyInteger('years_exp')->nullable();
            $t->string('note', 500)->nullable();
            $t->longText('text')->nullable();
            $t->string('status', 10)->default('active');   // active | archived
            $t->timestamp('archived_at')->nullable();
            $t->foreignId('candidate_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'hash']);
            $t->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cv_uploads');
        foreach (['employees', 'job_openings', 'code_items'] as $x) Schema::table($x, fn (Blueprint $t) => $t->dropColumn('title_ok'));
        Schema::table('attendance_days', fn (Blueprint $t) => $t->dropColumn('checkout_reminded_at'));
    }
};
