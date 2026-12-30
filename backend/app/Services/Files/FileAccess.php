<?php

namespace App\Services\Files;

use App\Models\Asset;
use App\Models\Candidate;
use App\Models\EmployeeDocument;
use App\Models\Offer;
use App\Models\Onboarding;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\People\Directory;
use App\Services\People\EmployeeDocs;
use App\Support\Perm;

/**
 * مستودع الملفات (SRS §10.3): لكل ملف صاحب (متقدم/موظف) ووحدة. يصل إليه صاحبه، أو مستخدم من نفس الشركة
 * يملك «عرض» وحدته. لا روابط عامة: التنزيل عبر الخادم فقط ويُسجَّل.
 */
class FileAccess
{
    /** @return array{module: string, owner: ?int, label: string, employee_id?: int, sensitive?: bool}|null */
    public static function owner(StoredFile $f): ?array
    {
        // 49/74: توقيع الموظف وبصمته، وتوقيعه على مستند — ملف الموظف بنطاق الرؤية
        if ($e = \App\Models\Employee::with('user')->where('signature_file_id', $f->id)->orWhere('fingerprint_file_id', $f->id)->first()) {
            return ['module' => 'employees', 'owner' => $e->user?->id, 'label' => 'biometrics:'.$e->code, 'employee_id' => $e->id, 'sensitive' => true];
        }
        if ($d = EmployeeDocument::with('employee.user')->where('signature_file_id', $f->id)->first()) {
            return ['module' => 'employees', 'owner' => $d->employee?->user?->id, 'label' => 'doc-signature:'.$d->employee?->code, 'employee_id' => $d->employee_id, 'sensitive' => $d->sensitive];
        }
        // 67: الصورة الشخصية — لكل مستخدمي الشركة
        if ($u = User::where('avatar_file_id', $f->id)->first()) return ['module' => 'avatar', 'owner' => $u->id, 'label' => 'avatar:'.$u->id];
        if ($c = Candidate::allCompanies()->where('cv_file_id', $f->id)->orWhere('photo_file_id', $f->id)->first()) {
            return ['module' => 'candidates', 'owner' => $c->user_id, 'label' => ($c->cv_file_id === $f->id ? 'cv:' : 'photo:').$c->ref];
        }
        if ($cu = \App\Models\CvUpload::where('file_id', $f->id)->first()) return ['module' => 'candidates', 'owner' => null, 'label' => 'cv-upload:'.$cu->id];
        if ($o = Offer::with('candidate')->where('signature_file_id', $f->id)->first()) return ['module' => 'candidates', 'owner' => $o->candidate?->user_id, 'label' => 'offer-signature:'.$o->candidate?->ref];
        if ($a = Asset::with('employee.user')->where('signature_file_id', $f->id)->first()) return ['module' => 'assets', 'owner' => $a->employee?->user?->id, 'label' => 'asset-signature:'.$a->tag];
        if ($b = Onboarding::with('employee.user')->where('f22_signature_file_id', $f->id)->orWhere('f20_signature_file_id', $f->id)->first()) {
            return ['module' => 'employees', 'owner' => $b->employee?->user?->id, 'label' => 'onboarding-signature:'.$b->employee?->code];
        }
        if ($l = \App\Models\LeaveRequest::with('employee.user')->where('doc_file_id', $f->id)->first()) {
            return ['module' => 'leaves', 'owner' => $l->employee?->user?->id, 'label' => 'leave-doc:'.$l->employee?->code, 'employee_id' => $l->employee_id];
        }
        if ($d = EmployeeDocument::with('employee.user')->where('file_id', $f->id)->first()) {
            return ['module' => 'employees', 'owner' => $d->employee?->user?->id, 'label' => 'employee-doc:'.$d->employee?->code, 'employee_id' => $d->employee_id, 'sensitive' => $d->sensitive];
        }
        if ($n = \App\Models\Announcement::where('image_file_id', $f->id)->orWhere('attachment_file_id', $f->id)->first()) {
            return ['module' => 'announcements', 'owner' => null, 'label' => 'announcement:'.$n->id, 'department_id' => $n->audience === 'department' ? $n->department_id : null];
        }
        if ($sp = \App\Models\SpacePost::allCompanies()->whereJsonContains('images', $f->id)->first()) {
            return ['module' => 'space', 'owner' => $sp->user_id, 'label' => 'space-post:'.$sp->id, 'space_post' => $sp->id];
        }
        if ($v = \App\Models\PolicyVersion::with('document')->where('file_id', $f->id)->first()) {
            // مكتبة السياسات: المنشور والمؤرشف لكل من يقرأ السياسات، والمسودات والوثائق المؤرشفة لمن يديرها فقط
            return ['module' => 'policies', 'owner' => null, 'label' => 'policy:'.($v->document?->code ?: $v->document_id).'#'.$v->number,
                'manage_only' => $v->status === 'draft' || $v->document?->status === 'archived'];
        }
        // المهمات (الدفعة 20): مرفقات المهمة وفواتير التسوية وملفات التعليقات — لمن يرى المهمة
        $m = \App\Models\Mission::whereJsonContains('attachments', $f->id)->orWhereRaw("settlement->'expenses' @> ?::jsonb", [json_encode([['file_id' => $f->id]])])->first()
            ?? (($mc = \App\Models\MissionComment::whereJsonContains('files', $f->id)->first()) ? \App\Models\Mission::find($mc->mission_id) : null);
        if ($m) return ['module' => 'missions', 'owner' => $f->uploaded_by, 'label' => 'mission:'.$m->ref_no, 'mission_id' => $m->id] + ($m->employee_id ? ['employee_id' => $m->employee_id] : []);
        // غير الموظفين (الدفعة 22): السيرة والشهادات والتوقيع والمخرجات وفواتير المصاريف — لصاحبها ولمن يرى الوحدة
        $x = \App\Models\External::where('cv_file_id', $f->id)->orWhereRaw("documents @> ?::jsonb", [json_encode([['file_id' => $f->id]])])->first()
            ?? (($g = \App\Models\Engagement::where('signature_file_id', $f->id)->first()) ? \App\Models\External::find($g->external_id) : null)
            ?? (($p = \App\Models\PaymentRequest::where('file_id', $f->id)->first()) ? \App\Models\External::find($p->external_id) : null)
            ?? (($dl = \App\Models\Deliverable::where('file_id', $f->id)->first()) ? \App\Models\External::find(\App\Models\Assignment::whereKey($dl->assignment_id)->value('external_id')) : null);
        if ($x) return ['module' => 'externals', 'owner' => $x->user_id ?: $f->uploaded_by, 'label' => 'external:'.$x->ref];
        // UHR TALENT (29a): صورة الملف وسيرته وإيصال الدفع — لصاحبها ولمشرفي المنصة؛ رمز QR للحساب البنكي — لأي حساب مسجّل
        if ($tp = \App\Models\TalentProfile::where('photo_file_id', $f->id)->orWhere('cv_file_id', $f->id)->first()) return ['module' => 'talent', 'owner' => $tp->user_id, 'label' => 'talent:'.$tp->id];
        $certRow = json_encode([['cert_file_id' => $f->id]]);
        if ($tc = \App\Models\TalentProfile::whereRaw('experience @> ?::jsonb', [$certRow])->orWhereRaw('courses @> ?::jsonb', [$certRow])->first()) return ['module' => 'talent', 'owner' => $tc->user_id, 'label' => 'talent-cert:'.$tc->id];
        if ($f->path && str_starts_with($f->path, 'talent/certificates/')) return ['module' => 'talent', 'owner' => $f->uploaded_by, 'label' => 'talent-cert'];
        if ($tr = \App\Models\TalentPremiumRequest::where('receipt_file_id', $f->id)->first()) return ['module' => 'talent', 'owner' => $tr->user_id, 'label' => 'talent-receipt:'.$tr->id];
        if (\App\Models\TalentEmployerRequest::where('doc_file_id', $f->id)->orWhere('info_file_id', $f->id)->exists()) return ['module' => 'talent', 'owner' => null, 'label' => 'talent-employer-doc'];
        if ((int) (\App\Services\Talent\Passport::cfg()['premium']['qr_file_id'] ?? 0) === $f->id) return ['module' => 'talent_qr', 'owner' => null, 'label' => 'talent-qr'];
        return null;
    }

    public static function allowed(User $user, StoredFile $f, ?array $owner): bool
    {
        if (self::check($user, $f, $owner)) return true;
        // ملف موجود رُبط بملف موظف (49): يُتاح أيضاً بقاعدة مستندات الموظف
        $d = EmployeeDocument::with('employee.user')->where('file_id', $f->id)->where('source', 'linked')->first();
        return $d && self::check($user, $f, ['module' => 'employees', 'owner' => $d->employee?->user?->id, 'label' => 'employee-doc', 'employee_id' => $d->employee_id, 'sensitive' => $d->sensitive]);
    }

    private static function check(User $user, StoredFile $f, ?array $owner): bool
    {
        if (! $owner) return false;
        if ($owner['module'] === 'avatar') return $user->company_id && $user->company_id === $f->company_id || $owner['owner'] === $user->id;
        if ($owner['owner'] && $owner['owner'] === $user->id) return true;
        if ($owner['module'] === 'talent_qr') return true;
        if ($owner['module'] === 'talent') return $user->portal() === 'platform';
        if (! $user->company_id || $user->company_id !== $f->company_id || ! Perm::can($user, $owner['module'])) return false;
        if (! empty($owner['manage_only']) && ! Perm::can($user, $owner['module'], 'edit')) return false;
        // مستندات الموظف: ضمن نطاق رؤية المستخدم (خاصته/فريقه/الكل)، والحساس لأدواره فقط
        // إعلان لإدارة: لموظفيها، ولمن يدير الإعلانات
        if (! empty($owner['department_id']) && ! Perm::can($user, 'announcements', 'create') && \App\Models\Employee::whereKey($user->employee_id ?? 0)->value('department_id') !== $owner['department_id']) return false;
        // صور الساحة: لمن يرى مجتمع المنشور
        if (! empty($owner['space_post'])) { $sp = \App\Models\SpacePost::with('community')->find($owner['space_post']); return $sp && app(\App\Services\Space\Space::class)->canSee($user, $sp->community); }
        if (isset($owner['employee_id']) && ! Directory::visible($user, $owner['employee_id'], $owner['module'])) return false;
        return empty($owner['sensitive']) || EmployeeDocs::canSensitive($user);
    }
}
