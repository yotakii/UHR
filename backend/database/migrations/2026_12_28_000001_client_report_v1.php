<?php

use App\Models\ApprovalChain;
use App\Services\Workflow\Workflow;
use App\Support\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تقرير العميل الأول (28 كانون الأول 2026):
 * 1.8 مستوى قرار التعيين F-31 لكل حاملي الدور لا لأول حساب فقط · 1.10/2.7 تحويل خطوة اعتماد عالقة · 1.12 اعتماد عرض العمل قبل إرساله (سلسلة offer).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_steps', function (Blueprint $t) {
            $t->foreignId('transferred_from')->nullable()->after('delegate_for')->constrained('users')->nullOnDelete();
            $t->foreignId('transferred_by')->nullable()->after('transferred_from')->constrained('users')->nullOnDelete();   // null مع transferred_from = تحويل آلي بتغيير المدير
            $t->text('transfer_note')->nullable()->after('transferred_by');
        });
        Schema::table('appointment_approvals', function (Blueprint $t) {
            $t->string('role_key', 30)->nullable()->after('level');
            $t->foreignId('deputy_id')->nullable()->after('approver_id')->constrained('users')->nullOnDelete();
        });
        Schema::table('offer_approvals', function (Blueprint $t) {
            $t->text('reason')->nullable()->change();
            $t->boolean('over_budget')->default(true)->after('reason');
        });

        foreach (DB::table('companies')->pluck('id') as $company) Tenant::run($company, function () use ($company) {
            ApprovalChain::firstOrCreate(['type' => 'offer'], ['levels' => Workflow::OFFER_CHAIN]);
            // القرارات المفتوحة: كان المستوى مربوطاً بأول حساب يحمل الدور فلا يراه بقية حامليه ← يُفك إلا إن سمّته السلسلة
            $levels = ApprovalChain::where('type', 'appointment')->value('levels') ?? [];
            $open = DB::table('appointments')->join('candidates', 'candidates.id', '=', 'appointments.candidate_id')->where('candidates.company_id', $company)->pluck('appointments.id');
            foreach ($levels as $i => $lv) {
                DB::table('appointment_approvals')->whereIn('appointment_id', $open)->where('level', $i + 1)->where('status', 'pending')
                    ->update(['role_key' => $lv['role_key'] ?? null, 'deputy_id' => $lv['deputy_id'] ?? null] + (empty($lv['user_id']) ? ['approver_id' => null, 'approver_name' => $lv['role_ar']] : []));
            }
        });
    }

    public function down(): void
    {
        Schema::table('offer_approvals', fn (Blueprint $t) => $t->dropColumn('over_budget'));
        Schema::table('appointment_approvals', function (Blueprint $t) { $t->dropConstrainedForeignId('deputy_id'); $t->dropColumn('role_key'); });
        Schema::table('request_steps', function (Blueprint $t) { $t->dropConstrainedForeignId('transferred_from'); $t->dropConstrainedForeignId('transferred_by'); $t->dropColumn('transfer_note'); });
        DB::table('approval_chains')->where('type', 'offer')->delete();
    }
};
