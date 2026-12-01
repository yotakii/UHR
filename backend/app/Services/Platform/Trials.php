<?php

namespace App\Services\Platform;

use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use App\Notifications\TrialMail;
use App\Services\Accounts\Invites;
use App\Support\Audit;
use App\Support\L;
use App\Support\Notify;
use App\Support\Settings;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * الحسابات التجريبية للشركات (قبل الموقع والتسجيل الذاتي): مدير المنصة يُنشئ شركة تجريبية بمدة،
 * يصل لمديرها رابط تفعيل، شريط «باقي N يوم» داخل النظام، تذكير قبل النهاية، ثم «قراءة فقط»، ثم قفل.
 * البيانات لا تُحذف أبداً، والتحويل لاشتراك يعيد كل شيء كما هو.
 */
class Trials
{
    public static function cfg(): array { return Settings::platformMerged('trial'); }

    /** @return array{0: Company, 1: ?string, 2: array} */
    public function create(array $d, User $by): array
    {
        $cfg = self::cfg();
        $days = (int) ($d['days'] ?? $cfg['days']);
        $sample = (bool) ($d['sample'] ?? $cfg['sample']);
        [$company, $link] = app(CompanyProvisioner::class)->create([
            'slug' => $d['slug'], 'name_ar' => $d['name_ar'], 'name_en' => $d['name_en'], 'status' => 'active', 'portal_enabled' => false, 'portal_review' => true,
            'trial_state' => 'trial', 'trial_started_at' => now(), 'trial_ends_at' => now()->addDays($days)->endOfDay(), 'trial_read_only_days' => (int) $cfg['read_only_days'],
            'trial_sample' => $sample, 'trial_contact' => $d['contact'] ?? null, 'trial_phone' => $d['phone'] ?? null, 'trial_note' => $d['note'] ?? null, 'trial_notified' => [], 'trial_by' => $by->id,
        ], $d['admin_email']);
        // التجربة تبدأ فوراً: لا بوابة تأسيس لدليل الترميز (تُفعَّل من الإعدادات عند الحاجة)
        Tenant::run($company, fn () => Settings::put('codes', [...Settings::get('codes'), 'gate' => false]));
        if ($sample) app(TrialSample::class)->fill($company);
        // حسابات جاهزة لكل دور (تحتاج البيانات التجريبية لأنها مربوطة بموظفيها)
        $accounts = $sample && ! empty($d['accounts']) ? app(TrialSample::class)->accounts($company, $d['accounts_password']) : [];
        Audit::record('platform.trial_created', $company, null, ['slug' => $company->slug, 'days' => $days, 'sample' => $sample, 'admin' => $d['admin_email'], 'accounts' => count($accounts)]);
        return [$company->refresh(), $link, $accounts];
    }

    public function extend(Company $c, int $days, string $reason): Company
    {
        $this->mustBeTrial($c);
        $max = (int) self::cfg()['max_extend_days'];
        if ($days < 1 || $days > $max) throw ApiException::field('days', L::t("التمديد من 1 إلى {$max} يوماً.", "Extend by 1 to {$max} days."), 'invalid_days');
        // التمديد يُحسب من النهاية الحالية، أو من اليوم إن كانت التجربة قد انتهت
        $base = $c->trial_ends_at->isFuture() ? $c->trial_ends_at : now();
        $before = $c->trial_ends_at->toIso8601String();
        $c->update(['trial_ends_at' => $base->copy()->addDays($days)->endOfDay(), 'trial_locked_at' => null, 'trial_extended_days' => $c->trial_extended_days + $days, 'trial_notified' => []]);
        Audit::record('platform.trial_extended', $c, ['ends_at' => $before], ['ends_at' => $c->trial_ends_at->toIso8601String(), 'days' => $days, 'reason' => $reason]);
        $this->tell($c, "مُدّدت الفترة التجريبية حتى {$c->trial_ends_at->toDateString()}.", "Your trial was extended until {$c->trial_ends_at->toDateString()}.", 'extended');
        return $c;
    }

    public function convert(Company $c, ?string $note): Company
    {
        $this->mustBeTrial($c);
        $c->update(['trial_state' => 'converted', 'trial_converted_at' => now(), 'trial_locked_at' => null]);
        Audit::record('platform.trial_converted', $c, null, ['note' => $note]);
        $this->tell($c, 'تم تفعيل اشتراككم في UHR — شكراً لثقتكم. كل بياناتكم محفوظة كما هي.', 'Your UHR subscription is active — thank you. All your data is kept as it was.', 'converted');
        return $c;
    }

    public function lock(Company $c, string $reason): Company
    {
        $this->mustBeTrial($c);
        $c->update(['trial_locked_at' => now()]);
        Audit::record('platform.trial_locked', $c, null, ['reason' => $reason]);
        return $c;
    }

    /** رابط تفعيل جديد لمدير الشركة إن لم يفعّل حسابه بعد */
    public function resend(Company $c): array
    {
        $admin = $this->admin($c);
        if (! $admin) throw new ApiException(L::t('لا يوجد مدير لهذه الشركة.', 'This company has no admin.'), 'no_admin', 404);
        if ($admin->isActivated()) throw new ApiException(L::t('فعّل المدير حسابه من قبل — يمكنه استعادة كلمة المرور من صفحة الدخول.', 'The admin already activated the account — they can reset the password from the sign-in page.'), 'already_active', 409);
        return ['email' => $admin->email, 'link' => app(Invites::class)->issue($admin, 'company')];
    }

    public function saveSettings(array $d): array
    {
        $before = self::cfg();
        $remind = array_values(array_unique(array_map('intval', $d['remind_days'] ?? [])));
        rsort($remind);
        Settings::putPlatform('trial', array_merge($before, array_intersect_key($d, $before), ['remind_days' => $remind]));
        Audit::record('platform.trial_settings', null, $before, self::cfg());
        return self::cfg();
    }

    /**
     * كل ساعة: تذكير قبل النهاية بالأيام المضبوطة، وإشعار عند بدء «قراءة فقط» وعند القفل — كل حدث مرة واحدة.
     * @return int عدد الإشعارات المرسلة
     */
    public function sweep(): int
    {
        $sent = 0; $cfg = self::cfg();
        foreach (Company::where('trial_state', 'trial')->whereNotNull('trial_ends_at')->get() as $c) {
            $status = $c->trialStatus();
            $done = $c->trial_notified ?? [];
            $key = null; $ar = $en = '';
            if ($status === 'trial') {
                $left = $c->trialDaysLeft();
                foreach ($cfg['remind_days'] as $n) if ($left <= $n && ! in_array("remind:{$n}", $done, true)) { $key = "remind:{$n}"; break; }
                if ($key) { $ar = "تنتهي الفترة التجريبية خلال {$left} ".($left === 1 ? 'يوم' : 'أيام')." ({$c->trial_ends_at->toDateString()}). للاستمرار تواصلوا مع فريق UHR."; $en = "Your trial ends in {$left} day(s) ({$c->trial_ends_at->toDateString()}). Contact the UHR team to continue."; }
            } elseif ($status === 'read_only' && ! in_array('read_only', $done, true)) {
                $key = 'read_only';
                $ar = "انتهت الفترة التجريبية — النظام الآن للعرض فقط حتى {$c->readOnlyUntil()->toDateString()}، ثم يُقفل. بياناتكم محفوظة."; $en = "Your trial has ended — the system is view-only until {$c->readOnlyUntil()->toDateString()}, then it locks. Your data is kept.";
            } elseif ($status === 'locked' && ! in_array('locked', $done, true)) {
                $key = 'locked';
                $ar = 'أُقفل حساب الشركة التجريبي. بياناتكم محفوظة، وللاستمرار تواصلوا مع فريق UHR.'; $en = 'Your trial account is locked. Your data is kept; contact the UHR team to continue.';
            }
            if (! $key) continue;
            // تُسجَّل قبل الإرسال حتى لا يتكرر الإشعار لو فشل البريد
            $c->update(['trial_notified' => [...$done, $key]]);
            $this->tell($c, $ar, $en, $key);
            $this->platformNotice("التجربة: {$c->name_ar} — ".match (true) { str_starts_with($key, 'remind') => 'تقترب من النهاية', $key === 'read_only' => 'انتهت (قراءة فقط)', default => 'أُقفلت' },
                "Trial: {$c->name_en} — ".match (true) { str_starts_with($key, 'remind') => 'ending soon', $key === 'read_only' => 'ended (view-only)', default => 'locked' });
            $sent++;
        }
        return $sent;
    }

    /** صف قائمة التجارب للوحة المنصة: الحالة والأيام والاستخدام، بلا أي بيانات من داخل الشركة */
    public function row(Company $c): array
    {
        $admin = $this->admin($c);
        $users = User::where('company_id', $c->id);
        $week = now()->subDays(7);
        // نشاط مستخدمي الشركة أنفسهم فقط (لا إنشاء المنصة للحساب ولا البيانات التجريبية)
        $ids = User::where('company_id', $c->id)->select('id');
        return $c->card() + [
            'id' => $c->id, 'state' => $c->trial_state, 'status' => $c->trial_state === 'converted' ? 'converted' : ($c->status === 'suspended' ? 'suspended' : $c->trialStatus()),
            'started_at' => $c->trial_started_at?->toIso8601String(), 'ends_at' => $c->trial_ends_at?->toIso8601String(), 'read_only_until' => $c->readOnlyUntil()?->toIso8601String(),
            'days_left' => $c->trialDaysLeft(),
            'extended_days' => $c->trial_extended_days, 'sample' => $c->trial_sample, 'contact' => $c->trial_contact, 'phone' => $c->trial_phone, 'note' => $c->trial_note,
            'converted_at' => $c->trial_converted_at?->toIso8601String(), 'locked_manually' => (bool) $c->trial_locked_at,
            'admin' => $admin ? ['email' => $admin->email, 'activated' => $admin->isActivated(), 'last_login_at' => $admin->last_login_at?->toIso8601String()] : null,
            'usage' => [
                'users' => (clone $users)->count(),
                'signed_in_7d' => (clone $users)->where('last_login_at', '>=', $week)->count(),
                'last_activity' => AuditLog::where('company_id', $c->id)->whereIn('user_id', $ids)->max('at'),
                'actions_7d' => AuditLog::where('company_id', $c->id)->whereIn('user_id', $ids)->where('at', '>=', $week)->count(),
                'employees' => Employee::allCompanies()->where('company_id', $c->id)->where('status', '!=', 'terminated')->count(),
            ],
        ];
    }

    public function admin(Company $c): ?User
    {
        return User::where('company_id', $c->id)->whereHas('roles', fn ($q) => $q->where('key', 'admin'))->orderBy('id')->first();
    }

    private function mustBeTrial(Company $c): void
    {
        if ($c->trial_state !== 'trial') throw new ApiException(L::t('هذه الشركة ليست تحت التجربة.', 'This company is not on a trial.'), 'not_trial', 409);
    }

    /** جرس لموارد الشركة البشرية + بريد لمدير الشركة */
    private function tell(Company $c, string $ar, string $en, string $kind): void
    {
        Tenant::run($c, fn () => Notify::hr($ar, $en, 'trial'));
        $admin = $this->admin($c);
        if ($admin?->isActivated()) DB::afterCommit(fn () => $admin->notify(new TrialMail($c, $ar, $en)));
    }

    private function platformNotice(string $ar, string $en): void
    {
        foreach (User::whereNull('company_id')->where('active', true)->whereHas('roles', fn ($q) => $q->where('key', 'platform_admin'))->pluck('id') as $uid)
            Notify::user($uid, $ar, $en, 'trials');
    }
}
