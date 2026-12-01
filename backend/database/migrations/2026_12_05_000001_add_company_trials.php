<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الحسابات التجريبية للشركات: شركة تُنشأ من لوحة المنصة بمدة تجربة، ثم «قراءة فقط» لمهلة، ثم تُقفل — البيانات لا تُحذف.
 * trial_state: null = شركة عادية · trial = تحت التجربة (الحالة الفعلية تُحسب من التواريخ) · converted = حُوّلت لاشتراك.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->string('trial_state', 12)->nullable()->index();
            $t->timestamp('trial_started_at')->nullable();
            $t->timestamp('trial_ends_at')->nullable();
            $t->unsignedSmallInteger('trial_read_only_days')->nullable();
            $t->timestamp('trial_locked_at')->nullable();      // قفل يدوي قبل الموعد
            $t->unsignedSmallInteger('trial_extended_days')->default(0);
            $t->boolean('trial_sample')->default(false);
            $t->string('trial_contact', 150)->nullable();
            $t->string('trial_phone', 40)->nullable();
            $t->text('trial_note')->nullable();
            $t->jsonb('trial_notified')->nullable();           // مفاتيح التذكيرات المرسلة
            $t->timestamp('trial_converted_at')->nullable();
            $t->foreignId('trial_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->dropConstrainedForeignId('trial_by');
            $t->dropColumn(['trial_state', 'trial_started_at', 'trial_ends_at', 'trial_read_only_days', 'trial_locked_at', 'trial_extended_days', 'trial_sample', 'trial_contact', 'trial_phone', 'trial_note', 'trial_notified', 'trial_converted_at']);
        });
    }
};
