<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ملاحظة العميل: ترجمة تلقائية للسيرة الإنكليزية — حالة الترجمة والحقول التي مُلئت تلقائياً (لمراجعتها) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('talent_profiles', function (Blueprint $t) {
            $t->string('en_status', 10)->nullable();   // pending|running|done|failed
            $t->timestamp('en_at')->nullable();
            $t->jsonb('en_auto')->nullable();          // مفاتيح الحقول المترجمة تلقائياً
        });
    }

    public function down(): void
    {
        Schema::table('talent_profiles', fn (Blueprint $t) => $t->dropColumn(['en_status', 'en_at', 'en_auto']));
    }
};
