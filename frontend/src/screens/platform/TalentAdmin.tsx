import { useEffect, useRef, useState } from 'react'
import type { Bi } from '../../lib/types'
import { BadgeCheck, Check, Loader2, Plus, RotateCcw, Search, Sparkles, Upload, X, XCircle } from 'lucide-react'
import { useL, useLang, bi, fmtDate } from '../../lib/store'
import { setQuery, useRoute } from '../../lib/router'
import { ApiError } from '../../lib/api'
import { fileUrl } from '../../lib/console'
import { EmployerReqs, LedgerView } from './TalentEmployersAdmin'
import { Agreements, Commissions } from './TalentCommissions'
import { Reports } from './TalentReports'
import { PREMIUM_STATUS, usePremiumDecide, usePremiumRevoke, useSaveTalentCfg, useTalentAdmin, useTalentCfg, useTalentQr, type PremiumRequest, type TalentAdmin, type TalentCfg } from '../../lib/talent'
import { Badge, Btn, Empty, Field, Modal, PageHead, Panel, Progress, Tabs, toast } from '../../ui/kit'
import { DecisionDialog } from '../../ui/decision'

type Tab = 'requests' | 'profiles' | 'employers' | 'commissions' | 'agreements' | 'reports' | 'ledger' | 'settings'

/** لوحة المنصة «UHR TALENT»: تثبيت دفعات الظهور المميّز يدوياً، الملفات (المميّزون أولاً)، والإعدادات */
export function TalentAdmin() {
  const L = useL(); const lang = useLang()
  const route = useRoute()
  const tab = (route.query.tab as Tab) || 'requests'
  const status = route.query.status || 'pending'
  const [q, setQ] = useState(route.query.q ?? '')
  useEffect(() => { const t = window.setTimeout(() => setQuery({ q: q || undefined }), 350); return () => window.clearTimeout(t) }, [q])
  const { data, isLoading, error, refetch } = useTalentAdmin(status, route.query.q ?? '')
  const c = data?.counts
  return <div className="max-w-[1200px] mx-auto space-y-4">
    <PageHead title="UHR TALENT" sub={L('الملفات المهنية وطلبات الظهور المميّز (دفع يدوي يثبّته فريق المنصة).', 'Professional profiles and featured-listing requests (manual payments confirmed by the platform team).')} />
    <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
      <Kpi label={L('طلبات بانتظار التثبيت', 'Requests awaiting confirmation')} value={c?.pending} tone="brass" />
      <Kpi label={L('ملفات', 'Profiles')} value={c?.profiles} />
      <Kpi label={L('منشورة', 'Published')} value={c?.published} />
      <Kpi label={L('مميّزة الآن', 'Featured now')} value={c?.premium} tone="brass" sub={c && Object.keys(c.paid_month).length ? <>{L('مثبَّت هذا الشهر:', 'Confirmed this month:')} {Object.entries(c.paid_month).map(([k, v]) => <span key={k} className="num ltr ms-1">{Number(v).toLocaleString('en')} {k}</span>)}</> : undefined} />
    </div>
    <Tabs value={tab} onChange={v => setQuery({ tab: v === 'requests' ? undefined : v })} tabs={[{ v: 'requests', label: L('طلبات الظهور المميّز', 'Featured requests'), count: c?.pending }, { v: 'profiles', label: L('الملفات', 'Profiles') }, { v: 'employers', label: L('جهات التوظيف', 'Employers') }, { v: 'commissions', label: L('التوظيفات والعمولات', 'Placements & fees') }, { v: 'agreements', label: L('الاتفاقيات', 'Agreements') }, { v: 'reports', label: L('التقارير المجمّعة', 'Aggregate reports') }, { v: 'ledger', label: L('سجل التعارف', 'Introduction log') }, { v: 'settings', label: L('الإعدادات', 'Settings') }]} />
    {(tab === 'requests' || tab === 'profiles') && <div className="flex flex-wrap gap-2 items-center">
      <label className="relative flex-1 min-w-[220px] max-w-md"><Search size={15} className="absolute top-1/2 -translate-y-1/2 start-3 text-ink-3" />
        <input className="field ps-9" value={q} onChange={e => setQ(e.target.value)} placeholder={L('اسم، بريد، جوال أو رقم الحوالة', 'Name, email, mobile or transfer reference')} /></label>
      {tab === 'requests' && <select className="field !w-auto" value={status} onChange={e => setQuery({ status: e.target.value === 'pending' ? undefined : e.target.value })}>
        {(['pending', 'paid', 'rejected', 'cancelled', 'all'] as const).map(s => <option key={s} value={s}>{s === 'all' ? L('الكل', 'All') : bi(PREMIUM_STATUS[s][0], lang)}</option>)}</select>}
    </div>}
    {error && <Panel><Empty title={L('تعذّر التحميل', 'Could not load')} action={<Btn onClick={() => refetch()}>{L('إعادة المحاولة', 'Retry')}</Btn>}>{error.message}</Empty></Panel>}
    {isLoading && (tab === 'requests' || tab === 'profiles') && <div className="h-40 rounded-2xl border border-line bg-surface animate-pulse" />}
    {tab === 'requests' && data && (data.requests.length ? <div className="grid gap-3">{data.requests.map(r => <RequestCard key={r.id} r={r} focus={route.query.id === String(r.id)} />)}</div> : <Panel><Empty title={L('لا طلبات هنا', 'No requests here')} /></Panel>)}
    {tab === 'profiles' && data && <Profiles rows={data.profiles} govs={data.governorates} />}
    {tab === 'profiles' && data && data.deletions.total > 0 && <Deletions d={data.deletions} />}
    {tab === 'employers' && <EmployerReqs />}
    {tab === 'ledger' && <LedgerView />}
    {tab === 'commissions' && <Commissions />}
    {tab === 'agreements' && <Agreements />}
    {tab === 'reports' && <Reports />}
    {tab === 'settings' && <Settings />}
  </div>
}

function Kpi({ label, value, tone = 'brand', sub }: { label: string; value?: number; tone?: 'brand' | 'brass'; sub?: React.ReactNode }) {
  return <div className="bg-surface border border-line rounded-2xl p-4"><div className={`text-[24px] font-black num ${tone === 'brass' ? 'text-brass' : ''}`}>{value ?? '—'}</div><div className="text-[12px] text-ink-3 mt-1">{label}</div>{sub && <div className="text-[11px] text-ink-3 mt-1">{sub}</div>}</div>
}

function RequestCard({ r, focus }: { r: PremiumRequest; focus: boolean }) {
  const L = useL(); const lang = useLang()
  const [confirm, setConfirm] = useState(false); const [reject, setReject] = useState(false)
  const decide = usePremiumDecide()
  const ref = useRef<HTMLElement>(null)
  useEffect(() => { if (focus) ref.current?.scrollIntoView({ block: 'center' }) }, [focus])
  const p = r.profile
  return <article ref={ref} className={`rounded-2xl border bg-surface p-4 ${focus ? 'border-brand ring-2 ring-brand/30' : 'border-line'}`}>
    <div className="flex flex-wrap items-start gap-3">
      <div className="flex-1 min-w-[220px]">
        <div className="flex flex-wrap items-center gap-2"><span className="font-semibold text-[15px]">{p ? (lang === 'en' && p.name_en ? p.name_en : p.name) : L('ملف محذوف', 'Deleted profile')}</span>
          <Badge tone={PREMIUM_STATUS[r.status][1]} dot>{bi(PREMIUM_STATUS[r.status][0], lang)}</Badge>
          {p?.premium_until && new Date(p.premium_until) > new Date() && <Badge tone="brass"><Sparkles size={11} className="inline -mt-0.5" /> {L('مميّز حتى', 'Featured until')} {fmtDate(p.premium_until, lang)}</Badge>}</div>
        {p && <div className="text-[13px] text-ink-2"><span className="ltr">{p.email}</span>{p.phone && <> · <span className="ltr">{p.phone}</span></>} · {L('اكتمال', 'Complete')} <span className="num">{p.completeness}%</span></div>}
        <div className="text-[13px] mt-1">{bi(r.label, lang)} · <b className="num ltr">{r.amount.toLocaleString('en')} {r.currency}</b> · <span className="num">{r.days}</span> {L('يوماً', 'days')} · <span className="text-ink-3">{fmtDate(r.created_at, lang)}</span></div>
        {r.note && <div className="text-[13px] text-ink-2 mt-1">«{r.note}»</div>}
        {r.status === 'paid' && <div className="text-[12px] text-ink-3 mt-1">{L('مثبَّت:', 'Confirmed:')} <span className="num ltr">{r.paid_amount?.toLocaleString('en')} {r.currency}</span> · {L('المرجع', 'Ref')} <span className="ltr">{r.reference}</span> · {fmtDate(r.paid_on ?? undefined, lang)} → {fmtDate(r.ends_at ?? undefined, lang)}{r.decider ? ` · ${r.decider}` : ''}</div>}
        {r.status === 'rejected' && r.decision_note && <div className="text-[12px] text-danger mt-1">{r.decision_note}</div>}
      </div>
      <div className="flex flex-wrap gap-2 items-center">
        {r.receipt_file_id ? <a href={fileUrl(r.receipt_file_id, true)} target="_blank" rel="noreferrer" className="text-[13px] text-brand underline">{L('عرض الإيصال', 'View receipt')}</a> : <span className="text-[12px] text-ink-3">{L('بلا إيصال', 'No receipt')}</span>}
        {r.status === 'pending' && <><Btn kind="primary" icon={<Check size={15} />} onClick={() => setConfirm(true)}>{L('تثبيت الدفع', 'Confirm payment')}</Btn>
          <Btn kind="danger" icon={<XCircle size={15} />} onClick={() => setReject(true)}>{L('رفض', 'Reject')}</Btn></>}
      </div>
    </div>
    {confirm && <ConfirmPayment r={r} onClose={() => setConfirm(false)} />}
    <DecisionDialog open={reject} onClose={() => setReject(false)} tone="danger" reasonRequired title={L('رفض طلب الاشتراك', 'Reject the request')}
      subject={<>{p?.name} — {bi(r.label, lang)}</>} reasonLabel={L('السبب (يصل لصاحب الطلب)', 'Reason (sent to the requester)')} confirmLabel={L('تأكيد الرفض', 'Confirm rejection')}
      presets={[L('لم تصل الحوالة إلى الحساب بعد.', 'The transfer has not arrived yet.'), L('المبلغ المحوَّل أقل من قيمة الباقة.', 'The amount transferred is less than the package price.')]}
      onConfirm={note => decide.mutateAsync({ id: r.id, decision: 'rejected', note }).then(() => toast(L('رُفض الطلب وأُبلغ صاحبه', 'Rejected — the requester was notified')))} />
  </article>
}

/** تثبيت الدفع: المبلغ المستلم، مرجع الحوالة، التاريخ، والمدة (افتراضياً مدة الباقة) — بخطوتي تأكيد */
function ConfirmPayment({ r, onClose }: { r: PremiumRequest; onClose: () => void }) {
  const L = useL()
  const decide = usePremiumDecide()
  const [v, setV] = useState({ paid_amount: String(r.amount), reference: '', paid_on: new Date().toISOString().slice(0, 10), days: String(r.days), note: '' })
  const [sure, setSure] = useState(false)
  const err = decide.error instanceof ApiError ? decide.error : null
  const ok = Number(v.paid_amount) > 0 && v.reference.trim() && v.paid_on && Number(v.days) > 0
  return <Modal open onClose={onClose} title={L('تثبيت الدفع', 'Confirm payment')} width={520} footer={<>
    <Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn>
    {!sure ? <Btn kind="primary" disabled={!ok} onClick={() => setSure(true)}>{L('متابعة', 'Continue')}</Btn>
      : <Btn kind="primary" disabled={decide.isPending} icon={<BadgeCheck size={15} />} onClick={() => decide.mutateAsync({ id: r.id, decision: 'paid', paid_amount: Number(v.paid_amount), reference: v.reference.trim(), paid_on: v.paid_on, days: Number(v.days), note: v.note.trim() || undefined })
          .then(() => { toast(L('ثُبّت الدفع وأصبح الملف مميّزاً', 'Payment confirmed — the profile is featured')); onClose() }).catch(() => setSure(false))}>{L('تأكيد التثبيت', 'Confirm')}</Btn>}</>}>
    <div className="grid sm:grid-cols-2 gap-3">
      <Field req label={L(`المبلغ المستلم (${r.currency})`, `Amount received (${r.currency})`)} error={err?.field('paid_amount')}><input type="number" min={0} step="0.01" className="field num" value={v.paid_amount} onChange={e => { setV({ ...v, paid_amount: e.target.value }); setSure(false) }} /></Field>
      <Field req label={L('رقم الحوالة / المرجع', 'Transfer reference')} error={err?.field('reference')}><input className="field ltr text-start" value={v.reference} maxLength={80} onChange={e => { setV({ ...v, reference: e.target.value }); setSure(false) }} autoFocus /></Field>
      <Field req label={L('تاريخ الوصول', 'Date received')} error={err?.field('paid_on')}><input type="date" className="field" value={v.paid_on} onChange={e => { setV({ ...v, paid_on: e.target.value }); setSure(false) }} /></Field>
      <Field req label={L('المدة (يوماً)', 'Duration (days)')} error={err?.field('days')}><input type="number" min={1} className="field num" value={v.days} onChange={e => { setV({ ...v, days: e.target.value }); setSure(false) }} /></Field>
      <Field label={L('ملاحظة داخلية (اختياري)', 'Internal note (optional)')} className="sm:col-span-2"><input className="field" value={v.note} maxLength={500} onChange={e => setV({ ...v, note: e.target.value })} /></Field>
    </div>
    {sure && <div className="mt-3 rounded-lg bg-brand-soft/50 border border-brand/30 px-3 py-2 text-[13px]">{L('سيصبح الملف مميّزاً ويُبلَّغ صاحبه بالبريد والإشعار. التجديد يمتد من نهاية المدة الحالية إن وُجدت.', 'The profile becomes featured and the owner is notified by email and in-app. Renewals extend from the current end date.')}</div>}
    {err && !err.field('paid_amount') && !err.field('reference') && !err.field('paid_on') && <div role="alert" className="mt-3 text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.message}</div>}
  </Modal>
}

function Profiles({ rows, govs }: { rows: import('../../lib/talent').TalentRow[]; govs: import('../../lib/talent').Gov[] }) {
  const L = useL(); const lang = useLang()
  const revoke = usePremiumRevoke()
  const [end, setEnd] = useState<number | null>(null)
  const st = { draft: L('خاص', 'Private'), published: L('منشور', 'Published'), paused: L('متوقف', 'Paused') } as Record<string, string>
  if (!rows.length) return <Panel><Empty title={L('لا ملفات بعد', 'No profiles yet')} /></Panel>
  return <Panel pad={false}><table className="tbl w-full"><thead><tr><th>{L('الاسم', 'Name')}</th><th className="hidden md:table-cell">{L('المحافظة', 'Governorate')}</th><th>{L('الحالة', 'Status')}</th><th className="hidden sm:table-cell">{L('الاكتمال', 'Complete')}</th><th>{L('مميّز', 'Featured')}</th></tr></thead>
    <tbody>{rows.map(p => <tr key={p.id}>
      <td><div className="font-medium">{lang === 'en' && p.name_en ? p.name_en : p.name}</div><div className="text-[12px] text-ink-3 ltr text-start break-all">{p.email}</div>{p.headline && <div className="text-[12px] text-ink-2 truncate max-w-[280px]">{p.headline}</div>}</td>
      <td className="hidden md:table-cell">{bi(govs.find(g => g.code === p.governorate), lang) || '—'}</td>
      <td><Badge tone={p.status === 'published' ? 'brand' : p.status === 'paused' ? 'brass' : 'neutral'}>{st[p.status]}</Badge></td>
      <td className="hidden sm:table-cell"><div className="flex items-center gap-2 min-w-[110px]"><div className="flex-1"><Progress value={p.completeness} /></div><span className="num text-[12px]">{p.completeness}%</span></div></td>
      <td>{p.premium ? <div className="flex flex-wrap items-center gap-1.5"><Badge tone="brass"><Sparkles size={11} className="inline -mt-0.5" /> {fmtDate(p.premium_until ?? undefined, lang)}</Badge>
        <button className="text-[12px] text-danger underline" onClick={() => setEnd(p.id)}>{L('إنهاء', 'End')}</button></div> : <span className="text-ink-3">—</span>}</td>
    </tr>)}</tbody></table>
    <DecisionDialog open={end !== null} onClose={() => setEnd(null)} tone="danger" reasonRequired title={L('إنهاء الظهور المميّز مبكراً', 'End the featured listing early')}
      subject={rows.find(r => r.id === end)?.name} reasonLabel={L('السبب (يصل لصاحب الملف)', 'Reason (sent to the profile owner)')} confirmLabel={L('تأكيد الإنهاء', 'Confirm')}
      onConfirm={reason => revoke.mutateAsync({ id: end!, reason }).then(() => toast(L('انتهى الظهور المميّز', 'Featured listing ended')))} />
  </Panel>
}

/** الإعدادات: التشغيل، الحد الأدنى للعمر وللنشر، الباقات، الحساب البنكي و QR، التذكير، واقتراحات المهارات */
function Settings() {
  const L = useL()
  const { data } = useTalentCfg()
  const save = useSaveTalentCfg(); const qr = useTalentQr()
  const [v, setV] = useState<TalentCfg | null>(null)
  const [skill, setSkill] = useState({ ar: '', en: '' })
  const ref = useRef<HTMLInputElement>(null)
  // الإعدادات القديمة قد تحمل المهارات نصوصاً فقط
  useEffect(() => { if (data && !v) setV({ ...data.data, skills: (data.data.skills as (Bi | string)[]).map(s => typeof s === 'string' ? { ar: s, en: /[\u0600-\u06FF]/.test(s) ? '' : s } : s) }) }, [data, v])
  const addSkill = () => { if (!v || !skill.ar.trim()) return; setV({ ...v, skills: [...v.skills, { ar: skill.ar.trim(), en: skill.en.trim() }] }); setSkill({ ar: '', en: '' }) }
  const err = save.error instanceof ApiError ? save.error : null
  if (!v || !data) return <div className="h-40 rounded-2xl border border-line bg-surface animate-pulse" />
  const pr = v.premium
  const setP = (x: Partial<TalentCfg['premium']>) => setV({ ...v, premium: { ...pr, ...x } })
  const setBank = (k: keyof TalentCfg['premium']['bank'], x: string) => setP({ bank: { ...pr.bank, [k]: x } })
  const qrId = data.data.premium.qr_file_id
  return <div className="space-y-4">
    {!data.ready && <div className="rounded-xl border border-brass/40 bg-brass-soft/40 px-4 py-3 text-[13px]">{L('الاشتراك المميّز غير ظاهر لأصحاب الملفات بعد: يلزم تفعيله، وإدخال رقم حساب أو IBAN، وسعر لباقة واحدة على الأقل.', 'Featured listing is not offered yet: turn it on, enter an account number or IBAN, and price at least one package.')}</div>}
    <Panel title={L('عام', 'General')}><div className="grid sm:grid-cols-3 gap-3">
      <label className="flex items-center gap-2 text-[14px] sm:col-span-3"><input type="checkbox" checked={v.enabled} onChange={e => setV({ ...v, enabled: e.target.checked })} />{L('التسجيل وإنشاء الملفات مفتوح', 'Sign-up and profiles open')}</label>
      <Field label={L('الحد الأدنى للعمر', 'Minimum age')} error={err?.field('min_age')}><input type="number" className="field num" value={v.min_age} onChange={e => setV({ ...v, min_age: Number(e.target.value) })} /></Field>
      <Field label={L('أصغر مجموعة في التقارير المجمّعة (k)', 'Smallest group in aggregate reports (k)')} error={err?.field('reports.k_min')}><input type="number" min={5} className="field num" value={v.reports.k_min} onChange={e => setV({ ...v, reports: { k_min: Number(e.target.value) } })} /></Field>
      <Field label={L('الاكتمال المطلوب للنشر %', 'Completeness to publish %')} error={err?.field('publish_min')}><input type="number" className="field num" value={v.publish_min} onChange={e => setV({ ...v, publish_min: Number(e.target.value) })} /></Field>
      <label className="flex items-start gap-2 text-[14px] sm:col-span-3"><input type="checkbox" className="mt-1" checked={v.verify.required} onChange={e => setV({ ...v, verify: { ...v.verify, required: e.target.checked } })} />
        <span>{L('تأكيد البريد الإلكتروني قبل أول دخول', 'Confirm the email before the first sign-in')}<span className="block text-[12px] text-ink-3">{L('يصل رابط تأكيد إلى بريد من ينشئ حساباً، ولا يعمل الحساب قبل فتحه.', 'A confirmation link is emailed to each new account; the account cannot be used until it is opened.')}</span></span></label>
      <Field label={L('صلاحية رابط التأكيد (ساعات)', 'Confirmation link validity (hours)')} error={err?.field('verify.hours')}><input type="number" min={1} max={336} className="field num" value={v.verify.hours} onChange={e => setV({ ...v, verify: { ...v.verify, hours: Number(e.target.value) } })} /></Field>
      <Field label={L('حذف الحسابات غير المؤكدة بعد (أيام)', 'Delete unconfirmed accounts after (days)')} error={err?.field('verify.purge_days')}><input type="number" min={1} max={90} className="field num" value={v.verify.purge_days} onChange={e => setV({ ...v, verify: { ...v.verify, purge_days: Number(e.target.value) } })} /></Field>
    </div></Panel>
    <Panel title={L('الظهور المميّز', 'Featured listing')}><div className="space-y-4">
      <div className="flex flex-wrap gap-4 items-end"><label className="flex items-center gap-2 text-[14px]"><input type="checkbox" checked={pr.enabled} onChange={e => setP({ enabled: e.target.checked })} />{L('مفعّل', 'Enabled')}</label>
        <Field label={L('التذكير قبل الانتهاء (أيام)', 'Remind before end (days)')}><input type="number" className="field num !w-28" value={pr.remind_days} onChange={e => setP({ remind_days: Number(e.target.value) })} /></Field></div>
      <div><div className="font-semibold text-[14px] mb-2">{L('الباقات', 'Packages')} <span className="text-[12px] text-ink-3 font-normal">{L('(المبلغ 0 = لا تظهر)', '(amount 0 = hidden)')}</span></div>
        <div className="space-y-2">{pr.packages.map((x, i) => <div key={i} className="grid gap-2 [grid-template-columns:repeat(auto-fill,minmax(120px,1fr))] items-end rounded-xl border border-line p-2.5">
          <Field label={L('الرمز', 'Key')} error={err?.field(`premium.packages.${i}.key`)}><input className="field ltr text-start" value={x.key} onChange={e => setP({ packages: pr.packages.map((y, j) => j === i ? { ...y, key: e.target.value } : y) })} /></Field>
          <Field label={L('الاسم', 'Name')}><input className="field" value={x.ar} onChange={e => setP({ packages: pr.packages.map((y, j) => j === i ? { ...y, ar: e.target.value } : y) })} /></Field>
          <Field label="English"><input className="field ltr text-start" value={x.en} onChange={e => setP({ packages: pr.packages.map((y, j) => j === i ? { ...y, en: e.target.value } : y) })} /></Field>
          <Field label={L('الأيام', 'Days')}><input type="number" className="field num" value={x.days} onChange={e => setP({ packages: pr.packages.map((y, j) => j === i ? { ...y, days: Number(e.target.value) } : y) })} /></Field>
          <Field label={L('المبلغ', 'Amount')}><input type="number" min={0} className="field num" value={x.amount} onChange={e => setP({ packages: pr.packages.map((y, j) => j === i ? { ...y, amount: Number(e.target.value) } : y) })} /></Field>
          <div className="flex gap-1.5 items-end"><Field label={L('العملة', 'Currency')} className="flex-1"><input className="field ltr text-start uppercase" maxLength={3} value={x.currency} onChange={e => setP({ packages: pr.packages.map((y, j) => j === i ? { ...y, currency: e.target.value.toUpperCase() } : y) })} /></Field>
            <button className="h-9 px-2 rounded-lg hover:bg-sub text-ink-3" aria-label={L('حذف', 'Remove')} onClick={() => setP({ packages: pr.packages.filter((_, j) => j !== i) })}><X size={15} /></button></div>
        </div>)}</div>
        {pr.packages.length < 8 && <Btn size="sm" className="mt-2" icon={<Plus size={14} />} onClick={() => setP({ packages: [...pr.packages, { key: `p${pr.packages.length + 1}`, ar: '', en: '', days: 30, amount: 0, currency: 'USD' }] })}>{L('إضافة باقة', 'Add package')}</Btn>}
      </div>
      <div className="grid sm:grid-cols-2 gap-3">
        <Field label={L('اسم البنك', 'Bank name')}><input className="field" value={pr.bank.name} onChange={e => setBank('name', e.target.value)} /></Field>
        <Field label={L('اسم صاحب الحساب', 'Account holder')}><input className="field" value={pr.bank.holder} onChange={e => setBank('holder', e.target.value)} /></Field>
        <Field label={L('رقم الحساب', 'Account number')}><input className="field ltr text-start" value={pr.bank.account} onChange={e => setBank('account', e.target.value)} /></Field>
        <Field label="IBAN"><input className="field ltr text-start" value={pr.bank.iban} onChange={e => setBank('iban', e.target.value)} /></Field>
        <Field label={L('تعليمات الدفع', 'Payment instructions')}><textarea className="field" rows={2} value={pr.bank.note_ar} onChange={e => setBank('note_ar', e.target.value)} /></Field>
        <Field label="Instructions (English)"><textarea className="field ltr text-start" rows={2} value={pr.bank.note_en} onChange={e => setBank('note_en', e.target.value)} /></Field>
      </div>
      <div className="flex flex-wrap items-center gap-3"><div className="font-semibold text-[14px]">{L('رمز QR للحساب', 'Account QR code')}</div>
        {qrId ? <img src={fileUrl(qrId, true)} alt="QR" className="size-24 rounded-lg border border-line bg-white p-1" /> : <span className="text-[13px] text-ink-3">{L('لا يوجد', 'None')}</span>}
        <Btn size="sm" icon={qr.isPending ? <Loader2 size={14} className="animate-spin" /> : <Upload size={14} />} onClick={() => ref.current?.click()}>{qrId ? L('استبدال', 'Replace') : L('رفع صورة QR', 'Upload QR image')}</Btn>
        {qrId && <Btn size="sm" kind="ghost" onClick={() => qr.mutate(null)}>{L('إزالة', 'Remove')}</Btn>}
        <input ref={ref} type="file" hidden accept="image/png,image/jpeg,image/webp" onChange={e => { const f = e.target.files?.[0]; if (f) qr.mutate(f, { onSuccess: () => toast(L('حُفظ رمز QR', 'QR saved')), onError: x => toast(x.message) }); e.target.value = '' }} /></div>
    </div></Panel>
    <Panel title={L('طلبات التعارف وجهات التوظيف', 'Introductions & employers')}><div className="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(180px,1fr))]">
      <label className="flex items-center gap-2 text-[14px] col-span-full"><input type="checkbox" checked={v.intro.open_registration} onChange={e => setV({ ...v, intro: { ...v.intro, open_registration: e.target.checked } })} />{L('تسجيل جهات التوظيف من البوابة مفتوح', 'Employer sign-up from the portal is open')}</label>
      <label className="flex items-start gap-2 text-[14px] col-span-full"><input type="checkbox" className="mt-1" checked={v.intro.block_contacts} onChange={e => setV({ ...v, intro: { ...v.intro, block_contacts: e.target.checked } })} />
        <span>{L('منع وسائل التواصل قبل القبول', 'Block contact details before acceptance')}<span className="block text-[12px] text-ink-3">{L('تُرفض رسالة التعارف وملاحظة الاعتذار ونصوص الملف الظاهرة للجهات إن تضمنت هاتفاً أو بريداً أو رابطاً أو حساب مراسلة أو طلباً لها، حتى لا يتم التوظيف خارج المنصة.', 'Introduction messages, decline notes and profile texts shown to employers are refused if they contain a phone, email, link, messaging account or a request for one, so hiring does not bypass the platform.')}</span></span></label>
      {([['expire_days', L('مهلة الرد (أيام)', 'Reply period (days)')], ['remind_hours', L('التذكير قبل الانتهاء (ساعات)', 'Reminder before expiry (hours)')], ['block_days', L('المنع بعد الاعتذار (أيام)', 'Wait after a decline (days)')],
        ['salary_ratio', L('أقصى نسبة أعلى/أدنى للراتب', 'Max salary high/low ratio')], ['daily_views', L('مشاهدات الجهة يومياً', 'Employer views per day')], ['daily_intros', L('طلبات الجهة يومياً', 'Employer requests per day')]] as const).map(([k, t]) =>
        <Field key={k} label={t} error={err?.field(`intro.${k}`)}><input type="number" min={0} step={k === 'salary_ratio' ? 0.5 : 1} className="field num" value={v.intro[k]} onChange={e => setV({ ...v, intro: { ...v.intro, [k]: Number(e.target.value) } })} /></Field>)}
    </div>
      <div className="mt-4 font-semibold text-[14px]">{L('أوزان الملاءمة للوظيفة (المجموع 100)', 'Job-fit weights (total 100)')} <span className={`num ${Object.values(v.match).reduce((a, b) => a + b, 0) === 100 ? 'text-ink-3' : 'text-danger'}`}>{Object.values(v.match).reduce((a, b) => a + b, 0)}</span></div>
      <div className="mt-2 grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(140px,1fr))]">{([['skills', L('المهارات', 'Skills')], ['role', L('المسمى', 'Role')], ['degree', L('المؤهل', 'Degree')], ['place', L('المكان', 'Location')], ['languages', L('اللغات', 'Languages')]] as const).map(([k, t]) =>
        <Field key={k} label={t}><input type="number" min={0} max={100} className="field num" value={v.match[k]} onChange={e => setV({ ...v, match: { ...v.match, [k]: Number(e.target.value) } })} /></Field>)}</div>
      {err?.field('match') && <div className="text-[13px] text-danger mt-2">{err.field('match')}</div>}
      <p className="text-[12px] text-ink-3 mt-2">{L('الجنس والعمر والجنسية والصورة والاسم لا تدخل في الملاءمة، والاشتراك المميّز لا يغيّرها.', 'Gender, age, nationality, photo and name never enter the fit, and featured status does not change it.')}</p>
    </Panel>
    <Panel title={L('الاتفاقية الافتراضية لجهات التوظيف', 'Default employer agreement')} sub={L('تُطبَّق على كل جهة ليس لها اتفاقية مخصّصة، ونسخة منها تُحفظ مع كل توظيف. لا رسوم على الباحث عن عمل.', 'Applies to every employer without a custom agreement; a copy is kept with each placement. Job seekers are never charged.')}>
      <div className="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(170px,1fr))]">
        <Field label={L('نموذج الرسم', 'Fee model')}><select className="field" value={v.commission.fee_model} onChange={e => setV({ ...v, commission: { ...v.commission, fee_model: e.target.value as 'percent' } })}><option value="percent">{L('نسبة من الراتب السنوي', '% of annual salary')}</option><option value="fixed">{L('مبلغ ثابت', 'Fixed amount')}</option></select></Field>
        {([['fee_value', v.commission.fee_model === 'percent' ? L('النسبة %', 'Percent %') : L('المبلغ', 'Amount')], ['cap', L('السقف (0 = بلا سقف)', 'Cap (0 = none)')], ['protection_days', L('فترة الحماية (أيام)', 'Protection (days)')], ['guarantee_days', L('فترة الضمان (أيام)', 'Guarantee (days)')], ['payment_days', L('مهلة السداد (أيام)', 'Payment terms (days)')]] as const).map(([k, t]) =>
          <Field key={k} label={t} error={err?.field(`commission.${k}`)}><input type="number" min={0} className="field num" value={v.commission[k]} onChange={e => setV({ ...v, commission: { ...v.commission, [k]: Number(e.target.value) } })} /></Field>)}
        <Field label={L('العملة', 'Currency')}><input className="field ltr text-start uppercase" maxLength={3} value={v.commission.currency} onChange={e => setV({ ...v, commission: { ...v.commission, currency: e.target.value.toUpperCase() } })} /></Field>
      </div>
    </Panel>
    <Panel title={L('اقتراحات المهارات', 'Skill suggestions')} sub={L('تظهر لأصحاب الملفات بلغة الواجهة، ويُحفظ الاسمان معاً لتظهر المهارة بالإنكليزية في السيرة الإنكليزية.', 'Shown to profile owners in their language; both names are saved so the skill appears in English on the English CV.')}>
      <div className="flex flex-wrap gap-2 mb-2"><input className="field flex-1 min-w-[160px]" placeholder={L('الاسم بالعربية', 'Arabic name')} value={skill.ar} maxLength={60} onChange={e => setSkill({ ...skill, ar: e.target.value })} onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); addSkill() } }} />
        <input className="field flex-1 min-w-[160px] ltr text-start" placeholder={L('الاسم بالإنكليزية', 'English name')} value={skill.en} maxLength={60} onChange={e => setSkill({ ...skill, en: e.target.value })} onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); addSkill() } }} />
        <Btn icon={<Plus size={14} />} disabled={!skill.ar.trim()} onClick={addSkill}>{L('إضافة', 'Add')}</Btn></div>
      {err?.field('skills') && <div className="text-[13px] text-danger mb-2">{err.field('skills')}</div>}
      <div className="flex flex-wrap gap-1.5">{v.skills.map((s, i) => <span key={i} className="h-7 ps-3 pe-1 rounded-full bg-sub text-[12px] inline-flex items-center gap-1">{s.ar}{s.en ? <span className="ltr text-ink-3">· {s.en}</span> : <span className="text-danger">· {L('بلا إنكليزي', 'no English')}</span>}<button aria-label={L('حذف', 'Remove')} onClick={() => setV({ ...v, skills: v.skills.filter((_, j) => j !== i) })}><X size={12} /></button></span>)}</div>
    </Panel>
    <Panel title={L('أسباب حذف الملف المهني', 'Reasons for deleting a profile')} sub={L('يختار صاحب الملف أحدها عند الحذف. «سبب آخر» (other) ثابت ويُطلب معه توضيح. تغيير الرمز يفصل الإحصاءات السابقة عن السبب.', 'Owners pick one when deleting. «Another reason» (other) is fixed and needs details. Changing a key separates earlier statistics from it.')}>
      {err?.field('delete_reasons') && <div className="text-[13px] text-danger mb-2">{err.field('delete_reasons')}</div>}
      <div className="space-y-2">{v.delete_reasons.map((r, i) => {
        const fixed = r.key === 'other'
        const upd = (x: Partial<typeof r>) => setV({ ...v, delete_reasons: v.delete_reasons.map((y, j) => j === i ? { ...y, ...x } : y) })
        return <div key={i} className="grid gap-2 items-start [grid-template-columns:repeat(auto-fill,minmax(150px,1fr))_auto]">
          <Field label={L('الرمز', 'Key')} error={err?.field(`delete_reasons.${i}.key`)}><input className="field ltr text-start" value={r.key} maxLength={30} disabled={fixed} onChange={e => upd({ key: e.target.value.toLowerCase().replace(/[^a-z0-9_]/g, '') })} /></Field>
          <Field label={L('بالعربية', 'Arabic')} error={err?.field(`delete_reasons.${i}.ar`)}><input className="field" value={r.ar} maxLength={80} onChange={e => upd({ ar: e.target.value })} /></Field>
          <Field label={L('بالإنكليزية', 'English')} error={err?.field(`delete_reasons.${i}.en`)}><input className="field ltr text-start" value={r.en} maxLength={80} onChange={e => upd({ en: e.target.value })} /></Field>
          <div className="pt-6"><Btn kind="ghost" aria-label={L('حذف', 'Remove')} disabled={fixed || v.delete_reasons.length <= 2} onClick={() => setV({ ...v, delete_reasons: v.delete_reasons.filter((_, j) => j !== i) })}><X size={14} /></Btn></div>
        </div>
      })}</div>
      <div className="mt-3"><Btn icon={<Plus size={14} />} disabled={v.delete_reasons.length >= 12} onClick={() => {
        const other = v.delete_reasons.findIndex(r => r.key === 'other'); const row = { key: `reason_${v.delete_reasons.length + 1}`, ar: '', en: '' }
        const list = [...v.delete_reasons]; list.splice(other < 0 ? list.length : other, 0, row); setV({ ...v, delete_reasons: list })
      }}>{L('إضافة سبب', 'Add a reason')}</Btn></div>
    </Panel>
    {err && <div role="alert" className="text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.message}</div>}
    <div className="flex flex-wrap justify-end gap-2">
      <Btn icon={<RotateCcw size={15} />} onClick={() => setV({ ...data.defaults, premium: { ...data.defaults.premium, qr_file_id: v.premium.qr_file_id } })}>{L('استعادة الافتراضي', 'Reset to defaults')}</Btn>
      <Btn kind="primary" disabled={save.isPending} onClick={() => save.mutateAsync(v).then(() => toast(L('حُفظت الإعدادات', 'Settings saved'))).catch(() => null)}>{L('حفظ', 'Save')}</Btn>
    </div>
  </div>
}

/** أسباب حذف الملفات المهنية خلال آخر 90 يوماً (ملاحظة العميل) — لتحسين المنصة */
function Deletions({ d }: { d: TalentAdmin['deletions'] }) {
  const L = useL(); const lang = useLang()
  return <Panel title={L(`أسباب حذف الملفات — آخر 90 يوماً (${d.total})`, `Why profiles were deleted — last 90 days (${d.total})`)}>
    <div className="space-y-2 text-[13px]">
      {d.reasons.map(r => <div key={r.key} className="flex items-center gap-3"><span className="w-56 max-w-[50%] truncate">{lang === 'en' ? r.en : r.ar}</span>
        <div className="flex-1 h-2 rounded-full bg-sub overflow-hidden"><div className="h-full bg-brand" style={{ width: `${Math.round(r.count / d.total * 100)}%` }} /></div><span className="num w-8 text-end">{r.count}</span></div>)}
      {d.notes.length > 0 && <ul className="mt-3 border-t border-line pt-3 space-y-1.5 text-ink-2">{d.notes.map((n, i) => <li key={i}>«{n.note}» <span className="text-ink-3 text-[12px]">· {fmtDate(n.at, lang)}</span></li>)}</ul>}
    </div>
  </Panel>
}
