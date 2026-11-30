import { useState } from 'react'
import { BadgeCheck, FileText, Pencil, Plus, ShieldCheck } from 'lucide-react'
import { useL, useLang, bi, fmtDate } from '../../lib/store'
import { ApiError } from '../../lib/api'
import { FEE_STATUS, useAgreements, useCommissions, useFeeAction, useManualPlacement, useSaveAgreement, type AcceptedIntro, type Agreement, type Placement } from '../../lib/talent'
import { Badge, Btn, Empty, Field, Modal, Panel, toast } from '../../ui/kit'

const money = (n: number | null | undefined, c: string) => n === null || n === undefined ? '—' : `${n.toLocaleString('en', { maximumFractionDigits: 2 })} ${c}`

/** العمولات (29d): مؤشرات المنصة، التوظيفات ورسومها (فاتورة، سداد يدوي، سعر صرف، إعفاء)، وتسجيل توظيف لتعارف مقبول */
export function Commissions() {
  const L = useL(); const lang = useLang()
  const [st, setSt] = useState('open')
  const { data, isLoading } = useCommissions(st)
  const [manual, setManual] = useState<AcceptedIntro | null>(null)
  const k = data?.kpis
  const tile = (v: React.ReactNode, t: string, strong = false) => <div className={`rounded-2xl border p-4 ${strong ? 'border-brand/50 bg-brand-soft/30' : 'border-line bg-surface'}`}><div className="text-[22px] font-black num">{v ?? '—'}</div><div className="text-[12px] text-ink-3 mt-1">{t}</div></div>
  return <div className="space-y-4">
    {k && <div className="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(160px,1fr))]">
      {tile(k.retained_90, L('توظيفات استمرت 90 يوماً (المؤشر الأعلى)', 'Hires retained 90 days (north star)'), true)}
      {tile(`${k.published}/${k.profiles}`, L('ملفات منشورة', 'Published profiles'))}{tile(`${k.verified_pct}%`, L('نسبة الموثّقين من المنشورة', 'Verified share'))}
      {tile(k.employers, L('جهات أرسلت طلبات', 'Employers active'))}{tile(k.intros, L('طلبات تعارف', 'Introductions'))}{tile(`${k.accept_pct}%`, L('نسبة القبول', 'Acceptance rate'))}
      {tile(k.days_to_first_intro ?? '—', L('أيام حتى أول طلب', 'Days to first request'))}{tile(k.placements, L('توظيفات', 'Placements'))}{tile(k.days_to_hire ?? '—', L('أيام من القبول للمباشرة', 'Days acceptance → start'))}
      {tile(k.retention_90_pct === null ? '—' : `${k.retention_90_pct}%`, L('الاستمرار 90 يوماً', '90-day retention'))}
      {Object.entries(k.fees).map(([c, v]) => <div key={c} className="rounded-2xl border border-line bg-surface p-4 text-[13px]"><div className="font-bold">{c}</div><div>{L('مستحق', 'Due')}: <b className="num">{v.due.toLocaleString('en')}</b></div><div>{L('مسدَّد', 'Paid')}: <b className="num">{v.paid.toLocaleString('en')}</b></div></div>)}
    </div>}
    {!!data?.accepted.length && <Panel title={L('تعارفات مقبولة لم يُسجَّل لها توظيف', 'Accepted introductions without a placement')} sub={L('توظيفات جهات UHR تُسجَّل تلقائياً عند قرار التعيين. سجّل هنا ما أبلغت عنه جهة خارج النظام.', 'Hires at UHR companies are recorded automatically at the appointment decision. Record here a hire reported outside the system.')}>
      <ul className="divide-y divide-line">{data.accepted.map(a => <li key={a.id} className="py-2 flex flex-wrap items-center gap-2 text-[13px]"><span className="ltr num">{a.ref}</span><b>{bi(a.company, lang)}</b><span className="text-ink-2">{a.job ? bi(a.job, lang) : ''}</span>
        <span className="text-ink-3">{L('قُبل', 'Accepted')} {fmtDate(a.responded_at ?? undefined, lang)}</span><Btn size="sm" className="ms-auto" icon={<Plus size={14} />} onClick={() => setManual(a)}>{L('تسجيل توظيف', 'Record placement')}</Btn></li>)}</ul></Panel>}
    <select className="field !w-auto" value={st} onChange={e => setSt(e.target.value)}>{[['open', L('مفتوحة (مستحقة أو بانتظار)', 'Open (due or pending)')], ['paid', L('مسدَّدة', 'Paid')], ['credited', L('ملغاة بالضمان', 'Credited')], ['waived', L('معفاة', 'Waived')], ['all', L('الكل', 'All')]].map(([v, t]) => <option key={v} value={v}>{t}</option>)}</select>
    {isLoading && <div className="h-32 rounded-2xl border border-line bg-surface animate-pulse" />}
    {data?.data.length === 0 && <Panel><Empty title={L('لا توظيفات هنا', 'No placements here')} /></Panel>}
    <div className="grid gap-3">{data?.data.map(p => <PlacementCard key={p.id} p={p} />)}</div>
    {manual && <ManualModal a={manual} onClose={() => setManual(null)} />}
  </div>
}

function PlacementCard({ p }: { p: Placement }) {
  const L = useL(); const lang = useLang()
  const [dlg, setDlg] = useState<null | 'invoice' | 'paid' | 'waive' | 'rate'>(null)
  const f = p.fee
  return <article className="rounded-2xl border border-line bg-surface p-4">
    <div className="flex flex-wrap items-start gap-3">
      <div className="flex-1 min-w-[240px] text-[13px] space-y-0.5">
        <div className="flex flex-wrap items-center gap-2"><b className="text-[15px]">{p.company ? (lang === 'en' ? p.company.en : p.company.ar) : ''}</b><span className="ltr num text-ink-3">{p.intro}</span><span className="ltr num text-ink-3">{p.alias}</span>
          <Badge tone={p.status === 'left_early' ? 'danger' : p.status === 'completed' ? 'brand' : 'info'}>{p.status === 'left_early' ? L('ترك مبكراً', 'Left early') : p.status === 'completed' ? L('اكتملت المتابعة', 'Follow-up complete') : L('على رأس العمل', 'Employed')}</Badge>
          {!p.protected && <Badge tone="neutral">{L('خارج فترة الحماية — بلا رسم', 'Outside protection — no fee')}</Badge>}</div>
        <div>{L('المباشرة', 'Start')} {fmtDate(p.start_date, lang)} · {p.source === 'hire' ? L('قرار تعيين في UHR', 'UHR appointment') : L('سجّلته المنصة', 'Recorded by the platform')} · {L('الراتب', 'Salary')} <span className="num ltr">{money(p.monthly_salary, p.salary_currency ?? '')}</span> {L('شهرياً', 'monthly')}</div>
        <div className="text-ink-3">{L('الاتفاقية:', 'Agreement:')} {p.agreement.fee_model === 'percent' ? L(`${p.agreement.fee_value}% من الراتب السنوي`, `${p.agreement.fee_value}% of annual salary`) : money(p.agreement.fee_value, p.agreement.currency)}{p.agreement.cap ? ` · ${L('سقف', 'cap')} ${money(p.agreement.cap, p.agreement.currency)}` : ''} · {L('ضمان', 'guarantee')} <span className="num">{p.agreement.guarantee_days}</span> {L('يوماً', 'days')}</div>
        <div className="flex flex-wrap gap-1.5 pt-1">{['30', '90', '180'].map(d => { const c = p.checkpoints[d]; return <span key={d} className={`h-6 px-2 rounded-full text-[11.5px] inline-flex items-center ${!c ? 'bg-sub text-ink-3' : c.active ? 'bg-brand-soft text-brand-2' : 'bg-danger-soft text-danger'}`}>{d} {L('يوماً', 'days')} {!c ? '·' : c.active ? '✓' : '✗'}</span> })}</div>
        {p.evidence && <div className="text-ink-3"><ShieldCheck size={12} className="inline" /> {[p.evidence.decision_no && `${L('قرار', 'Decision')} ${p.evidence.decision_no}`, p.evidence.employee_code, p.evidence.note].filter(Boolean).join(' · ')}</div>}
      </div>
      {f && <div className="min-w-[220px] text-[13px] rounded-xl border border-line p-3 space-y-1">
        <div className="flex items-center gap-2"><FileText size={14} className="text-ink-3" /><span className="ltr num">{f.ref}</span><Badge tone={FEE_STATUS[f.status][1]}>{bi(FEE_STATUS[f.status][0], lang)}</Badge></div>
        <div className="text-[18px] font-black num ltr text-start">{money(f.amount, f.currency)}</div>
        {p.basis !== undefined && p.basis !== null && <div className="text-ink-3">{L('أساس الاحتساب', 'Basis')} <span className="num ltr">{money(p.basis, f.currency)}</span>{p.fx && p.fx.from !== f.currency ? ` · ${p.fx.from}→${f.currency} ${p.fx.rate}` : ''}</div>}
        {f.due_on && <div className="text-ink-3">{L('الاستحقاق', 'Due')} {fmtDate(f.due_on, lang)}{f.invoice_no ? ` · ${L('فاتورة', 'Invoice')} ${f.invoice_no}` : ''}</div>}
        {f.status === 'paid' && <div className="text-brand">{L('سُدّد', 'Paid')} <span className="num ltr">{money(f.paid_amount, f.currency)}</span> · {fmtDate(f.paid_on ?? undefined, lang)}</div>}
        {f.note && <div className="text-ink-2">{f.note}</div>}
        <div className="flex flex-wrap gap-1.5 pt-1">
          {f.status === 'needs_rate' && <Btn size="sm" kind="primary" onClick={() => setDlg('rate')}>{L('إدخال سعر الصرف', 'Enter rate')}</Btn>}
          {f.status === 'due' && <Btn size="sm" onClick={() => setDlg('invoice')}>{L('إصدار فاتورة', 'Invoice')}</Btn>}
          {['due', 'invoiced'].includes(f.status) && <Btn size="sm" kind="primary" icon={<BadgeCheck size={14} />} onClick={() => setDlg('paid')}>{L('تثبيت السداد', 'Record payment')}</Btn>}
          {['needs_rate', 'due', 'invoiced'].includes(f.status) && <Btn size="sm" kind="ghost" onClick={() => setDlg('waive')}>{L('إعفاء', 'Waive')}</Btn>}
        </div>
      </div>}
    </div>
    {dlg && f && <FeeModal p={p} action={dlg} onClose={() => setDlg(null)} />}
  </article>
}

function FeeModal({ p, action, onClose }: { p: Placement; action: 'invoice' | 'paid' | 'waive' | 'rate'; onClose: () => void }) {
  const L = useL()
  const act = useFeeAction()
  const f = p.fee!
  const [v, setV] = useState({ invoice_no: '', paid_amount: String(f.amount ?? ''), paid_reference: '', paid_on: new Date().toISOString().slice(0, 10), note: '', rate: '' })
  const err = act.error instanceof ApiError ? act.error : null
  const t = { invoice: L('إصدار فاتورة', 'Issue invoice'), paid: L('تثبيت السداد', 'Record payment'), waive: L('إعفاء الجهة من الرسم', 'Waive the fee'), rate: L('سعر الصرف', 'Exchange rate') }[action]
  const ok = action === 'invoice' ? !!v.invoice_no.trim() : action === 'paid' ? Number(v.paid_amount) > 0 && !!v.paid_reference.trim() : action === 'waive' ? v.note.trim().length >= 10 : Number(v.rate) > 0
  return <Modal open onClose={onClose} width={460} title={<>{t} <span className="ltr num text-ink-3 text-[13px]">{f.ref}</span></>} footer={<><Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn>
    <Btn kind={action === 'waive' ? 'danger' : 'primary'} disabled={!ok || act.isPending} onClick={() => act.mutateAsync({ id: f.id, action, invoice_no: v.invoice_no.trim() || undefined, paid_amount: Number(v.paid_amount) || undefined, paid_reference: v.paid_reference.trim() || undefined, paid_on: v.paid_on || undefined, note: v.note.trim() || undefined, rate: Number(v.rate) || undefined })
      .then(() => { toast(L('حُفظ', 'Saved')); onClose() }).catch(() => null)}>{L('تأكيد', 'Confirm')}</Btn></>}>
    <div className="space-y-3">
      {action === 'invoice' && <Field req label={L('رقم الفاتورة', 'Invoice number')} error={err?.field('invoice_no')}><input className="field ltr text-start" maxLength={60} value={v.invoice_no} onChange={e => setV({ ...v, invoice_no: e.target.value })} autoFocus /></Field>}
      {action === 'paid' && <><Field req label={L(`المبلغ المستلم (${f.currency})`, `Amount received (${f.currency})`)} error={err?.field('paid_amount')}><input type="number" className="field num" value={v.paid_amount} onChange={e => setV({ ...v, paid_amount: e.target.value })} /></Field>
        <Field req label={L('مرجع الحوالة / الإيصال', 'Transfer / receipt reference')} error={err?.field('paid_reference')}><input className="field ltr text-start" maxLength={80} value={v.paid_reference} onChange={e => setV({ ...v, paid_reference: e.target.value })} /></Field>
        <Field req label={L('تاريخ الاستلام', 'Date received')}><input type="date" className="field" value={v.paid_on} onChange={e => setV({ ...v, paid_on: e.target.value })} /></Field></>}
      {action === 'waive' && <Field req label={L('السبب (10 أحرف على الأقل)', 'Reason (10+ characters)')} error={err?.field('note')}><textarea className="field" rows={3} maxLength={500} value={v.note} onChange={e => setV({ ...v, note: e.target.value })} /></Field>}
      {action === 'rate' && <Field req label={L(`1 ${p.salary_currency} = ? ${f.currency}`, `1 ${p.salary_currency} = ? ${f.currency}`)} hint={L('لا يوجد سعر صرف مسجّل لدى الجهة لتاريخ المباشرة.', 'The employer has no recorded rate for the start date.')} error={err?.field('rate')}><input type="number" step="any" min={0} className="field num" value={v.rate} onChange={e => setV({ ...v, rate: e.target.value })} /></Field>}
      {err && !Object.keys(err.errors).length && <div role="alert" className="text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.message}</div>}
    </div>
  </Modal>
}

function ManualModal({ a, onClose }: { a: AcceptedIntro; onClose: () => void }) {
  const L = useL(); const lang = useLang()
  const m = useManualPlacement()
  const [v, setV] = useState({ monthly_salary: String(a.salary_min), salary_currency: a.currency, start_date: new Date().toISOString().slice(0, 10), note: '' })
  const err = m.error instanceof ApiError ? m.error : null
  return <Modal open onClose={onClose} width={480} title={<>{L('تسجيل توظيف', 'Record a placement')} <span className="ltr num text-ink-3 text-[13px]">{a.ref}</span></>} footer={<><Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn>
    <Btn kind="primary" disabled={m.isPending || v.note.trim().length < 10 || !(Number(v.monthly_salary) > 0)} onClick={() => m.mutateAsync({ id: a.id, monthly_salary: Number(v.monthly_salary), salary_currency: v.salary_currency, start_date: v.start_date, note: v.note.trim() })
      .then(() => { toast(L('سُجّل التوظيف', 'Placement recorded')); onClose() }).catch(() => null)}>{L('تسجيل', 'Record')}</Btn></>}>
    <div className="space-y-3">
      <p className="text-[13px] text-ink-2">{bi(a.company, lang)} — {a.job ? bi(a.job, lang) : ''}</p>
      <div className="grid grid-cols-[1fr_90px] gap-2"><Field req label={L('الراتب الشهري المتفق عليه', 'Agreed monthly salary')} error={err?.field('monthly_salary')}><input type="number" className="field num" value={v.monthly_salary} onChange={e => setV({ ...v, monthly_salary: e.target.value })} /></Field>
        <Field req label={L('العملة', 'Currency')}><input className="field ltr text-start uppercase" maxLength={3} value={v.salary_currency} onChange={e => setV({ ...v, salary_currency: e.target.value.toUpperCase() })} /></Field></div>
      <Field req label={L('تاريخ المباشرة', 'Start date')} error={err?.field('start_date')}><input type="date" className="field" value={v.start_date} onChange={e => setV({ ...v, start_date: e.target.value })} /></Field>
      <Field req label={L('الدليل / الملاحظة', 'Evidence / note')} hint={L('مثال: أبلغت الجهة بالبريد، أو نسخة العقد.', 'e.g. reported by email, or a contract copy.')} error={err?.field('note')}><textarea className="field" rows={2} maxLength={500} value={v.note} onChange={e => setV({ ...v, note: e.target.value })} /></Field>
      {err && !Object.keys(err.errors).length && <div role="alert" className="text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.message}</div>}
    </div>
  </Modal>
}

/** اتفاقيات الجهات: الافتراضي من الإعدادات، والمخصّص لكل جهة (نسخة منها تُحفظ مع كل توظيف) */
export function Agreements() {
  const L = useL(); const lang = useLang()
  const { data } = useAgreements()
  const [edit, setEdit] = useState<{ id: number; name: string; a: Agreement } | null>(null)
  if (!data) return <div className="h-32 rounded-2xl border border-line bg-surface animate-pulse" />
  const txt = (a: Agreement) => `${a.fee_model === 'percent' ? L(`${a.fee_value}% من الراتب السنوي`, `${a.fee_value}% of annual salary`) : money(a.fee_value, a.currency)}${a.cap ? ` · ${L('سقف', 'cap')} ${money(a.cap, a.currency)}` : ''} · ${L('حماية', 'protection')} ${a.protection_days} · ${L('ضمان', 'guarantee')} ${a.guarantee_days}`
  return <div className="space-y-3">
    <p className="text-[13px] text-ink-2">{L('الافتراضي:', 'Default:')} {txt({ ...data.defaults, custom: false })} — {L('يُعدَّل من «الإعدادات».', 'edited under «Settings».')}</p>
    {data.data.length === 0 ? <Panel><Empty title={L('لا جهات بعد', 'No employers yet')} /></Panel> :
    <Panel pad={false}><ul className="divide-y divide-line">{data.data.map(c => <li key={c.id} className="px-4 py-3 flex flex-wrap items-center gap-2 text-[13px]">
      <b className="text-[14px]">{bi(c.name, lang)}</b>{c.plan === 'talent' && <Badge tone="info">{L('جهة توظيف', 'Employer plan')}</Badge>}<Badge tone={c.agreement.custom ? 'brand' : 'neutral'}>{c.agreement.custom ? L('مخصّصة', 'Custom') : L('افتراضية', 'Default')}</Badge>
      <span className="text-ink-2 flex-1 min-w-[200px]">{txt(c.agreement)}</span>
      <Btn size="sm" icon={<Pencil size={13} />} onClick={() => setEdit({ id: c.id, name: bi(c.name, lang), a: c.agreement })}>{L('تعديل', 'Edit')}</Btn></li>)}</ul></Panel>}
    {edit && <AgreementModal {...edit} onClose={() => setEdit(null)} />}
  </div>
}

function AgreementModal({ id, name, a, onClose }: { id: number; name: string; a: Agreement; onClose: () => void }) {
  const L = useL()
  const save = useSaveAgreement()
  const [v, setV] = useState({ fee_model: a.fee_model, fee_value: String(a.fee_value), cap: String(a.cap || ''), currency: a.currency, protection_days: String(a.protection_days), guarantee_days: String(a.guarantee_days), note: a.note ?? '' })
  const err = save.error instanceof ApiError ? save.error : null
  return <Modal open onClose={onClose} width={520} title={<>{L('اتفاقية', 'Agreement')} — {name}</>} footer={<><Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn>
    <Btn kind="primary" disabled={save.isPending} onClick={() => save.mutateAsync({ id, fee_model: v.fee_model, fee_value: Number(v.fee_value), cap: Number(v.cap) || 0, currency: v.currency, protection_days: Number(v.protection_days), guarantee_days: Number(v.guarantee_days), note: v.note.trim() || null })
      .then(() => { toast(L('حُفظت الاتفاقية — تُطبَّق على التوظيفات الجديدة', 'Saved — applies to new placements')); onClose() }).catch(() => null)}>{L('حفظ', 'Save')}</Btn></>}>
    <div className="grid sm:grid-cols-2 gap-3">
      <Field label={L('نموذج الرسم', 'Fee model')}><select className="field" value={v.fee_model} onChange={e => setV({ ...v, fee_model: e.target.value as 'percent' })}><option value="percent">{L('نسبة من الراتب السنوي', '% of annual salary')}</option><option value="fixed">{L('مبلغ ثابت', 'Fixed amount')}</option></select></Field>
      <Field req label={v.fee_model === 'percent' ? L('النسبة %', 'Percent %') : L('المبلغ', 'Amount')} error={err?.field('fee_value')}><input type="number" min={0} className="field num" value={v.fee_value} onChange={e => setV({ ...v, fee_value: e.target.value })} /></Field>
      <Field label={L('السقف (0 = بلا سقف)', 'Cap (0 = none)')}><input type="number" min={0} className="field num" value={v.cap} onChange={e => setV({ ...v, cap: e.target.value })} /></Field>
      <Field req label={L('العملة', 'Currency')}><input className="field ltr text-start uppercase" maxLength={3} value={v.currency} onChange={e => setV({ ...v, currency: e.target.value.toUpperCase() })} /></Field>
      <Field req label={L('فترة الحماية (يوماً من القبول)', 'Protection (days from acceptance)')}><input type="number" className="field num" value={v.protection_days} onChange={e => setV({ ...v, protection_days: e.target.value })} /></Field>
      <Field req label={L('فترة الضمان (يوماً من المباشرة)', 'Guarantee (days from start)')}><input type="number" className="field num" value={v.guarantee_days} onChange={e => setV({ ...v, guarantee_days: e.target.value })} /></Field>
      <Field label={L('ملاحظة', 'Note')} className="sm:col-span-2"><input className="field" maxLength={500} value={v.note} onChange={e => setV({ ...v, note: e.target.value })} /></Field>
      <p className="sm:col-span-2 text-[12px] text-ink-3">{L('لا رسوم على الباحث عن عمل أبداً. التوظيف خلال فترة الحماية لمرشح عُرّفت به الجهة يستحق الرسم، وترك العمل خلال الضمان يلغيه.', 'Job seekers are never charged. A hire within the protection period is chargeable; leaving within the guarantee cancels the fee.')}</p>
    </div>
  </Modal>
}
