<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** UHR TALENT (29a): إشعارات الجرس لحسابات بلا شركة (مشرف المنصة، صاحب الملف المهني) — company_id اختياري */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE notices ALTER COLUMN company_id DROP NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DELETE FROM notices WHERE company_id IS NULL');
        DB::statement('ALTER TABLE notices ALTER COLUMN company_id SET NOT NULL');
    }
};
