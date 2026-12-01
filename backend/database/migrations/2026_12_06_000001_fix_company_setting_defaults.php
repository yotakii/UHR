<?php

use App\Models\Company;
use App\Services\Platform\CompanyDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** الشركات الجديدة ورثت نطاق بريد الفرادة ورابط توظيفها وبادئة نماذجها — تُصحَّح لكل شركة غير الفرادة ما دامت بقيم الفرادة */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Company::where('slug', '!=', 'uniqueness')->get() as $c) {
            $row = DB::table('settings')->where('company_id', $c->id)->where('key', 'company')->first();
            if (! $row) continue;
            $v = json_decode($row->value, true) ?: [];
            $changed = false;
            if (($v['domain'] ?? '') === 'uniqueness.sy') { $v['domain'] = ''; $changed = true; }
            if (($v['careers_url'] ?? '') === 'https://careers.uniqueness.sy') { $v['careers_url'] = ''; $changed = true; }
            if (($v['form_prefix'] ?? '') === 'Uniqueness-HR-01') {
                $prefix = CompanyDefaults::formPrefix($c);
                $v['form_prefix'] = $prefix; $changed = true;
                $word = explode('-', $prefix)[0];
                foreach (DB::table('form_templates')->where('company_id', $c->id)->where('ref', 'like', 'Uniqueness-%')->get(['id', 'ref']) as $f)
                    DB::table('form_templates')->where('id', $f->id)->update(['ref' => $word.substr($f->ref, strlen('Uniqueness'))]);
            }
            if (! $changed) continue;
            DB::table('settings')->where('id', $row->id)->update(['value' => json_encode($v, JSON_UNESCAPED_UNICODE)]);
            \Illuminate\Support\Facades\Cache::forget("settings:{$c->id}:company");
        }
    }

    public function down(): void {}
};
