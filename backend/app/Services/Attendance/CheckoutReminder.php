<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Support\Notify;
use App\Support\Settings;

/**
 * تذكير بتسجيل الخروج (تقرير العميل 1.6): من سجّل دخوله اليوم ولم يسجّل خروجه بعد نهاية ورديته بـ checkout_remind_after دقيقة
 * يصله إشعار في النظام وعلى الجوال، مرة واحدة لليوم. نهاية الوردية بتوقيت فرعه، ويُضاف إليها الإضافي المعتمد لذلك اليوم.
 */
class CheckoutReminder
{
    public static function run(): int
    {
        $n = 0;
        // نطاق يومين يغطي فروق المناطق الزمنية، ثم يُطابق تاريخ اليوم محلياً لكل موظف
        $open = AttendanceDay::whereNotNull('in_at')->whereNull('out_at')->whereNull('checkout_reminded_at')
            ->whereBetween('date', [now()->subDay()->toDateString(), now()->addDay()->toDateString()])->get();
        if ($open->isEmpty()) return 0;
        $people = Employee::current()->whereIn('id', $open->pluck('employee_id'))->get()->keyBy('id');
        foreach ($open as $d) {
            if (! $e = $people->get($d->employee_id)) continue;
            $local = now()->setTimezone(WorkSchedules::tz($e));
            $date = $local->toDateString();
            if ($d->date->toDateString() !== $date) continue;
            $p = Settings::policy('terminal', $date);
            if (! ($p['checkout_remind'] ?? true)) continue;
            $end = (int) WorkSchedules::resolve($e, $date)['shift']['end'];
            $end += (int) OvertimeRequest::where('employee_id', $e->id)->where('status', 'approved')->whereDate('date', $date)->sum('minutes');
            $at = $end + (int) ($p['checkout_remind_after'] ?? 10);
            if ($at > 1439 || $local->hour * 60 + $local->minute < $at) continue;
            $d->update(['checkout_reminded_at' => now()]);
            $uid = User::where('employee_id', $e->id)->value('id');
            if (! $uid) continue;
            $h = sprintf('%02d:%02d', intdiv(min($end, 1439), 60), min($end, 1439) % 60);
            Notify::user($uid, "انتهى دوامك الساعة {$h} ولم تسجّل خروجك بعد. سجّل الخروج الآن كي لا يُحسب يومك ناقصاً.", "Your shift ended at {$h} and you have not checked out. Check out now so your day is not counted as incomplete.", 'my-attendance');
            $n++;
        }
        return $n;
    }
}
