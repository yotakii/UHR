<?php

namespace App\Services\Platform;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AttendanceDay;
use App\Models\Candidate;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobOpening;
use App\Models\Location;
use App\Models\Policy;
use App\Services\Attendance\DayCalc;
use App\Support\Audit;
use App\Support\Counters;
use App\Support\Settings;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

/**
 * بيانات تجريبية لشركة تحت التجربة: أقسام، موظفون بهيكل إداري، حضور آخر أسبوعين، شواغر ومتقدمون، عُهد.
 * الموظفون بلا حسابات دخول (يُنشئها مدير الشركة من «المستخدمون والأدوار» إن أراد)، والبريد على نطاق .demo لا يستقبل رسائل.
 */
class TrialSample
{
    private const DEPTS = [
        ['exec', 'الإدارة العامة', 'General Management', 'brand'], ['hr', 'الموارد البشرية', 'Human Resources', 'info'],
        ['fin', 'المالية', 'Finance', 'brass'], ['sales', 'المبيعات', 'Sales', 'danger'], ['ops', 'العمليات', 'Operations', 'ink-3'],
    ];

    /** الاسم، الاسم بالإنكليزية، الجنس، المسمى، المسمى بالإنكليزية، الإدارة، الراتب، أشهر الخدمة، رئيس الإدارة؟ */
    private const PEOPLE = [
        ['سامي الأحمد', 'Sami Al-Ahmad', 'M', 'المدير العام', 'General Manager', 'exec', 3000, 70, true],
        ['ليلى حداد', 'Layla Haddad', 'F', 'مديرة الموارد البشرية', 'HR Manager', 'hr', 1600, 48, true],
        ['رنا يوسف', 'Rana Youssef', 'F', 'أخصائية شؤون موظفين', 'Personnel Officer', 'hr', 750, 20, false],
        ['كريم نصر', 'Karim Nasr', 'M', 'المدير المالي', 'Finance Manager', 'fin', 1800, 55, true],
        ['هالة منصور', 'Hala Mansour', 'F', 'محاسبة', 'Accountant', 'fin', 700, 26, false],
        ['وائل عثمان', 'Wael Othman', 'M', 'محاسب', 'Accountant', 'fin', 650, 9, false],
        ['ماجد سلوم', 'Majed Salloum', 'M', 'مدير المبيعات', 'Sales Manager', 'sales', 1700, 40, true],
        ['ديما خليل', 'Dima Khalil', 'F', 'مسؤولة مبيعات', 'Sales Executive', 'sales', 700, 15, false],
        ['فادي حمود', 'Fadi Hammoud', 'M', 'مندوب مبيعات', 'Sales Representative', 'sales', 550, 2, false],
        ['نزار العلي', 'Nizar Al-Ali', 'M', 'مدير العمليات', 'Operations Manager', 'ops', 1650, 61, true],
        ['سارة بدر', 'Sara Badr', 'F', 'منسقة مشاريع', 'Project Coordinator', 'ops', 800, 18, false],
        ['باسم رزق', 'Bassem Rizk', 'M', 'فني', 'Technician', 'ops', 520, 33, false],
        ['عمار شحادة', 'Ammar Shehadeh', 'M', 'فني', 'Technician', 'ops', 500, 7, false],
        ['منى قاسم', 'Mona Kassem', 'F', 'موظفة استقبال', 'Receptionist', 'exec', 450, 12, false],
    ];

    public function fill(Company $company): void
    {
        Audit::mute(fn () => Tenant::run($company, function () use ($company) {
            $loc = Location::where('code', 'dam')->value('id') ?? Location::value('id');
            $depts = [];
            foreach (self::DEPTS as $i => [$code, $ar, $en, $color]) $depts[$code] = Department::firstOrCreate(['code' => $code], ['name_ar' => $ar, 'name_en' => $en, 'color' => $color, 'sort' => $i, 'headcount' => 0]);
            $emps = $this->employees($company, $depts, $loc);
            $this->attendance($emps);
            $this->recruitment($depts, $loc);
            $this->assets($emps);
            \App\Services\Codes\CodeCatalog::seedCompany();
            \App\Services\Codes\CodeCatalog::backfillEmployees();
            \App\Services\Contracts\Contracts::backfill();
        }));
    }

    /** حسابات العرض: البريد المحلي للموظف التجريبي (الاسم الإنكليزي) ← الأدوار، والوصف للمنصة */
    public const ACCOUNTS = [
        ['admin', null, ['admin'], 'مدير النظام', 'System admin'],
        ['sami.ahmad', 'Sami Al-Ahmad', ['employee', 'manager', 'ceo'], 'المدير العام', 'General manager'],
        ['layla.haddad', 'Layla Haddad', ['employee', 'manager', 'hr_director'], 'مديرة الموارد البشرية', 'HR director'],
        ['rana.youssef', 'Rana Youssef', ['employee', 'hr_officer'], 'موظفة موارد بشرية', 'HR officer'],
        ['karim.nasr', 'Karim Nasr', ['employee', 'manager', 'finance'], 'المدير المالي', 'Finance manager'],
        ['majed.salloum', 'Majed Salloum', ['employee', 'manager'], 'مدير قسم (المبيعات)', 'Department manager (Sales)'],
        ['dima.khalil', 'Dima Khalil', ['employee'], 'موظفة', 'Employee'],
        ['applicant3', null, ['candidate'], 'متقدّم لوظيفة', 'Job applicant'],
    ];

    /**
     * حسابات جاهزة لكل دور بكلمة مرور واحدة يختارها مدير المنصة (لعروض التسويق والمبيعات).
     * تُفعَّل مباشرة دون رابط تفعيل لأن بريد .demo لا يستقبل رسائل.
     * @return array<int, array{email: string, ar: string, en: string}>
     */
    public function accounts(Company $company, string $password): array
    {
        $hash = \Illuminate\Support\Facades\Hash::make($password);
        $roles = \App\Models\Role::pluck('id', 'key');
        $out = [];
        Audit::mute(function () use ($company, $hash, $roles, &$out) { Tenant::run($company, function () use ($company, $hash, $roles, &$out) {
            foreach (self::ACCOUNTS as [$local, $en, $keys, $ar, $label]) {
                $email = $local.'@'.$company->slug.'.demo';
                $base = ['password' => $hash, 'must_change_password' => false, 'active' => true, 'activated_at' => now()];
                if ($local === 'applicant3') {
                    // المتقدّم: حساب على مستوى المنصة (بلا شركة) مربوط بطلبه داخل الشركة
                    $cand = Candidate::where('email', $email)->first();
                    if (! $cand) continue;
                    $u = \App\Models\User::create($base + ['email' => $email, 'name' => $cand->name, 'name_en' => $cand->name_en, 'company_id' => null]);
                    $cand->update(['user_id' => $u->id, 'consent_at' => $cand->created_at]);
                } elseif ($en) {
                    $e = Employee::where('email', $email)->first();
                    if (! $e) continue;
                    $u = \App\Models\User::create($base + ['email' => $email, 'name' => $e->name, 'name_en' => $e->name_en, 'company_id' => $company->id, 'employee_id' => $e->id]);
                } else {
                    $u = \App\Models\User::create($base + ['email' => $email, 'name' => 'مدير النظام', 'name_en' => 'System admin', 'company_id' => $company->id]);
                }
                $u->roles()->sync(collect($keys)->map(fn ($k) => $roles[$k] ?? null)->filter()->all());
                $out[] = ['email' => $email, 'ar' => $ar, 'en' => $label];
            }
        }); });
        return $out;
    }

    /** @return Employee[] */
    private function employees(Company $company, array $depts, ?int $loc): array
    {
        $prefix = Settings::prefix('employee');
        $rows = []; $heads = [];
        foreach (self::PEOPLE as $i => [$ar, $en, $g, $tAr, $tEn, $d, $salary, $months, $head]) {
            $mail = strtolower(preg_replace('/[^a-z]+/i', '.', str_replace('Al-', '', $en))).'@'.$company->slug.'.demo';
            $e = Employee::create(['code' => $prefix.'-'.(1001 + $i), 'name' => $ar, 'name_en' => $en, 'gender' => $g, 'title_ar' => $tAr, 'title_en' => $tEn,
                'department_id' => $depts[$d]->id, 'location_id' => $loc, 'email' => $mail, 'phone' => sprintf('+963 9%02d %03d %03d', 30 + $i, 100 + $i * 7, 200 + $i * 13),
                'hire_date' => now()->subMonths($months)->toDateString(), 'dob' => now()->subYears(25 + ($i * 3) % 20)->subDays($i * 17)->toDateString(),
                'salary' => $salary, 'currency' => 'USD', 'status' => $months < 3 ? 'probation' : 'active', 'leave_used' => $i % 5]);
            $e->log('مباشرة العمل', 'Started work', 'ok', null, $e->hire_date->toDateString().' 09:00:00');
            $rows[] = $e;
            if ($head) $heads[$d] = $e;
        }
        $gm = $heads['exec'];
        foreach ($rows as $e) {
            $dept = array_search($e->department_id, array_map(fn ($x) => $x->id, $depts), true);
            $mgr = $e->is($gm) ? null : ($heads[$dept]->is($e) ? $gm->id : $heads[$dept]->id);
            $e->update(['manager_id' => $mgr]);
        }
        foreach ($heads as $d => $h) $depts[$d]->update(['head_id' => $h->id, 'headcount' => collect($rows)->where('department_id', $depts[$d]->id)->count() + 1]);
        Counters::atLeast('employee', 1000 + count($rows));
        return $rows;
    }

    /** آخر 14 يوماً على سياسة دوام الشركة: حضور، تأخر متفرق، غياب نادر، واليوم حتى الساعة الحالية */
    private function attendance(array $emps): void
    {
        // الدوام بالدقائق من منتصف الليل (سياسة الشركة: 540 = 09:00)
        $shift = Settings::policy('shift') ?? [];
        $start = (int) ($shift['start'] ?? 540); $end = (int) ($shift['end'] ?? 1020);
        $now = now(); $nowMin = $now->hour * 60 + $now->minute; $first = null; $rows = [];
        for ($k = 14; $k >= 0; $k--) {
            $date = $now->copy()->subDays($k)->toDateString();
            foreach ($emps as $i => $e) {
                if ($e->hire_date->toDateString() > $date || DayCalc::weekend($date, $e)) continue;
                $first ??= $date;
                $h = crc32($date.$e->id);
                if ($h % 41 === 0) { $rows[] = [$e->id, $date, null, null, 'absent']; continue; }
                $in = $start - 20 + $h % 30 + ($h % 9 === 0 ? 25 + $h % 30 : 0);
                $out = $end + ($h >> 4) % 25;
                $t = fn (int $m) => sprintf('%s %02d:%02d:00', $date, intdiv($m, 60), $m % 60);
                if ($k === 0) { if ($in > $nowMin) continue; $rows[] = [$e->id, $date, $t($in), $out <= $nowMin ? $t($out) : null, 'present']; }
                else $rows[] = [$e->id, $date, $t($in), $t($out), 'present'];
            }
        }
        $ts = now();
        foreach (array_chunk($rows, 200) as $chunk) AttendanceDay::insert(array_map(fn ($r) => ['company_id' => Tenant::id(), 'employee_id' => $r[0], 'date' => $r[1], 'in_at' => $r[2], 'out_at' => $r[3], 'status' => $r[4], 'justified' => false, 'created_at' => $ts, 'updated_at' => $ts], $chunk));
        // الكشف الشهري لا يعدّ ما قبل أول يوم في البيانات التجريبية غياباً
        if ($first) { Policy::updateOrCreate(['key' => 'payroll', 'effective_from' => '2020-01-01'], ['value' => ['start_date' => $first] + Settings::POLICY_DEFAULTS['payroll']]); Settings::bumpPolicies(); }
    }

    private function recruitment(array $depts, ?int $loc): void
    {
        $jobs = [
            ['محاسب', 'Accountant', 'fin', 2, 2, 600, 850, 'تسجيل القيود ومطابقة الحسابات وإعداد التقارير الشهرية.', 'Bookkeeping, reconciliations and monthly reports.'],
            ['مسؤول مبيعات', 'Sales Executive', 'sales', 1, 2, 550, 800, 'بناء علاقات مع العملاء ومتابعة العروض حتى التعاقد.', 'Build client relationships and follow quotes to contract.'],
            ['منسق مشاريع', 'Project Coordinator', 'ops', 2, 2, 650, 900, 'متابعة جداول المشاريع والتنسيق بين الفرق.', 'Track project schedules and coordinate teams.'],
        ];
        $J = [];
        foreach ($jobs as $i => [$ar, $en, $d, $years, $deg, $min, $max, $sAr, $sEn]) {
            $J[] = JobOpening::create(['code' => Settings::prefix('job').'-'.now()->year.'-'.sprintf('%03d', 101 + $i), 'title_ar' => $ar, 'title_en' => $en, 'department_id' => $depts[$d]->id, 'location_id' => $loc,
                'employment_type' => 'full_time', 'openings' => 1, 'min_years' => $years, 'degree' => $deg, 'salary_min' => $min, 'salary_max' => $max, 'currency' => 'USD',
                'summary_ar' => $sAr, 'summary_en' => $sEn, 'requirements' => [['ar' => 'خبرة مناسبة في المجال', 'en' => 'Relevant experience'], ['ar' => 'مهارات تواصل جيدة', 'en' => 'Good communication skills']],
                'status' => 'open', 'posted_at' => now()->subDays(6 + $i * 4)->toDateString(), 'visibility' => 'company', 'portal_status' => 'approved']);
        }
        Counters::atLeast('job-'.now()->year, 103);
        $C = [['أحمد سليمان', 'Ahmad Suleiman', 'M', 0, 'new', 3, 2, 700], ['رهف زيدان', 'Rahaf Zeidan', 'F', 0, 'screening', 4, 2, 750], ['يوسف حلاق', 'Youssef Hallak', 'M', 0, 'interview', 1, 2, 820],
            ['لانا عيسى', 'Lana Issa', 'F', 1, 'new', 2, 2, 600], ['حسن مراد', 'Hassan Mourad', 'M', 1, 'interview', 5, 2, 780], ['جودي سعد', 'Joudi Saad', 'F', 1, 'rejected', 0, 1, 900],
            ['مازن طه', 'Mazen Taha', 'M', 2, 'screening', 3, 3, 880], ['نور الهدى سالم', 'Nour Salem', 'F', 2, 'new', 2, 2, 650]];
        foreach ($C as $i => [$ar, $en, $g, $j, $stage, $years, $deg, $salary]) {
            $job = $J[$j];
            $c = Candidate::create(['ref' => Counters::candidateRef(), 'job_opening_id' => $job->id, 'stage' => $stage, 'stage_at' => now()->subDays($i % 4)->toDateString(),
                'name' => $ar, 'name_en' => $en, 'gender' => $g, 'email' => 'applicant'.($i + 1).'@'.Tenant::company()->slug.'.demo', 'mobile' => sprintf('+963 94%d %03d %03d', $i, 300 + $i, 400 + $i * 9),
                'education' => [['phase' => 'إجازة جامعية', 'institute' => 'جامعة دمشق', 'major' => ['محاسبة', 'إدارة أعمال', 'هندسة مدنية'][$j], 'year' => (string) (now()->year - $years - 1), 'grade' => 'جيد جداً']],
                'experience' => $years ? [['company' => 'شركة سابقة', 'position' => $job->title_ar, 'from' => (string) (now()->year - $years), 'to' => (string) now()->year, 'tasks' => '', 'reason' => 'فرصة أفضل']] : [],
                'refs' => [], 'salary' => $salary, 'years_exp' => $years, 'degree_level' => $deg, 'source' => ['website', 'linkedin', 'referral'][$i % 3],
                'reject_reason' => $stage === 'rejected' ? 'لا تتوفر الخبرة المطلوبة' : null, 'created_at' => now()->subDays(3 + $i)]);
            $c->update(['match_score' => \App\Services\Recruitment\MatchScore::total($c, $job)]);
            $c->log('استلام طلب التوظيف', 'Application received', 'info', 'F-28', now()->subDays(3 + $i)->toDateTimeString());
        }
    }

    private function assets(array $emps): void
    {
        $cat = AssetCategory::pluck('id', 'code');
        foreach (array_slice($emps, 0, 8) as $i => $e) {
            Asset::create(['tag' => Counters::assetTag(), 'name_ar' => 'حاسب محمول', 'name_en' => 'Laptop', 'asset_category_id' => $cat['computers'] ?? null, 'serial' => 'DEMO-'.(5000 + $i),
                'value' => 800, 'employee_id' => $e->id, 'status' => 'assigned', 'assigned_at' => $e->hire_date, 'signed_at' => $e->hire_date]);
        }
        Asset::create(['tag' => Counters::assetTag(), 'name_ar' => 'طابعة مكتبية', 'name_en' => 'Office printer', 'asset_category_id' => $cat['peripherals'] ?? null, 'serial' => 'DEMO-6000', 'value' => 300, 'status' => 'available']);
    }
}
