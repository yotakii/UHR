<?php

namespace App\Services\Talent;

use App\Models\TalentProfile;
use App\Services\Codes\CodeCatalog;
use App\Support\L;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * «تصدير بياناتي»: ملف Excel مقروء بورقة لكل قسم من الملف المهني (بلغة واجهة صاحبه)،
 * بدل ملف بيانات تقني. يحوي كل ما يحفظه النظام عنه: الملف، الموافقات، طلبات الظهور المميّز.
 */
class ProfileExport
{
    public static function file(TalentProfile $p): string
    {
        $p->loadMissing('user');
        $ar = app()->getLocale() !== 'en';
        $t = fn (string $a, string $e) => $ar ? $a : $e;
        $label = fn (array $map, $k) => isset($map[$k]) ? ($ar ? $map[$k][0] : $map[$k][1]) : (string) $k;
        $degrees = ['secondary' => ['ثانوية', 'Secondary'], 'diploma' => ['معهد / دبلوم', 'Institute diploma'], 'bachelor' => ['إجازة جامعية', "Bachelor's"], 'master' => ['ماجستير', "Master's"], 'phd' => ['دكتوراه', 'PhD'], 'other' => ['أخرى', 'Other']];
        $expTypes = ['work' => ['عمل', 'Work'], 'intern' => ['تدريب عملي', 'Internship'], 'volunteer' => ['تطوع', 'Volunteering']];
        $langLevels = ['basic' => ['مبتدئ', 'Basic'], 'good' => ['جيد', 'Good'], 'fluent' => ['طليق', 'Fluent'], 'native' => ['اللغة الأم', 'Native']];
        $skillLevels = [1 => ['أساسي', 'Basic'], 2 => ['متوسط', 'Intermediate'], 3 => ['متقدم', 'Advanced']];
        $contracts = ['full_time' => ['دوام كامل', 'Full time'], 'part_time' => ['دوام جزئي', 'Part time'], 'seasonal' => ['موسمي', 'Seasonal'], 'internship' => ['تدريب', 'Internship'], 'remote' => ['عن بُعد', 'Remote']];
        $statuses = ['draft' => ['مسودة', 'Draft'], 'published' => ['منشور', 'Published'], 'paused' => ['موقوف مؤقتاً', 'Paused'],
            'pending' => ['بانتظار التأكيد', 'Pending'], 'paid' => ['مدفوع', 'Paid'], 'rejected' => ['مرفوض', 'Rejected'], 'cancelled' => ['ملغى', 'Cancelled']];
        $gov = fn ($code) => isset(CodeCatalog::GOVERNORATES[$code]) ? CodeCatalog::GOVERNORATES[$code][$ar ? 0 : 1] : (string) $code;
        $yes = fn ($v) => $v ? $t('نعم', 'Yes') : $t('لا', 'No');
        $pick = fn (array $x, string $k) => ! $ar && ! empty($x[$k.'_en']) ? $x[$k.'_en'] : ($x[$k] ?? '');   // النص الإنكليزي في التصدير الإنكليزي إن وُجد
        $date = fn ($v) => $v ? substr((string) (is_array($v) ? ($v['at'] ?? '') : $v), 0, 10) : '';

        $path = tempnam(sys_get_temp_dir(), 'tal').'.xlsx';
        $w = new Writer(); $w->openToFile($path);
        $bold = (new Style())->setFontBold();
        $first = true;
        $sheet = function (string $name, array $head, array $rows) use ($w, $bold, $ar, &$first) {
            $s = $first ? $w->getCurrentSheet() : $w->addNewSheetAndMakeItCurrent();
            $first = false;
            $s->setName(mb_substr($name, 0, 31))->setSheetView((new SheetView())->setRightToLeft($ar)->setFreezeRow(1));
            $w->addRow(Row::fromValues($head, $bold));
            foreach ($rows as $r) $w->addRow(Row::fromValues(array_map(fn ($v) => $v ?? '', $r)));
        };

        $c = $p->consents ?? [];
        $pref = $p->preferences ?? [];
        $sheet($t('ملفي', 'My profile'), [$t('البيان', 'Field'), $t('القيمة', 'Value')], [
            [$t('الاسم', 'Name'), $p->name], [$t('الاسم بالإنكليزية', 'Name (English)'), $p->name_en],
            [$t('البريد الإلكتروني', 'Email'), $p->user?->email], [$t('الجوال', 'Mobile'), $p->phone],
            [$t('تاريخ الميلاد', 'Date of birth'), $date($p->dob)], [$t('المحافظة', 'Governorate'), $p->governorate ? $gov($p->governorate) : ''],
            [$t('المدينة', 'City'), $p->city], [$t('رابط LinkedIn', 'LinkedIn'), $p->linkedin],
            [$t('العنوان المهني', 'Headline'), $p->headline], [$t('العنوان المهني بالإنكليزية', 'Headline (English)'), $p->headline_en],
            [$t('نبذة', 'About'), $p->about], [$t('النبذة بالإنكليزية', 'About (English)'), $p->about_en],
            [$t('حالة الملف', 'Profile status'), $label($statuses, $p->status)], [$t('نسبة الاكتمال', 'Completeness'), $p->completeness.'%'],
            [$t('تاريخ النشر', 'Published on'), $date($p->published_at)], [$t('الظهور المميّز حتى', 'Featured until'), $date($p->premium_until)],
            [$t('الموافقة على حفظ الملف', 'Consent to keep the profile'), $date($c['profile'] ?? null)],
            [$t('الموافقة على عرض الملف لجهات التوظيف', 'Consent to show to employers'), $date($c['showcase'] ?? null)],
            [$t('الموافقة على الرسائل التسويقية', 'Consent to marketing messages'), $date($c['marketing'] ?? null)],
            [$t('تاريخ التصدير', 'Exported on'), now()->format('Y-m-d H:i')],
        ]);
        $sheet($t('التعليم', 'Education'), [$t('الدرجة', 'Degree'), $t('المؤسسة', 'Institution'), $t('التخصص', 'Major'), $t('السنة', 'Year'), $t('التقدير', 'Grade'), $t('قيد الدراسة', 'Ongoing')],
            array_map(fn ($e) => [$label($degrees, $e['degree'] ?? ''), $pick($e, 'institution'), $pick($e, 'major'), $e['year'] ?? '', \App\Services\Talent\Passport::gradeText($e['grade'] ?? null), $yes($e['ongoing'] ?? false)], $p->education ?? []));
        $sheet($t('الخبرة', 'Experience'), [$t('النوع', 'Type'), $t('الجهة', 'Organisation'), $t('المسمى', 'Role'), $t('من', 'From'), $t('إلى', 'To'), $t('الوصف', 'Description')],
            array_map(fn ($e) => [$label($expTypes, $e['type'] ?? ''), $pick($e, 'org'), $pick($e, 'role'), $e['from'] ?? '', ($e['current'] ?? false) ? $t('حتى الآن', 'Present') : ($e['to'] ?? ''), $pick($e, 'description')], $p->experience ?? []));
        $sheet($t('المهارات', 'Skills'), [$t('المهارة', 'Skill'), $t('المستوى', 'Level')],
            array_map(fn ($s) => [$ar ? ($s['name'] ?? '') : (($s['name_en'] ?? null) ?: ($s['name'] ?? '')), $label($skillLevels, $s['level'] ?? '')], $p->skills ?? []));
        $sheet($t('اللغات', 'Languages'), [$t('اللغة', 'Language'), $t('المستوى', 'Level')],
            array_map(fn ($l) => [! empty($l['code']) && isset(\App\Services\Talent\Terms::LANGS[$l['code']]) ? \App\Services\Talent\Terms::LANGS[$l['code']][$ar ? 0 : 1] : ($l['lang'] ?? ''), $label($langLevels, $l['level'] ?? '')], $p->languages ?? []));
        $sheet($t('الدورات', 'Courses'), [$t('الدورة', 'Course'), $t('الجهة', 'Provider'), $t('السنة', 'Year')],
            array_map(fn ($x) => [$pick($x, 'title'), $x['org'] ?? '', $x['year'] ?? ''], $p->courses ?? []));
        $sheet($t('المشاريع', 'Projects'), [$t('المشروع', 'Project'), $t('الوصف', 'Description'), $t('الرابط', 'Link')],
            array_map(fn ($x) => [$pick($x, 'title'), $pick($x, 'description'), $x['link'] ?? ''], $p->projects ?? []));
        $sheet($t('ما أبحث عنه', 'What I am looking for'), [$t('البيان', 'Field'), $t('القيمة', 'Value')], [
            [$t('المسميات المطلوبة', 'Wanted roles'), implode('، ', $pref['roles'] ?? [])],
            [$t('المحافظات', 'Governorates'), implode('، ', array_map($gov, $pref['governorates'] ?? []))],
            [$t('مستعد للانتقال', 'Willing to relocate'), $yes($pref['relocate'] ?? false)],
            [$t('نوع العمل', 'Work type'), implode('، ', array_map(fn ($k) => $label($contracts, $k), $pref['contracts'] ?? []))],
            [$t('الراتب المتوقع', 'Expected salary'), isset($pref['salary']) && $pref['salary'] !== null ? $pref['salary'].' '.($pref['currency'] ?? '') : ''],
            [$t('متاح من', 'Available from'), $date($pref['available_from'] ?? null)],
        ]);
        $sheet($t('الظهور المميّز', 'Featured listing'), [$t('الباقة', 'Package'), $t('المبلغ', 'Amount'), $t('العملة', 'Currency'), $t('الحالة', 'Status'), $t('من', 'From'), $t('إلى', 'To'), $t('تاريخ الطلب', 'Requested on')],
            $p->premiumRequests()->reorder('id')->get()->map(fn ($r) => [is_array($r->package_label) ? ($r->package_label[$ar ? 'ar' : 'en'] ?? '') : (string) $r->package_label, $r->amount, $r->currency, $label($statuses, $r->status), $date($r->starts_at), $date($r->ends_at), $date($r->created_at)])->all());
        $w->close();
        return $path;
    }
}
