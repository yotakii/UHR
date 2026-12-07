<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ملاحظات العميل على UHR TALENT (ديسمبر 2026):
 * - تأكيد بريد حساب الملف المهني قبل أول دخول (الحسابات الموجودة تُعدّ مؤكدة).
 * - النبذة بالإنكليزية للسيرة الإنكليزية (بقية النصوص الإنكليزية داخل عناصر jsonb).
 * - رقم مرجعي ومراحل متابعة لطلبات تسجيل الجهات والمعاهد (مراجعة، طلب معلومات، رد الجهة).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->timestamp('email_verified_at')->nullable();
            $t->string('email_verify_hash', 64)->nullable()->index();
            $t->timestamp('email_verify_expires_at')->nullable();
            $t->string('email_verify_after', 200)->nullable();
        });
        Schema::table('talent_profiles', fn (Blueprint $t) => $t->text('about_en')->nullable());
        Schema::table('talent_employer_requests', function (Blueprint $t) {
            $t->string('ref', 30)->nullable()->unique();
            $t->timestamp('reviewing_at')->nullable();
            $t->string('info_note', 1000)->nullable();
            $t->timestamp('info_requested_at')->nullable();
            $t->text('info_reply')->nullable();
            $t->foreignId('info_file_id')->nullable()->constrained('files')->nullOnDelete();
            $t->timestamp('info_replied_at')->nullable();
        });
        DB::table('talent_employer_requests')->orderBy('id')->get(['id', 'created_at'])->each(fn ($r) => DB::table('talent_employer_requests')->where('id', $r->id)
            ->update(['ref' => sprintf('REG-%s-%05d', substr((string) $r->created_at, 0, 4), $r->id)]));
        // اللغات القديمة (نص حر) ← رمز ثابت حين يُعرف الاسم
        DB::table('talent_profiles')->whereNotNull('languages')->orderBy('id')->get(['id', 'languages'])->each(function ($p) {
            $langs = json_decode($p->languages, true) ?: [];
            foreach ($langs as &$l) if (empty($l['code'])) { $code = \App\Services\Talent\Terms::langCode($l['lang'] ?? null); $l['code'] = $code; if ($code) $l['lang'] = \App\Services\Talent\Terms::LANGS[$code][0]; }
            DB::table('talent_profiles')->where('id', $p->id)->update(['languages' => json_encode($langs, JSON_UNESCAPED_UNICODE)]);
        });
    }

    public function down(): void
    {
        Schema::table('talent_employer_requests', function (Blueprint $t) {
            $t->dropConstrainedForeignId('info_file_id');
            $t->dropColumn(['ref', 'reviewing_at', 'info_note', 'info_requested_at', 'info_reply', 'info_replied_at']);
        });
        Schema::table('talent_profiles', fn (Blueprint $t) => $t->dropColumn('about_en'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['email_verified_at', 'email_verify_hash', 'email_verify_expires_at', 'email_verify_after']));
    }
};
