<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Platform\Trials;
use App\Support\L;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** الحسابات التجريبية للشركات — لوحة المنصة فقط. لا يصل مدير المنصة لبيانات داخل الشركة، بل للحالة والاستخدام */
class TrialController extends Controller
{
    public function __construct(private Trials $trials) {}

    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $rows = Company::whereNotNull('trial_state')->orderByDesc('trial_started_at')->get()->map(fn ($c) => $this->trials->row($c));
        $counts = $rows->countBy('status');
        if ($status) $rows = $rows->where('status', $status)->values();
        return response()->json(['data' => $rows->values(), 'counts' => $counts, 'settings' => Trials::cfg()]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate([
            'name_ar' => ['required', 'string', 'max:150'], 'name_en' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z][a-z0-9-]*$/', Rule::unique('companies', 'slug')],
            'admin_email' => ['required', 'email', 'unique:users,email'], 'days' => ['nullable', 'integer', 'min:1', 'max:120'], 'sample' => ['boolean'],
            'accounts' => ['boolean'], 'accounts_password' => ['required_if_accepted:accounts', 'nullable', 'string', 'min:8', 'max:100'],
            'contact' => ['nullable', 'string', 'max:150'], 'phone' => ['nullable', 'string', 'max:40'], 'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'required' => L::t('هذا الحقل مطلوب', 'This field is required'),
            'slug.regex' => L::t('أحرف إنكليزية صغيرة وأرقام وشرطة، ويبدأ بحرف', 'Lowercase letters, digits and dashes, starting with a letter'),
            'slug.unique' => L::t('هذا الاسم مستخدم — جرّب اسماً آخر', 'This name is taken — try another'), 'slug.min' => L::t('3 أحرف على الأقل', 'At least 3 characters'),
            'admin_email.unique' => L::t('هذا البريد مستخدم لحساب آخر.', 'This email is already used by another account.'), 'admin_email.email' => L::t('صيغة البريد غير صحيحة.', 'Invalid email format.'),
            'accounts_password.required_if_accepted' => L::t('اختر كلمة مرور لحسابات العرض.', 'Choose a password for the demo accounts.'),
            'accounts_password.min' => L::t('8 أحرف على الأقل.', 'At least 8 characters.'),
            'days.min' => L::t('يوم واحد على الأقل.', 'At least one day.'), 'days.max' => L::t('120 يوماً على الأكثر.', 'At most 120 days.'),
        ]);
        $d['admin_email'] = strtolower(trim($d['admin_email']));
        [$c, $link, $accounts] = $this->trials->create($d, $request->user());
        return response()->json(['data' => $this->trials->row($c), 'admin' => ['email' => $d['admin_email'], 'link' => $link], 'accounts' => $accounts], 201);
    }

    public function action(Request $request, int $id, string $action): JsonResponse
    {
        $c = Company::whereNotNull('trial_state')->findOrFail($id);
        if ($action === 'resend') return response()->json(['admin' => $this->trials->resend($c)]);
        $msg = ['reason.required' => L::t('اكتب السبب.', 'Write the reason.'), 'reason.min' => L::t('السبب 5 أحرف على الأقل.', 'The reason must be at least 5 characters.'), 'days.required' => L::t('حدد عدد الأيام.', 'Enter the number of days.')];
        if ($action === 'extend') {
            $v = $request->validate(['days' => ['required', 'integer'], 'reason' => ['required', 'string', 'min:5', 'max:500']], $msg);
            $this->trials->extend($c, (int) $v['days'], $v['reason']);
        } elseif ($action === 'convert') {
            $this->trials->convert($c, $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null);
        } else {
            $this->trials->lock($c, $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], $msg)['reason']);
        }
        return response()->json(['data' => $this->trials->row($c->refresh())]);
    }

    public function settings(Request $request): JsonResponse
    {
        $d = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:120'], 'read_only_days' => ['required', 'integer', 'min:0', 'max:60'],
            'remind_days' => ['array', 'max:5'], 'remind_days.*' => ['integer', 'min:1', 'max:30'], 'sample' => ['boolean'], 'max_extend_days' => ['required', 'integer', 'min:1', 'max:365'],
            'contact_ar' => ['required', 'string', 'max:300'], 'contact_en' => ['required', 'string', 'max:300'], 'contact_email' => ['nullable', 'email', 'max:150'], 'contact_phone' => ['nullable', 'string', 'max:40'],
        ], ['required' => L::t('هذا الحقل مطلوب', 'This field is required'), 'contact_email.email' => L::t('صيغة البريد غير صحيحة.', 'Invalid email format.')]);
        $d['contact_email'] ??= ''; $d['contact_phone'] ??= '';
        return response()->json(['settings' => $this->trials->saveSettings($d)]);
    }
}
