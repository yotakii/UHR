<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ملاحظة العميل: الكنية حقل مستقل في الملف المهني وتظهر في السيرة (الاسم الكامل = الاسم + الكنية) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('talent_profiles', fn (Blueprint $t) => $t->string('family_name', 60)->nullable()->after('name'));
    }

    public function down(): void
    {
        Schema::table('talent_profiles', fn (Blueprint $t) => $t->dropColumn('family_name'));
    }
};
