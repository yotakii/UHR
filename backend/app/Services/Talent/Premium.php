<?php

namespace App\Services\Talent;

use App\Exceptions\ApiException;
use App\Models\StoredFile;
use App\Models\TalentPremiumRequest;
use App\Models\TalentProfile;
use App\Models\User;
use App\Notifications\TalentMail;
use App\Support\Audit;
use App\Support\L;
use App\Support\Notify;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * «الظهور المميّز» (قرار المالك 30 تشرين الثاني 2026): صاحب الملف يختار باقة ويحوّل المبلغ إلى حساب بنكي ثابت (QR)،
 * يرفع الإيصال اختيارياً، فيصل إشعار لمشرفي المنصة؛ المشرف يثبّت الدفع يدوياً فيصبح الملف مميّزاً حتى نهاية المدة.
 * المميّز يظهر أولاً بشارة «مميّز» معلنة — لا يغيّر درجة المطابقة ولا يمنح شارة توثيق.
 */
class Premium
{
    /** الاشتراك متاح للطلب: مفعّل + حساب بنكي + باقة بمبلغ */
    public static function ready(?array $cfg = null): bool
    {
        $c = ($cfg ?? Passport::cfg())['premium'];
        return $c['enabled'] && trim((string) $c['bank']['account'].$c['bank']['iban']) !== '' && collect($c['packages'])->contains(fn ($p) => (float) $p['amount'] > 0);
    }

    public static function packages(): array
    {
        return array_values(array_filter(Passport::cfg()['premium']['packages'], fn ($p) => (float) $p['amount'] > 0));
    }

    /** ما يراه صاحب الملف: الباقات، بيانات الحساب، وجود QR، وطلباته */
    public static function client(TalentProfile $p): array
    {
        $c = Passport::cfg()['premium'];
        return ['ready' => self::ready(), 'packages' => self::packages(), 'remind_days' => (int) $c['remind_days'],
            'bank' => self::ready() ? $c['bank'] : null, 'qr' => self::ready() && $c['qr_file_id'] && StoredFile::whereKey($c['qr_file_id'])->exists() ? (int) $c['qr_file_id'] : null,
            'active' => $p->isPremium(), 'until' => $p->premium_until?->toIso8601String(),
            'requests' => $p->premiumRequests()->limit(20)->get()->map(fn ($r) => self::row($r, false))->all()];
    }

    public function request(TalentProfile $p, User $u, array $in, ?UploadedFile $receipt): TalentPremiumRequest
    {
        if (! self::ready()) throw new ApiException(L::t('الاشتراك المميّز غير متاح حالياً.', 'Featured listing is not available right now.'), 'premium_unavailable', 409);
        $d = Validator::make($in, ['package' => ['required', 'string', Rule::in(array_column(self::packages(), 'key'))], 'note' => ['nullable', 'string', 'max:500']])->validate();
        if ($receipt) Validator::make(['receipt' => $receipt], ['receipt' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120']])->validate();
        if ($p->premiumRequests()->where('status', 'pending')->exists()) throw new ApiException(L::t('لديك طلب اشتراك قيد المراجعة — انتظر تثبيت الدفع أو ألغِ الطلب.', 'You already have a request under review — wait for the payment check or cancel it.'), 'premium_pending', 409);
        $pkg = collect(self::packages())->firstWhere('key', $d['package']);
        $r = DB::transaction(fn () => TalentPremiumRequest::create(['talent_profile_id' => $p->id, 'user_id' => $u->id, 'package' => $pkg['key'],
            'package_label' => ['ar' => $pkg['ar'], 'en' => $pkg['en']], 'days' => (int) $pkg['days'], 'amount' => (float) $pkg['amount'], 'currency' => $pkg['currency'],
            'receipt_file_id' => $receipt ? Passport::store($receipt, 'talent/receipts', $u->id) : null, 'payer_note' => trim((string) ($d['note'] ?? '')) ?: null, 'status' => 'pending']));
        Audit::record('talent.premium_requested', $r, null, ['package' => $pkg['key'], 'amount' => $r->amount, 'currency' => $r->currency]);
        self::tellAdmins("طلب اشتراك مميّز جديد من {$p->name} — باقة {$pkg['ar']}".($receipt ? ' (مع إيصال)' : ''), "New featured-listing request from ".($p->name_en ?: $p->name)." — {$pkg['en']}".($receipt ? ' (receipt attached)' : ''), $r->id);
        return $r;
    }

    public function attach(TalentPremiumRequest $r, UploadedFile $receipt, ?string $note): TalentPremiumRequest
    {
        if ($r->status !== 'pending') throw new ApiException(L::t('الطلب ليس قيد المراجعة.', 'The request is not under review.'), 'premium_state', 409);
        Validator::make(['receipt' => $receipt], ['receipt' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120']])->validate();
        $r->update(['receipt_file_id' => Passport::store($receipt, 'talent/receipts', $r->user_id), 'payer_note' => trim((string) $note) ?: $r->payer_note]);
        $name = $r->profile?->name;
        self::tellAdmins("أرفق {$name} إيصال الدفع لطلب الاشتراك المميّز", "{$name} attached the payment receipt to the featured-listing request", $r->id);
        return $r->refresh();
    }

    public function cancel(TalentPremiumRequest $r): TalentPremiumRequest
    {
        if ($r->status !== 'pending') throw new ApiException(L::t('لا يمكن إلغاء طلب بعد مراجعته.', 'A reviewed request cannot be cancelled.'), 'premium_state', 409);
        $r->update(['status' => 'cancelled', 'decided_at' => now()]);
        Audit::record('talent.premium_cancelled', $r);
        return $r->refresh();
    }

    /** المشرف: تثبيت الدفع (يبدأ المميّز أو يُمدَّد من نهايته الحالية) أو الرفض بسبب */
    public function decide(TalentPremiumRequest $r, User $admin, array $in): TalentPremiumRequest
    {
        if ($r->status !== 'pending') throw new ApiException(L::t('تمت مراجعة هذا الطلب سابقاً.', 'This request was already reviewed.'), 'premium_state', 409);
        $d = Validator::make($in, ['decision' => ['required', Rule::in(['paid', 'rejected'])],
            'paid_amount' => ['required_if:decision,paid', 'nullable', 'numeric', 'min:0.01'], 'reference' => ['required_if:decision,paid', 'nullable', 'string', 'max:80'],
            'paid_on' => ['required_if:decision,paid', 'nullable', 'date', 'before_or_equal:today'], 'days' => ['nullable', 'integer', 'between:1,730'],
            'note' => ['required_if:decision,rejected', 'nullable', 'string', 'min:10', 'max:500']], [
            'note.required_if' => L::t('اكتب سبب الرفض (يصل لصاحب الطلب).', 'Write the reason (sent to the requester).'),
            'reference.required_if' => L::t('أدخل رقم الحوالة أو مرجع الدفع.', 'Enter the transfer or payment reference.'),
        ])->validate();
        $p = $r->profile()->with('user')->firstOrFail();
        return DB::transaction(function () use ($r, $admin, $d, $p) {
            if ($d['decision'] === 'paid') {
                $days = (int) ($d['days'] ?? $r->days);
                $start = $p->isPremium() ? $p->premium_until->copy() : now();
                $end = $start->copy()->addDays($days);
                $r->update(['status' => 'paid', 'paid_amount' => (float) $d['paid_amount'], 'reference' => trim($d['reference']), 'paid_on' => $d['paid_on'], 'days' => $days,
                    'starts_at' => $start, 'ends_at' => $end, 'decision_note' => trim((string) ($d['note'] ?? '')) ?: null, 'decided_by' => $admin->id, 'decided_at' => now()]);
                $p->update(['premium_until' => $end, 'premium_alerted_at' => null]);
                Audit::record('talent.premium_paid', $r, null, ['paid_amount' => $r->paid_amount, 'currency' => $r->currency, 'reference' => $r->reference, 'until' => $end->toDateString()]);
                $until = $end->toDateString();
                Notify::user($p->user_id, "تم تثبيت دفعتك وأصبح ملفك مميّزاً حتى {$until}", "Your payment was confirmed — your profile is featured until {$until}", 'talent');
                $p->user?->notify(new TalentMail('ملفك مميّز الآن · Your profile is featured',
                    ['title' => 'أصبح ملفك مميّزاً', 'body' => "ثبّتنا دفعتك لباقة «{$r->package_label['ar']}»، وسيظهر ملفك في مقدمة قوائم المرشحين بشارة «مميّز» حتى {$until}."],
                    ['title' => 'Your profile is now featured', 'body' => "We confirmed your payment for «{$r->package_label['en']}». Your profile appears first in candidate lists with a «Featured» badge until {$until}."]));
            } else {
                $r->update(['status' => 'rejected', 'decision_note' => trim($d['note']), 'decided_by' => $admin->id, 'decided_at' => now()]);
                Audit::record('talent.premium_rejected', $r, null, ['note' => $r->decision_note]);
                Notify::user($p->user_id, "لم يُثبَّت طلب الاشتراك المميّز: {$r->decision_note}", "Your featured-listing request was not confirmed: {$r->decision_note}", 'talent');
                $p->user?->notify(new TalentMail('طلب الاشتراك المميّز · Featured listing request',
                    ['title' => 'لم يُثبَّت طلب الاشتراك', 'body' => "راجعنا طلب الاشتراك المميّز ولم نتمكن من تثبيت الدفع: {$r->decision_note}"],
                    ['title' => 'Your request was not confirmed', 'body' => "We reviewed your featured-listing request and could not confirm the payment: {$r->decision_note}"]));
            }
            return $r->refresh();
        });
    }

    /** المشرف: إنهاء المميّز مبكراً بسبب (خطأ في التثبيت، استرداد…) */
    public function revoke(TalentProfile $p, User $admin, string $reason): TalentProfile
    {
        if (mb_strlen(trim($reason)) < 10) throw ApiException::field('reason', L::t('اكتب السبب (10 أحرف على الأقل).', 'Write the reason (at least 10 characters).'), 'reason_required');
        if (! $p->isPremium()) throw new ApiException(L::t('الملف ليس مميّزاً.', 'The profile is not featured.'), 'not_premium', 409);
        $before = $p->premium_until->toIso8601String();
        $p->update(['premium_until' => now()]);
        Audit::record('talent.premium_revoked', $p, ['premium_until' => $before], ['premium_until' => now()->toIso8601String(), 'reason' => trim($reason)]);
        Notify::user($p->user_id, 'انتهى الاشتراك المميّز لملفك: '.trim($reason), 'Your featured listing ended: '.trim($reason), 'talent');
        return $p->refresh();
    }

    /** تذكير قبل انتهاء المميّز بـ remind_days (أمر talent:sweep يومياً) */
    public function sweep(): int
    {
        $days = (int) Passport::cfg()['premium']['remind_days'];
        $n = 0;
        foreach (TalentProfile::with('user')->whereNull('premium_alerted_at')->where('premium_until', '>', now())->where('premium_until', '<=', now()->addDays($days))->get() as $p) {
            $until = $p->premium_until->toDateString();
            Notify::user($p->user_id, "ينتهي الاشتراك المميّز لملفك في {$until} — يمكنك التجديد من ملفك المهني", "Your featured listing ends on {$until} — you can renew from your profile", 'talent');
            $p->user?->notify(new TalentMail('اقتراب انتهاء الاشتراك المميّز · Featured listing ending',
                ['title' => 'يقترب انتهاء اشتراكك', 'body' => "ينتهي ظهور ملفك المميّز في {$until}. يمكنك التجديد من ملفك المهني."],
                ['title' => 'Your featured listing is ending', 'body' => "Your featured listing ends on {$until}. You can renew from your profile."]));
            $p->update(['premium_alerted_at' => now()]);
            $n++;
        }
        return $n;
    }

    private static function tellAdmins(string $ar, string $en, int $id): void
    {
        foreach (User::whereNull('company_id')->where('active', true)->whereHas('roles', fn ($q) => $q->where('key', 'platform_admin'))->pluck('id') as $uid) {
            Notify::user($uid, $ar, $en, "talent-premium:{$id}");
        }
    }

    public static function row(TalentPremiumRequest $r, bool $admin = true): array
    {
        $out = ['id' => $r->id, 'package' => $r->package, 'label' => $r->package_label, 'days' => $r->days, 'amount' => $r->amount, 'currency' => $r->currency,
            'status' => $r->status, 'receipt_file_id' => $r->receipt_file_id, 'note' => $r->payer_note, 'paid_amount' => $r->paid_amount, 'reference' => $r->reference,
            'paid_on' => $r->paid_on?->toDateString(), 'starts_at' => $r->starts_at?->toIso8601String(), 'ends_at' => $r->ends_at?->toIso8601String(),
            'decision_note' => $r->decision_note, 'decided_at' => $r->decided_at?->toIso8601String(), 'created_at' => $r->created_at?->toIso8601String()];
        if ($admin) {
            $p = $r->profile;
            $out += ['profile' => $p ? ['id' => $p->id, 'name' => $p->name, 'name_en' => $p->name_en, 'email' => $p->user?->email, 'phone' => $p->phone,
                'completeness' => $p->completeness, 'status' => $p->status, 'premium_until' => $p->premium_until?->toIso8601String()] : null,
                'decider' => $r->decider?->displayName('ar')];
        }
        return $out;
    }

    /** إعدادات المنصة: الباقات والحساب البنكي والتذكير */
    public function saveSettings(array $in): array
    {
        $d = Validator::make($in, [
            'enabled' => ['required', 'boolean'], 'min_age' => ['required', 'integer', 'between:15,30'], 'publish_min' => ['required', 'integer', 'between:20,100'],
            'delete_reasons' => ['sometimes', 'array', 'min:2', 'max:12'], 'delete_reasons.*.key' => ['required', 'regex:/^[a-z][a-z0-9_]{1,29}$/', 'distinct'],
            'delete_reasons.*.ar' => ['required', 'string', 'max:80'], 'delete_reasons.*.en' => ['required', 'string', 'max:80'],
            'skills' => ['present', 'array', 'max:200'], 'skills.*.ar' => ['required', 'string', 'max:60'], 'skills.*.en' => ['nullable', 'string', 'max:60'],
            'intro.block_contacts' => ['sometimes', 'boolean'], 'verify.required' => ['sometimes', 'boolean'], 'verify.hours' => ['sometimes', 'integer', 'between:1,336'], 'verify.purge_days' => ['sometimes', 'integer', 'between:1,90'],
            'premium.enabled' => ['required', 'boolean'], 'premium.remind_days' => ['required', 'integer', 'between:0,60'],
            'premium.packages' => ['present', 'array', 'max:8'], 'premium.packages.*.key' => ['required', 'regex:/^[a-z][a-z0-9_]{0,29}$/', 'distinct'],
            'premium.packages.*.ar' => ['required', 'string', 'max:60'], 'premium.packages.*.en' => ['required', 'string', 'max:60'],
            'premium.packages.*.days' => ['required', 'integer', 'between:1,730'], 'premium.packages.*.amount' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'premium.packages.*.currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'premium.bank.name' => ['nullable', 'string', 'max:120'], 'premium.bank.holder' => ['nullable', 'string', 'max:120'], 'premium.bank.account' => ['nullable', 'string', 'max:60'],
            'intro.expire_days' => ['required', 'integer', 'between:1,60'], 'intro.remind_hours' => ['required', 'integer', 'between:0,240'],
            'intro.block_days' => ['required', 'integer', 'between:0,365'], 'intro.salary_ratio' => ['required', 'numeric', 'between:0,10'],
            'intro.daily_views' => ['required', 'integer', 'between:1,10000'], 'intro.daily_intros' => ['required', 'integer', 'between:1,1000'], 'intro.open_registration' => ['required', 'boolean'],
            'commission.fee_model' => ['required', Rule::in(['percent', 'fixed'])], 'commission.fee_value' => ['required', 'numeric', 'min:0'], 'commission.cap' => ['nullable', 'numeric', 'min:0'],
            'commission.currency' => ['required', 'regex:/^[A-Z]{3}$/'], 'commission.protection_days' => ['required', 'integer', 'between:0,730'], 'commission.guarantee_days' => ['required', 'integer', 'between:0,365'],
            'commission.payment_days' => ['required', 'integer', 'between:0,180'],
            'reports.k_min' => ['nullable', 'integer', 'between:5,100'],
            'match.skills' => ['required', 'integer', 'between:0,100'], 'match.role' => ['required', 'integer', 'between:0,100'], 'match.degree' => ['required', 'integer', 'between:0,100'],
            'match.place' => ['required', 'integer', 'between:0,100'], 'match.languages' => ['required', 'integer', 'between:0,100'],
            'premium.bank.iban' => ['nullable', 'string', 'max:40'], 'premium.bank.note_ar' => ['nullable', 'string', 'max:500'], 'premium.bank.note_en' => ['nullable', 'string', 'max:500'],
        ])->validate();
        if (array_sum($d['match']) !== 100) throw ApiException::field('match', L::t('مجموع أوزان الملاءمة يجب أن يساوي 100.', 'Match weights must add up to 100.'), 'weights');
        // «سبب آخر» يبقى دائماً (يُطلب معه توضيح)
        if (isset($d['delete_reasons']) && ! in_array('other', array_column($d['delete_reasons'], 'key'), true)) throw ApiException::field('delete_reasons', L::t('يجب أن تبقى «سبب آخر» (الرمز other) ضمن الأسباب.', '«Another reason» (key other) must stay in the list.'), 'other_required');
        $before = Passport::cfg();
        $cfg = $before;
        if (isset($d['delete_reasons'])) $cfg['delete_reasons'] = array_map(fn ($r) => ['key' => $r['key'], 'ar' => trim($r['ar']), 'en' => trim($r['en'])], $d['delete_reasons']);
        $cfg['intro'] = ['expire_days' => (int) $d['intro']['expire_days'], 'remind_hours' => (int) $d['intro']['remind_hours'], 'block_days' => (int) $d['intro']['block_days'],
            'salary_ratio' => (float) $d['intro']['salary_ratio'], 'daily_views' => (int) $d['intro']['daily_views'], 'daily_intros' => (int) $d['intro']['daily_intros'], 'open_registration' => (bool) $d['intro']['open_registration'],
            'block_contacts' => (bool) ($d['intro']['block_contacts'] ?? $before['intro']['block_contacts'])];
        $cfg['verify'] = ['required' => (bool) ($d['verify']['required'] ?? $before['verify']['required']), 'hours' => (int) ($d['verify']['hours'] ?? $before['verify']['hours']),
            'purge_days' => (int) ($d['verify']['purge_days'] ?? $before['verify']['purge_days'])];
        $cfg['match'] = array_map('intval', $d['match']);
        if (isset($d['reports']['k_min'])) $cfg['reports'] = ['k_min' => (int) $d['reports']['k_min']];
        $c = $d['commission'];
        $cfg['commission'] = ['fee_model' => $c['fee_model'], 'fee_value' => (float) $c['fee_value'], 'cap' => (float) ($c['cap'] ?? 0), 'currency' => $c['currency'],
            'protection_days' => (int) $c['protection_days'], 'guarantee_days' => (int) $c['guarantee_days'], 'payment_days' => (int) $c['payment_days']];
        $cfg['enabled'] = (bool) $d['enabled']; $cfg['min_age'] = (int) $d['min_age']; $cfg['publish_min'] = (int) $d['publish_min'];
        $seen = []; $cfg['skills'] = [];
        foreach ($d['skills'] as $sk) { $ar = trim($sk['ar']); $k = mb_strtolower($ar); if ($ar === '' || isset($seen[$k])) continue; $seen[$k] = 1; $cfg['skills'][] = ['ar' => $ar, 'en' => trim((string) ($sk['en'] ?? ''))]; }
        $cfg['premium']['enabled'] = (bool) $d['premium']['enabled']; $cfg['premium']['remind_days'] = (int) $d['premium']['remind_days'];
        $cfg['premium']['packages'] = array_map(fn ($p) => ['key' => $p['key'], 'ar' => trim($p['ar']), 'en' => trim($p['en']), 'days' => (int) $p['days'], 'amount' => (float) $p['amount'], 'currency' => $p['currency']], $d['premium']['packages']);
        $cfg['premium']['bank'] = array_map(fn ($v) => trim((string) $v), array_merge($before['premium']['bank'], array_intersect_key($d['premium']['bank'] ?? [], $before['premium']['bank'])));
        Settings::putPlatform('talent', $cfg);
        Audit::record('platform.talent', null, $before, $cfg);
        return Passport::cfg();
    }

    public function setQr(?UploadedFile $f, User $admin): array
    {
        if ($f) Validator::make(['qr' => $f], ['qr' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:2048']])->validate();
        $cfg = Passport::cfg();
        $before = $cfg['premium']['qr_file_id'];
        $cfg['premium']['qr_file_id'] = $f ? Passport::store($f, 'talent/qr', $admin->id) : null;
        Settings::putPlatform('talent', $cfg);
        Audit::record('platform.talent_qr', null, ['qr_file_id' => $before], ['qr_file_id' => $cfg['premium']['qr_file_id']]);
        return Passport::cfg();
    }
}
