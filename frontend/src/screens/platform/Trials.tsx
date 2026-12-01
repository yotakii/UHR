import { useEffect, useState } from 'react'
import { Plus, Settings2, CalendarPlus, BadgeCheck, Lock, Send, Users, Activity, Database, Phone, UserRound, Copy, KeyRound } from 'lucide-react'
import { useL, useLang, fmtDate, fmtDateTime } from '../../lib/store'
import { ApiError } from '../../lib/api'
import { useTrials, useCreateTrial, useTrialAction, useSaveTrialSettings, type TrialRow, type TrialSettings, type TrialStatus } from '../../lib/platform'
import { Badge, Btn, Empty, Field, Modal, PageHead, Panel, Tabs, toast } from '../../ui/kit'
import { DecisionDialog } from '../../ui/decision'
import { InviteLinkModal } from '../../ui/invite'
import { CompanyLogo } from '../public/parts'

type Tab = '' | TrialStatus

/** الحسابات التجريبية للشركات: إنشاء بمدة وبيانات تجريبية، متابعة الاستخدام، تمديد، تحويل لاشتراك، قفل */
export function Trials() {
  const L = useL()
  const [tab, setTab] = useState<Tab>('')
  const { data, isLoading } = useTrials(tab)
  const [creating, setCreating] = useState(false)
  const [settings, setSettings] = useState(false)
  const [link, setLink] = useState<{ email: string; link: string } | null>(null)
  const [demo, setDemo] = useState<DemoAccounts | null>(null)
  const c = data?.counts ?? {}
  return <div className="max-w-[1200px] mx-auto space-y-4">
    <PageHead title={L('الحسابات التجريبية', 'Trial accounts')}
      sub={L('أنشئ لكل شركة مهتمة حساباً تجريبياً بمدة محددة. بعد انتهاء المدة يصبح النظام للعرض فقط ثم يُقفل، وتبقى بياناتها محفوظة حتى التحويل لاشتراك.', 'Give each interested company a time-limited trial. When it ends the system becomes view-only, then locks — its data stays until it converts to a subscription.')}
      actions={<><Btn onClick={() => setSettings(true)}><Settings2 size={16} />{L('الإعدادات', 'Settings')}</Btn><Btn kind="primary" onClick={() => setCreating(true)}><Plus size={16} />{L('حساب تجريبي جديد', 'New trial account')}</Btn></>} />
    <Tabs value={tab} onChange={setTab} tabs={[
      { v: '', label: L('الكل', 'All'), count: Object.values(c).reduce((a, b) => a + (b ?? 0), 0) },
      { v: 'trial', label: L('تحت التجربة', 'On trial'), count: c.trial ?? 0 }, { v: 'read_only', label: L('للعرض فقط', 'View-only'), count: c.read_only ?? 0 },
      { v: 'locked', label: L('مقفلة', 'Locked'), count: c.locked ?? 0 }, { v: 'converted', label: L('حُوّلت لاشتراك', 'Converted'), count: c.converted ?? 0 },
    ]} />
    {isLoading && <div className="h-40 rounded-2xl border border-line bg-surface animate-pulse" />}
    {data?.data.length === 0 && <Panel><Empty title={L('لا حسابات تجريبية هنا', 'No trial accounts here')} action={!tab && <Btn kind="primary" onClick={() => setCreating(true)}><Plus size={16} />{L('حساب تجريبي جديد', 'New trial account')}</Btn>}>
      {L('الحساب التجريبي = شركة كاملة على المنصة مع مدة تجربة، يصل لمديرها رابط تفعيل.', 'A trial account is a full company on the platform with a trial period; its admin gets an activation link.')}</Empty></Panel>}
    <div className="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(340px,1fr))]">{data?.data.map(t => <TrialCard key={t.id} t={t} onLink={setLink} />)}</div>
    <CreateTrial open={creating} onClose={() => setCreating(false)} defaults={data?.settings} onCreated={setLink} onAccounts={setDemo} />
    {data && <SettingsModal open={settings} onClose={() => setSettings(false)} s={data.settings} />}
    {link && !demo && <InviteLinkModal email={link.email} link={link.link} onClose={() => setLink(null)} />}
    {demo && <AccountsModal d={demo} onClose={() => { setDemo(null); setLink(null) }} />}
  </div>
}

function StatusBadge({ t }: { t: TrialRow }) {
  const L = useL()
  const m: Record<TrialStatus, [string, 'brand' | 'warn' | 'danger' | 'info' | 'neutral']> = {
    trial: [t.days_left === 1 ? L('آخر يوم', 'Last day') : L(`باقٍ ${t.days_left} ${t.days_left <= 10 ? 'أيام' : 'يوماً'}`, `${t.days_left} days left`), t.days_left <= 3 ? 'warn' : 'brand'],
    read_only: [L('للعرض فقط', 'View-only'), 'warn'], locked: [L('مقفلة', 'Locked'), 'danger'], converted: [L('اشتراك فعّال', 'Subscribed'), 'info'], suspended: [L('معلّقة', 'Suspended'), 'neutral'],
  }
  const [label, tone] = m[t.status]
  return <Badge tone={tone} dot>{label}</Badge>
}

function TrialCard({ t, onLink }: { t: TrialRow; onLink: (v: { email: string; link: string }) => void }) {
  const L = useL(); const lang = useLang()
  const act = useTrialAction()
  const [dlg, setDlg] = useState<'extend' | 'convert' | 'lock' | null>(null)
  const open = t.status !== 'converted'
  const run = (v: Parameters<typeof act.mutateAsync>[0], ok: string) => act.mutateAsync(v).then(r => { if (r.admin) onLink(r.admin); else toast(ok) })
  return <div className="bg-surface border border-line rounded-2xl p-4 flex flex-col gap-3">
    <div className="flex items-start gap-3">
      <CompanyLogo c={t} size={42} />
      <div className="min-w-0 flex-1">
        <div className="font-bold truncate">{lang === 'ar' ? t.name.ar : t.name.en}</div>
        <div className="text-[12px] text-ink-3 ltr text-start truncate">{t.admin?.email ?? '—'}</div>
      </div>
      <StatusBadge t={t} />
    </div>
    <div className="grid grid-cols-2 gap-2 text-[12.5px]">
      <KV k={L('بدأت', 'Started')} v={fmtDate(t.started_at ?? undefined, lang)} />
      <KV k={t.status === 'converted' ? L('حُوّلت', 'Converted') : L('تنتهي', 'Ends')} v={fmtDate((t.status === 'converted' ? t.converted_at : t.ends_at) ?? undefined, lang)} />
      {t.contact && <KV k={<><UserRound size={12} className="inline" /> {L('جهة الاتصال', 'Contact')}</>} v={t.contact} />}
      {t.phone && <KV k={<><Phone size={12} className="inline" /> {L('الهاتف', 'Phone')}</>} v={<a className="ltr inline-block underline" href={`tel:${t.phone.replace(/\s/g, '')}`}>{t.phone}</a>} />}
    </div>
    <div className="rounded-xl bg-canvas/50 border border-line-2 p-3 grid grid-cols-3 gap-2 text-center">
      <Use icon={<Users size={14} />} n={`${t.usage.signed_in_7d}/${t.usage.users}`} label={L('دخلوا هذا الأسبوع', 'Signed in (7d)')} />
      <Use icon={<Activity size={14} />} n={String(t.usage.actions_7d)} label={L('عملية هذا الأسبوع', 'Actions (7d)')} />
      <Use icon={<Database size={14} />} n={String(t.usage.employees)} label={L('موظفاً', 'Employees')} />
    </div>
    <div className="text-[12px] text-ink-3 flex flex-wrap gap-x-3 gap-y-1">
      <span>{t.admin?.activated ? L('فعّل المدير حسابه', 'Admin activated') : L('المدير لم يفعّل حسابه بعد', 'Admin has not activated yet')}</span>
      <span>{L('آخر نشاط:', 'Last activity:')} {t.usage.last_activity ? fmtDateTime(t.usage.last_activity, lang) : '—'}</span>
      {t.sample && <span>{L('ببيانات تجريبية', 'With sample data')}</span>}
      {t.extended_days > 0 && <span>{L(`مُدّدت ${t.extended_days} يوماً`, `Extended ${t.extended_days} days`)}</span>}
    </div>
    {t.note && <p className="text-[12.5px] text-ink-2 whitespace-pre-line">{t.note}</p>}
    {open && <div className="flex flex-wrap gap-2 mt-auto pt-1">
      <Btn size="sm" onClick={() => setDlg('extend')}><CalendarPlus size={15} />{L('تمديد', 'Extend')}</Btn>
      <Btn size="sm" kind="primary" onClick={() => setDlg('convert')}><BadgeCheck size={15} />{L('تحويل لاشتراك', 'Convert')}</Btn>
      {t.status !== 'locked' && <Btn size="sm" kind="danger" onClick={() => setDlg('lock')}><Lock size={15} />{L('قفل الآن', 'Lock now')}</Btn>}
      {t.admin && !t.admin.activated && <Btn size="sm" onClick={() => run({ id: t.id, action: 'resend' }, '').catch(e => toast(e instanceof ApiError ? e.message : String(e)))} disabled={act.isPending}><Send size={15} />{L('رابط تفعيل جديد', 'New activation link')}</Btn>}
    </div>}
    <ExtendModal open={dlg === 'extend'} onClose={() => setDlg(null)} t={t} />
    <DecisionDialog open={dlg === 'convert'} onClose={() => setDlg(null)} title={L('تحويل لاشتراك فعلي', 'Convert to a subscription')} confirmLabel={L('تحويل', 'Convert')}
      subject={L('ينتهي وضع التجربة نهائياً، ويُزال الشريط والقفل، وتبقى كل بيانات الشركة كما هي. اكتب ملاحظة عن الاشتراك (اختياري).', 'The trial ends for good: the banner and lock go away and all company data stays. Add a note about the subscription (optional).')}
      reasonLabel={L('ملاحظة', 'Note')} onConfirm={note => run({ id: t.id, action: 'convert', note }, L('حُوّلت الشركة لاشتراك فعّال', 'Company converted to a subscription'))} />
    <DecisionDialog open={dlg === 'lock'} onClose={() => setDlg(null)} tone="danger" title={L('قفل الحساب التجريبي الآن', 'Lock the trial now')} confirmLabel={L('قفل', 'Lock')} reasonRequired minLength={5}
      subject={L('لن يتمكن مستخدمو الشركة من استخدام النظام حتى التمديد أو التحويل. البيانات لا تُحذف.', 'The company\'s users cannot use the system until you extend or convert. No data is deleted.')}
      reasonLabel={L('السبب', 'Reason')} onConfirm={reason => run({ id: t.id, action: 'lock', reason }, L('أُقفل الحساب', 'Account locked'))} />
  </div>
}

const KV = ({ k, v }: { k: React.ReactNode; v: React.ReactNode }) => <div className="min-w-0"><div className="text-ink-3 text-[11.5px]">{k}</div><div className="font-medium truncate">{v}</div></div>
const Use = ({ icon, n, label }: { icon: React.ReactNode; n: string; label: string }) => <div><div className="flex items-center justify-center gap-1 font-black num text-[16px]">{icon}{n}</div><div className="text-[11px] text-ink-3 leading-4">{label}</div></div>

function ExtendModal({ open, onClose, t }: { open: boolean; onClose: () => void; t: TrialRow }) {
  const L = useL()
  const act = useTrialAction()
  const [days, setDays] = useState('7'); const [reason, setReason] = useState('')
  useEffect(() => { if (open) { setDays('7'); setReason(''); act.reset() } }, [open]) // eslint-disable-line react-hooks/exhaustive-deps
  const e = act.error instanceof ApiError ? act.error : null
  const submit = () => act.mutate({ id: t.id, action: 'extend', days: Number(days), reason }, { onSuccess: () => { toast(L('مُدّدت التجربة', 'Trial extended')); onClose() } })
  return <Modal open={open} onClose={onClose} title={L('تمديد الفترة التجريبية', 'Extend the trial')}
    footer={<><Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn><Btn kind="primary" onClick={submit} disabled={act.isPending}>{L('تمديد', 'Extend')}</Btn></>}>
    <div className="space-y-4">
      <p className="text-[13.5px] text-ink-2">{L('يُضاف التمديد إلى تاريخ النهاية الحالي، أو إلى اليوم إن كانت التجربة قد انتهت، ويعود الحساب للعمل فوراً.', 'Days are added to the current end date, or to today if the trial has ended, and the account works again at once.')}</p>
      <Field label={L('عدد الأيام', 'Days')} req error={e?.field('days')}><input className="field num" type="number" min={1} value={days} onChange={x => setDays(x.target.value)} /></Field>
      <Field label={L('السبب', 'Reason')} req error={e?.field('reason')}><textarea className="field" value={reason} onChange={x => setReason(x.target.value)} /></Field>
    </div>
  </Modal>
}

type DemoAccounts = { company: string; password: string; admin: { email: string; link: string | null }; accounts: { email: string; ar: string; en: string }[] }

function CreateTrial({ open, onClose, defaults, onCreated, onAccounts }: { open: boolean; onClose: () => void; defaults?: TrialSettings; onCreated: (v: { email: string; link: string }) => void; onAccounts: (v: DemoAccounts) => void }) {
  const L = useL()
  const create = useCreateTrial()
  const blank = { name_ar: '', name_en: '', slug: '', admin_email: '', days: String(defaults?.days ?? 14), sample: defaults?.sample ?? true, accounts: false, accounts_password: '', contact: '', phone: '', note: '' }
  const [v, setV] = useState(blank)
  useEffect(() => { if (open) { setV(blank); create.reset() } }, [open]) // eslint-disable-line react-hooks/exhaustive-deps
  const e = create.error instanceof ApiError ? create.error : null
  const set = <K extends keyof typeof v>(k: K, x: (typeof v)[K]) => setV(s => ({ ...s, [k]: x }))
  const submit = () => create.mutate({ ...v, days: Number(v.days) }, { onSuccess: r => { onClose(); if (r.admin.link) onCreated({ email: r.admin.email, link: r.admin.link }); if (r.accounts?.length) onAccounts({ company: v.name_ar, password: v.accounts_password, admin: r.admin, accounts: r.accounts }); toast(L('أُنشئ الحساب التجريبي', 'Trial account created')) } })
  return <Modal open={open} onClose={onClose} width={680} title={L('حساب تجريبي جديد', 'New trial account')}
    footer={<><Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn><Btn kind="primary" onClick={submit} disabled={create.isPending}>{create.isPending ? L('جارٍ الإنشاء…', 'Creating…') : L('إنشاء الحساب', 'Create account')}</Btn></>}>
    <div className="grid sm:grid-cols-2 gap-4">
      <Field label={L('اسم الشركة (عربي)', 'Company name (Arabic)')} req error={e?.field('name_ar')}><input className="field" value={v.name_ar} onChange={x => set('name_ar', x.target.value)} /></Field>
      <Field label={L('اسم الشركة (إنكليزي)', 'Company name (English)')} req error={e?.field('name_en')}><input className="field ltr text-start" value={v.name_en} onChange={x => { const n = x.target.value; setV(s => ({ ...s, name_en: n, slug: s.slug && s.slug !== slugOf(s.name_en) ? s.slug : slugOf(n) })) }} /></Field>
      <Field label={L('المعرّف في الرابط', 'URL name')} req error={e?.field('slug')} hint={<span className="ltr">/c/{v.slug || 'company'}</span>}><input className="field ltr text-start" value={v.slug} onChange={x => set('slug', x.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ''))} /></Field>
      <Field label={L('بريد مدير الشركة', 'Company admin email')} req error={e?.field('admin_email')} hint={L('يصله رابط تفعيل يختار به كلمة مروره', 'Gets an activation link to choose a password')}><input className="field ltr text-start" type="email" value={v.admin_email} onChange={x => set('admin_email', x.target.value)} /></Field>
      <Field label={L('مدة التجربة (أيام)', 'Trial length (days)')} req error={e?.field('days')}><input className="field num" type="number" min={1} max={120} value={v.days} onChange={x => set('days', x.target.value)} /></Field>
      <Field label={L('اسم جهة الاتصال', 'Contact name')}><input className="field" value={v.contact} onChange={x => set('contact', x.target.value)} /></Field>
      <Field label={L('هاتف جهة الاتصال', 'Contact phone')}><input className="field ltr text-start" value={v.phone} onChange={x => set('phone', x.target.value)} /></Field>
      <Field label={L('ملاحظة داخلية', 'Internal note')} hint={L('لا تظهر للشركة', 'Not shown to the company')}><input className="field" value={v.note} onChange={x => set('note', x.target.value)} /></Field>
      <label className="sm:col-span-2 flex gap-3 rounded-xl border border-line p-4 bg-canvas/40 text-[14px]">
        <input type="checkbox" className="mt-1 accent-[var(--primary)]" checked={v.sample} onChange={x => set('sample', x.target.checked)} />
        <span><b>{L('تعبئة ببيانات تجريبية', 'Fill with sample data')}</b><span className="block text-[12.5px] text-ink-3 mt-0.5">{L('أقسام و14 موظفاً بهيكل إداري، حضور آخر أسبوعين، 3 شواغر و8 متقدمين، وعُهد — لتجربة الشاشات فوراً. تظهر داخل هذه الشركة فقط، ويمكن حذفها أو تعديلها من داخلها.', 'Departments, 14 employees with a reporting line, two weeks of attendance, 3 openings with 8 applicants, and assets — to try the screens at once. Visible only inside this company; it can edit or remove them.')}</span></span>
      </label>
      {v.sample && <label className="sm:col-span-2 flex gap-3 rounded-xl border border-line p-4 bg-canvas/40 text-[14px]">
        <input type="checkbox" className="mt-1 accent-[var(--primary)]" checked={v.accounts} onChange={x => set('accounts', x.target.checked)} />
        <span className="flex-1"><b>{L('حسابات لكل الأدوار', 'Accounts for every role')}</b><span className="block text-[12.5px] text-ink-3 mt-0.5">{L('حسابات جاهزة للعرض على الموظفين التجريبيين: مدير النظام، المدير العام، مديرة الموارد البشرية، موظفة موارد بشرية، المدير المالي، مدير قسم، موظفة، ومتقدّم لوظيفة — كلها بكلمة مرور واحدة تختارها هنا، وتعمل فوراً دون رابط تفعيل. مناسبة لعروض التسويق والمبيعات.', 'Ready demo accounts on the sample employees: system admin, general manager, HR director, HR officer, finance manager, department manager, employee and a job applicant — all with one password you choose here, working at once without an activation link. Suited to marketing and sales demos.')}</span>
          {v.accounts && <span className="block mt-3"><Field label={L('كلمة مرور حسابات العرض', 'Demo accounts password')} req error={e?.field('accounts_password')} hint={L('8 أحرف على الأقل', 'At least 8 characters')}><input className="field ltr text-start" value={v.accounts_password} onChange={x => set('accounts_password', x.target.value)} onClick={x => x.preventDefault()} /></Field></span>}
        </span>
      </label>}
    </div>
  </Modal>
}

/** قائمة حسابات العرض بعد الإنشاء: البريد والصفة، مع نسخ الكل */
function AccountsModal({ d, onClose }: { d: DemoAccounts; onClose: () => void }) {
  const L = useL()
  const text = [d.company, ...d.accounts.map(a => `${a.ar}: ${a.email}`), `${L('كلمة المرور', 'Password')}: ${d.password}`].join('\n')
  const copy = () => navigator.clipboard?.writeText(text).then(() => toast(L('نُسخت القائمة', 'List copied')))
  return <Modal open onClose={onClose} width={620} title={L('حسابات العرض جاهزة', 'Demo accounts ready')}
    footer={<><Btn onClick={copy}><Copy size={16} />{L('نسخ القائمة', 'Copy list')}</Btn><Btn kind="primary" onClick={onClose}>{L('تم', 'Done')}</Btn></>}>
    <p className="text-[13.5px] text-ink-2 mb-3">{L('ادخل بأي حساب من صفحة الدخول بكلمة المرور التي اخترتها. البريد للعرض فقط ولا يستقبل رسائل.', 'Sign in with any account from the sign-in page using the password you chose. These addresses are for demos only and receive no mail.')}</p>
    <div className="rounded-xl border border-line divide-y divide-line">
      {d.accounts.map(a => <div key={a.email} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-[13.5px]"><b>{L(a.ar, a.en)}</b><span className="ltr text-ink-2">{a.email}</span></div>)}
    </div>
    <div className="mt-3 flex items-center gap-2 text-[13.5px]"><KeyRound size={16} className="text-ink-3" />{L('كلمة المرور', 'Password')}: <b className="ltr">{d.password}</b></div>
    {d.admin.link && <p className="mt-3 text-[12.5px] text-ink-3">{L('ووصل رابط تفعيل منفصل لبريد مدير الشركة', 'A separate activation link was sent to the company admin email')} <span className="ltr">{d.admin.email}</span>.</p>}
  </Modal>
}

const slugOf = (s: string) => s.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^[^a-z]+|-+$/g, '').slice(0, 40)

function SettingsModal({ open, onClose, s }: { open: boolean; onClose: () => void; s: TrialSettings }) {
  const L = useL()
  const save = useSaveTrialSettings()
  const [v, setV] = useState({ ...s, remind: s.remind_days.join('، ') })
  useEffect(() => { if (open) { setV({ ...s, remind: s.remind_days.join('، ') }); save.reset() } }, [open, s]) // eslint-disable-line react-hooks/exhaustive-deps
  const e = save.error instanceof ApiError ? save.error : null
  const set = <K extends keyof typeof v>(k: K, x: (typeof v)[K]) => setV(o => ({ ...o, [k]: x }))
  const submit = () => {
    const { remind, ...rest } = v
    save.mutate({ ...rest, days: Number(v.days), read_only_days: Number(v.read_only_days), max_extend_days: Number(v.max_extend_days), remind_days: remind.split(/[^0-9]+/).filter(Boolean).map(Number) },
      { onSuccess: () => { toast(L('حُفظت الإعدادات', 'Settings saved')); onClose() } })
  }
  return <Modal open={open} onClose={onClose} width={680} title={L('إعدادات الحسابات التجريبية', 'Trial settings')}
    footer={<><Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn><Btn kind="primary" onClick={submit} disabled={save.isPending}>{L('حفظ', 'Save')}</Btn></>}>
    <div className="grid sm:grid-cols-2 gap-4">
      <Field label={L('المدة الافتراضية (أيام)', 'Default length (days)')} req error={e?.field('days')}><input className="field num" type="number" value={v.days} onChange={x => set('days', Number(x.target.value))} /></Field>
      <Field label={L('مهلة «للعرض فقط» بعد النهاية (أيام)', 'View-only period after the end (days)')} req error={e?.field('read_only_days')} hint={L('0 = يُقفل مباشرة', '0 = locks at once')}><input className="field num" type="number" value={v.read_only_days} onChange={x => set('read_only_days', Number(x.target.value))} /></Field>
      <Field label={L('التذكير قبل النهاية بـ (أيام)', 'Remind before the end (days)')} error={e?.field('remind_days')} hint={L('مثل: 3، 1', 'e.g. 3, 1')}><input className="field" value={v.remind} onChange={x => set('remind', x.target.value)} /></Field>
      <Field label={L('أقصى تمديد في المرة (أيام)', 'Max extension per time (days)')} req error={e?.field('max_extend_days')}><input className="field num" type="number" value={v.max_extend_days} onChange={x => set('max_extend_days', Number(x.target.value))} /></Field>
      <Field label={L('نص التواصل (عربي)', 'Contact text (Arabic)')} req error={e?.field('contact_ar')}><input className="field" value={v.contact_ar} onChange={x => set('contact_ar', x.target.value)} /></Field>
      <Field label={L('نص التواصل (إنكليزي)', 'Contact text (English)')} req error={e?.field('contact_en')}><input className="field ltr text-start" value={v.contact_en} onChange={x => set('contact_en', x.target.value)} /></Field>
      <Field label={L('بريد المبيعات', 'Sales email')} error={e?.field('contact_email')}><input className="field ltr text-start" value={v.contact_email} onChange={x => set('contact_email', x.target.value)} /></Field>
      <Field label={L('هاتف المبيعات', 'Sales phone')}><input className="field ltr text-start" value={v.contact_phone} onChange={x => set('contact_phone', x.target.value)} /></Field>
      <label className="sm:col-span-2 flex gap-3 text-[14px]"><input type="checkbox" className="mt-1 accent-[var(--primary)]" checked={v.sample} onChange={x => set('sample', x.target.checked)} />{L('البيانات التجريبية مختارة افتراضياً عند الإنشاء', 'Sample data checked by default when creating')}</label>
      <p className="sm:col-span-2 text-[12.5px] text-ink-3">{L('يظهر نص التواصل والبريد والهاتف للشركة في شريط التجربة وشاشة القفل. التغييرات تسري على الحسابات الجديدة؛ مهلة «للعرض فقط» تُحفظ لكل حساب عند إنشائه.', 'The contact text, email and phone appear to the company in the trial banner and on the lock screen. Changes apply to new accounts; the view-only period is saved per account when it is created.')}</p>
    </div>
  </Modal>
}
