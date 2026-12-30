import { useState } from 'react'
import { ArrowLeftRight, Check, Clock, FileText, X } from 'lucide-react'
import { useL, useLang, bi, fmtDate, money } from '../../lib/store'
import { fileUrl } from '../../lib/console'
import { minsLabel } from '../../lib/employees'
import { ApiError } from '../../lib/api'
import { useDecide, useTransferStep, useTransferTargets, type ReqRow, type Step } from '../../lib/requests'
import { Btn, Field, Modal, toast } from '../../ui/kit'
import { DecisionDialog } from '../../ui/decision'
export { LeaveStatus } from '../hr/employees/EmployeeFile'

/** مسار الاعتماد (chain في الديمو): كل مستوى بدوره ومن اعتمد، والنائب، والمتأخر */
export function StepsPath({ steps }: { steps: Step[] }) {
  const L = useL(); const lang = useLang()
  const [move, setMove] = useState<Step | null>(null)
  return <><ol className="text-[12px] space-y-0.5">{steps.filter(s => s.status !== 'skipped').map(s => {
    const cls = s.status === 'approved' ? 'text-brand' : s.status === 'rejected' ? 'text-danger' : s.status === 'pending' ? 'text-ink font-semibold' : 'text-ink-3'
    return <li key={s.id} className={`flex items-start gap-1 ${cls}`}>
      <span className="mt-0.5 shrink-0">{s.status === 'approved' ? <Check size={12} /> : s.status === 'rejected' ? <X size={12} /> : s.status === 'pending' ? <Clock size={12} /> : <span className="inline-block size-3" />}</span>
      <span>{bi(s.role, lang)}{s.by ? ` — ${bi(s.by, lang)}` : s.owner && s.status === 'pending' ? ` — ${bi(s.owner, lang)}` : ''}
        {s.delegate_for && <span className="text-ink-3"> ({L('نائباً عن', 'deputy for')} {bi(s.delegate_for, lang)})</span>}
        {s.moved_from && <span className="text-ink-3 font-normal"> ({L('محوّل من', 'moved from')} {bi(s.moved_from, lang)})</span>}
        {s.overdue && <span className="ms-1 text-danger">· {L('متأخر', 'overdue')}</span>}
        {s.note && <span className="block text-ink-3 font-normal">«{s.note}»</span>}
        {s.can_transfer && <button type="button" className="flex items-center gap-1 text-brand font-semibold mt-0.5" data-noprint onClick={() => setMove(s)}><ArrowLeftRight size={11} />{L('تحويل لمعتمِد آخر', 'Transfer to another approver')}</button>}</span></li>
  })}</ol>
    {move && <TransferModal s={move} onClose={() => setMove(null)} />}</>
}

/** تحويل خطوة عالقة: معتمِد آخر + سبب إلزامي، ويصل إشعار للاثنين */
function TransferModal({ s, onClose }: { s: Step; onClose: () => void }) {
  const L = useL(); const lang = useLang()
  const q = useTransferTargets(s.id); const move = useTransferStep()
  const [to, setTo] = useState(0); const [note, setNote] = useState('')
  const min = q.data?.reject_min ?? 10; const left = min - note.trim().length
  const err = move.error instanceof ApiError ? move.error : null
  return <Modal open onClose={onClose} width={480} title={L('تحويل الاعتماد', 'Transfer the approval')} footer={<><Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn>
    <Btn kind="primary" disabled={!to || left > 0 || move.isPending} onClick={() => move.mutate({ step: s.id, user_id: to, note }, { onSuccess: () => { toast(L('حُوّل الاعتماد', 'Approval transferred')); onClose() } })}>{L('تحويل', 'Transfer')}</Btn></>}>
    <div className="space-y-3">
      <p className="text-[13px] text-ink-2">{L('المستوى', 'Level')}: <b>{bi(s.role, lang)}</b>{s.owner ? <> — {L('عند', 'with')} <b>{bi(s.owner, lang)}</b></> : null}. {L('ينتقل القرار إلى من تختاره، ويبقى التحويل وسببه في السجل.', 'The decision moves to the person you choose; the transfer and its reason stay in the log.')}</p>
      <Field label={L('المعتمِد الجديد', 'New approver')} req error={err?.field('user_id')} hint={q.data && !q.data.data.length ? L('لا يوجد حساب آخر يحمل دور هذا المستوى — عيّنه من «المستخدمون والأدوار».', 'No other account holds this level’s role — assign it in “Users & roles”.') : undefined}>
        <select className="field" value={to || ''} onChange={e => setTo(Number(e.target.value))}><option value="">—</option>{q.data?.data.map(u => <option key={u.id} value={u.id}>{bi(u, lang)}{u.code ? ` — ${u.code}` : ''}</option>)}</select></Field>
      <Field label={L('سبب التحويل', 'Reason')} req error={err?.field('note')} hint={left > 0 ? L(`بقي ${left} أحرف على الأقل`, `${left} more characters needed`) : undefined}><textarea className="field" rows={2} maxLength={500} value={note} onChange={e => setNote(e.target.value)} /></Field>
      {err && !Object.keys(err.errors).length && <p role="alert" className="text-[13px] text-danger">{err.message}</p>}
    </div>
  </Modal>
}

/** الفترة/المدة كما في الديمو: ساعات، يوم التبرير ودقائقه، أو من — إلى */
export function Period({ r }: { r: ReqRow }) {
  const L = useL(); const lang = useLang()
  if (r.kind === 'service') return <span className="num">{fmtDate(r.created_at, lang)}{r.amount ? <> — {money(r.amount, r.currency ?? 'USD', lang)}</> : null}
    {r.addressee?.name && <span className="block text-[12px] text-ink-3">{L('إلى', 'To')}: {r.addressee.name}{r.addressee.cr_no ? ` · ${L('سجل', 'CR')} ${r.addressee.cr_no}` : ''}</span>}
    {r.data?.phone && <span className="block text-[12px] text-ink-3">{L('الجوال الجديد', 'New mobile')}: <span className="ltr inline-block">{r.data.phone}</span></span>}
    {r.ref_no && <span className="block text-[12px] text-brand ltr text-start">{r.ref_no}</span>}</span>
  if (r.kind === 'exit') return <span className="num">{L('آخر يوم', 'Last day')}: {fmtDate(r.last_day ?? r.to, lang)}{r.ref_no && <span className="block text-[12px] text-ink-3 ltr text-start">{r.ref_no}</span>}</span>
  if (r.kind === 'internal') return <span>{r.job ? <b>{bi(r.job.title, lang)}</b> : null} <span className="ltr inline-block num text-[12px] text-ink-3">{r.job?.code}</span><span className="block text-[12px] text-ink-3 num">{fmtDate(r.created_at, lang)}</span></span>
  if (r.kind === 'salary') return <span>{r.scope === 'all' ? L('رواتب كل الشركة', 'Whole company salaries') : <>{L('رواتب إدارة', 'Department salaries')}: <b>{r.department ? bi(r.department, lang) : ''}</b></>}
    <span className="block text-[12px] text-ink-3 num">{L(`الإذن صالح ${r.hours} ساعات بعد الموافقة`, `Access is valid for ${r.hours} hours after approval`)}</span>
    {!!r.idle && <span className="block text-[12px] text-ink-3 num">{L(`خلالها تُخفى المبالغ بعد ${r.idle} دقائق بلا استخدام، ويُعاد التحقق من الهوية لإظهارها`, `Within it, amounts hide after ${r.idle} idle minutes and identity is verified again to show them`)}</span>}</span>
  if (r.kind === 'bonus') return <span className="num">{fmtDate(r.created_at, lang)}</span>
  if (r.kind === 'contract_exception') return <span className="num">{L('الاستحقاق', 'Due')}: {fmtDate(r.from, lang)}</span>
  if (r.kind === 'penalty') return <span className="num">{L('تاريخ المخالفة', 'Violation date')}: {fmtDate(r.from, lang)}</span>
  if (r.kind === 'overtime') return <span className="num">{fmtDate(r.from, lang)} — {minsLabel(r.minutes ?? 0, lang)}</span>
  if (r.kind === 'justify') return <span className="num">{fmtDate(r.ref_date ?? r.from, lang)}{r.minutes ? <> — {minsLabel(r.minutes, lang)}</> : <> — {r.warnings.issue === 'incomplete' ? L('بلا خروج', 'no out') : L('غياب', 'absent')}</>}</span>
  if (r.hours) return <span className="num">{fmtDate(r.from, lang)} — {r.hours} {L('ساعة', 'h')}</span>
  return <span className="num">{fmtDate(r.from, lang)}{r.to !== r.from && <> — {fmtDate(r.to, lang)}</>}{r.days ? <span className="text-ink-3"> · {r.days} {L('يوم', 'd')}</span> : null}</span>
}

/** تحذيرات يراها المعتمِد: تجاوز الرصيد، تعارض في الإدارة، المستند */
export function Warnings({ r }: { r: Pick<ReqRow, 'warnings'> & Partial<Pick<ReqRow, 'doc_required' | 'doc' | 'status'>> }) {
  const L = useL(); const lang = useLang()
  const w = r.warnings
  const noDoc = r.doc_required && !r.doc && (!r.status || r.status.startsWith('pending'))
  if (!w.over_balance && !w.over_sick && !w.conflict?.length && !noDoc) return null
  return <div className="mt-1 space-y-0.5 text-[11.5px]">
    {w.over_balance && <div className="text-danger">{L(`يتجاوز الرصيد: ${w.over_balance.days} من ${w.over_balance.remaining} متبقٍ`, `Over balance: ${w.over_balance.days} of ${w.over_balance.remaining} left`)}</div>}
    {w.over_sick && <div className="text-danger">{L(`يتجاوز حد المرضية السنوي: ${w.over_sick.used} + ${w.over_sick.days} من ${w.over_sick.limit} يوماً`, `Over the yearly sick limit: ${w.over_sick.used} + ${w.over_sick.days} of ${w.over_sick.limit} days`)}</div>}
    {w.conflict?.length ? <div className="text-warn">{L('تعارض في الإدارة: ', 'Clash in department: ')}{w.conflict.map(c => bi(c, lang)).join('، ')}</div> : null}
    {noDoc && <div className="text-warn">{L('المستند المطلوب لم يُرفق بعد', 'Required document not attached yet')}</div>}
  </div>
}

export function DocLink({ r }: { r: ReqRow }) {
  return r.doc ? <a href={fileUrl(r.doc.id, true)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-brand text-[12px] mt-1"><FileText size={12} />{r.doc.name}</a> : null
}

/** اعتماد/رفض بنافذة القرار (تبرير + تأكيد ثانٍ): الرفض بسبب إلزامي، والاعتماد بملاحظة إلزامية عند تجاوز الرصيد أو التعارض */
export function DecideButtons({ r, rejectMin }: { r: ReqRow; rejectMin: number }) {
  const L = useL(); const lang = useLang()
  const decide = useDecide()
  const [d, setD] = useState<'approve' | 'reject' | null>(null)
  if (!r.can_act || !r.step_id) return null
  const pending = r.steps.find(s => s.status === 'pending')
  const last = r.steps.filter(s => s.status === 'waiting').length === 0
  const needsNote = !!r.warnings.over_balance || !!r.warnings.over_sick || !!r.warnings.conflict?.length
  return <>
    <div className="flex gap-1.5 justify-end flex-wrap max-sm:flex-col max-sm:items-stretch">
      <Btn size="sm" kind="primary" onClick={() => setD('approve')}>{last ? L('اعتماد نهائي', 'Final approve') : pending ? L(`اعتماد ${pending.role.ar}`, `Approve as ${pending.role.en}`) : L('اعتماد', 'Approve')}</Btn>
      <Btn size="sm" kind="danger" onClick={() => setD('reject')}>{L('رفض', 'Reject')}</Btn>
    </div>
    <DecisionDialog open={!!d} onClose={() => setD(null)} tone={d === 'reject' ? 'danger' : 'primary'}
      title={d === 'reject' ? L('رفض الطلب', 'Reject the request') : L('اعتماد الطلب', 'Approve the request')}
      subject={<>{r.employee ? bi(r.employee.name, lang) : ''} — {bi(r.type_name, lang)} · <Period r={r} /><Warnings r={r} /></>}
      confirmLabel={d === 'reject' ? L('تأكيد الرفض', 'Confirm rejection') : L('تأكيد الاعتماد', 'Confirm approval')}
      reasonRequired={d === 'reject' || needsNote} minLength={d === 'reject' ? rejectMin : 3}
      reasonLabel={d === 'approve' && needsNote ? L('ملاحظة إلزامية — تتحمل بها مسؤولية تجاوز الرصيد أو التعارض', 'Required note — you take responsibility for the balance or the clash') : undefined}
      presets={d === 'reject' ? [L('ضغط عمل في هذه الفترة', 'Workload in this period'), L('لا يوجد بديل مناسب', 'No suitable substitute'), L('المستندات غير كافية', 'Documents are not sufficient')] : undefined}
      onConfirm={note => decide.mutateAsync({ step: r.step_id!, decision: d!, note }).then(() => toast(d === 'reject' ? L('رُفض الطلب', 'Request rejected') : L('اعتُمد الطلب', 'Request approved')))} />
  </>
}
