import { useState } from 'react'
import { Check, Copy, Eye, MessageSquareMore, Search, ShieldAlert, ShieldCheck, XCircle } from 'lucide-react'
import { useL, useLang, bi, fmtDate, fmtDateTime } from '../../lib/store'
import { fileUrl } from '../../lib/console'
import { ApiError } from '../../lib/api'
import { INST_KINDS, REQ_STATUS, SECTORS, useApproveEmployer, useEmployerRequests, useInfoEmployer, useRejectEmployer, useReviewEmployer, useTalentLedger, type EmployerReq } from '../../lib/talent'
import { Badge, Btn, Empty, Field, Modal, Panel, toast } from '../../ui/kit'
import { DecisionDialog } from '../../ui/decision'

/** طلبات تسجيل جهات التوظيف (29b): مراجعة البيانات والسجل التجاري، الاعتماد بإنشاء الجهة (خطة talent) أو الرفض بسبب */
export function EmployerReqs() {
  const L = useL()
  const [st, setSt] = useState('open'); const [q, setQ] = useState('')
  const { data, isLoading } = useEmployerRequests(st, q.trim())
  return <div className="space-y-3">
    <div className="flex flex-wrap gap-2">
      <select className="field !w-auto" value={st} onChange={e => setSt(e.target.value)}>{[['open', L('المفتوحة', 'Open')], ['pending', L('استُلمت', 'Received')], ['reviewing', L('قيد المراجعة', 'Under review')], ['info', L('بانتظار معلومات', 'Awaiting information')], ['approved', L('معتمدة', 'Approved')], ['rejected', L('مرفوضة', 'Rejected')], ['all', L('الكل', 'All')]].map(([k, t]) => <option key={k} value={k}>{t}</option>)}</select>
      <div className="relative flex-1 min-w-[200px]"><Search size={15} className="absolute top-1/2 -translate-y-1/2 start-3 text-ink-3" /><input className="field !ps-9" placeholder={L('الرقم المرجعي أو الاسم أو البريد', 'Reference, name or email')} value={q} onChange={e => setQ(e.target.value)} /></div>
    </div>
    {isLoading && <div className="h-32 rounded-2xl border border-line bg-surface animate-pulse" />}
    {data?.data.length === 0 && <Panel><Empty title={L('لا طلبات هنا', 'No requests here')} /></Panel>}
    <div className="grid gap-3">{data?.data.map(r => <EmployerCard key={r.id} r={r} />)}</div>
  </div>
}

function EmployerCard({ r }: { r: EmployerReq }) {
  const L = useL(); const lang = useLang()
  const [approve, setApprove] = useState(false); const [reject, setReject] = useState(false); const [ask, setAsk] = useState(false)
  const rej = useRejectEmployer(); const rev = useReviewEmployer(); const info = useInfoEmployer()
  const open = r.status === 'pending' || r.status === 'reviewing' || r.status === 'info'
  return <article className="rounded-2xl border border-line bg-surface p-4">
    <div className="flex flex-wrap items-start gap-3">
      <div className="flex-1 min-w-[240px] space-y-0.5 text-[13px]">
        <div className="flex flex-wrap items-center gap-2"><Badge tone={r.type === 'institution' ? 'info' : 'neutral'}>{r.type === 'institution' ? L('مؤسسة تعليمية', 'Institution') : L('جهة توظيف', 'Employer')}</Badge><b className="text-[15px]">{r.name_ar}</b>{r.name_en && <span className="ltr text-ink-3">{r.name_en}</span>}
          <Badge tone={REQ_STATUS[r.status][1]} dot>{bi(REQ_STATUS[r.status][0], lang)}</Badge>{r.ref && <span className="ltr num text-[12px] text-ink-3">{r.ref}</span>}</div>
        <div className="text-ink-2">{r.type === 'institution' ? bi(INST_KINDS[r.inst_kind ?? ''], lang) : bi(SECTORS[r.sector], lang)} · {r.governorate ? bi(r.governorate, lang) : ''} · {L('السجل', 'Register')} <span className="ltr">{r.cr_no}</span>{r.website && <> · <a className="text-brand underline ltr" href={r.website} target="_blank" rel="noreferrer">{r.website}</a></>}</div>
        <div>{r.contact_name}{r.contact_title ? ` — ${r.contact_title}` : ''} · <span className="ltr">{r.email}</span> · <span className="ltr">{r.phone}</span></div>
        {r.note && <div className="text-ink-2">«{r.note}»</div>}
        <div className="text-ink-3">{fmtDate(r.created_at, lang)}{r.company && <> · <a className="text-brand underline" href={`/platform/companies/${r.company.id}`}>/{r.company.slug}</a></>}</div>
        {r.info_note && <div className="mt-1 rounded-lg bg-info-soft px-2 py-1"><b>{L('طُلب: ', 'Asked: ')}</b>{r.info_note}{r.info_requested_at && <span className="text-ink-3"> · {fmtDateTime(r.info_requested_at, lang)}</span>}</div>}
        {r.info_reply && <div className="rounded-lg bg-sub px-2 py-1"><b>{L('ردّ الجهة: ', 'Reply: ')}</b><span className="whitespace-pre-line">{r.info_reply}</span>{r.info_replied_at && <span className="text-ink-3"> · {fmtDateTime(r.info_replied_at, lang)}</span>}
          {r.info_file_id && <> · <a href={fileUrl(r.info_file_id, true)} target="_blank" rel="noreferrer" className="text-brand underline">{L('المرفق', 'Attachment')}</a></>}</div>}
        {r.decision_note && <div className="text-danger">{r.decision_note}</div>}
      </div>
      <div className="flex flex-wrap gap-2 items-center">
        {r.doc_file_id ? <a href={fileUrl(r.doc_file_id, true)} target="_blank" rel="noreferrer" className="text-[13px] text-brand underline">{L('عرض السجل التجاري', 'View register')}</a> : <span className="text-[12px] text-ink-3">{L('بلا مستند', 'No document')}</span>}
        {(r.status === 'pending' || r.status === 'info') && <Btn icon={<Eye size={15} />} disabled={rev.isPending} onClick={() => rev.mutateAsync(r.id).then(() => toast(L('بدأت المراجعة — تظهر للجهة في صفحة المتابعة', 'Review started — shown on the tracking page'))).catch(e => toast(e instanceof ApiError ? e.message : String(e)))}>{L('بدء المراجعة', 'Start review')}</Btn>}
        {(r.status === 'pending' || r.status === 'reviewing') && <><Btn icon={<MessageSquareMore size={15} />} onClick={() => setAsk(true)}>{L('طلب معلومات', 'Ask for information')}</Btn>
          <Btn kind="primary" icon={<Check size={15} />} onClick={() => setApprove(true)}>{L('اعتماد', 'Approve')}</Btn></>}
        {open && <Btn kind="danger" icon={<XCircle size={15} />} onClick={() => setReject(true)}>{L('رفض', 'Reject')}</Btn>}
      </div>
    </div>
    {approve && <ApproveModal r={r} onClose={() => setApprove(false)} />}
    <DecisionDialog open={ask} onClose={() => setAsk(false)} reasonRequired title={L('طلب معلومات إضافية', 'Ask for more information')} subject={r.name_ar}
      reasonLabel={L('المطلوب من الجهة (يصل إلى بريدها وصفحة المتابعة)', 'What the organisation must provide (emailed and shown on the tracking page)')} confirmLabel={L('إرسال الطلب', 'Send')}
      presets={[L('يرجى إرفاق صورة واضحة وسارية للسجل التجاري.', 'Please attach a clear, valid copy of the commercial register.'), L('يرجى تأكيد صفة مقدّم الطلب لدى الجهة (كتاب تفويض).', 'Please confirm the applicant’s role at the organisation (authorisation letter).')]}
      onConfirm={note => info.mutateAsync({ id: r.id, note }).then(() => toast(L('أُرسل طلب المعلومات إلى الجهة', 'Information request sent')))} />
    <DecisionDialog open={reject} onClose={() => setReject(false)} tone="danger" reasonRequired title={L('رفض طلب التسجيل', 'Reject the sign-up')} subject={r.name_ar}
      reasonLabel={L('السبب (يصل إلى بريد الجهة)', 'Reason (emailed to the organisation)')} confirmLabel={L('تأكيد الرفض', 'Confirm rejection')}
      presets={[L('تعذّر التحقق من السجل التجاري المرفق.', 'The attached commercial register could not be verified.'), L('البيانات المدخلة غير مكتملة أو غير واضحة.', 'The details are incomplete or unclear.')]}
      onConfirm={note => rej.mutateAsync({ id: r.id, note }).then(() => toast(L('رُفض الطلب وأُبلغت الجهة', 'Rejected — the organisation was emailed')))} />
  </article>
}

function ApproveModal({ r, onClose }: { r: EmployerReq; onClose: () => void }) {
  const L = useL()
  const ap = useApproveEmployer()
  const [v, setV] = useState({ slug: r.suggest_slug ?? '', name_en: r.name_en ?? '' })
  const [link, setLink] = useState<string | null>(null)
  const err = ap.error instanceof ApiError ? ap.error : null
  return <Modal open onClose={onClose} width={520} title={L('اعتماد جهة التوظيف', 'Approve the employer')} footer={link ? <Btn kind="primary" onClick={onClose}>{L('تم', 'Done')}</Btn> : <>
    <Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn>
    <Btn kind="primary" disabled={!v.slug || !v.name_en || ap.isPending} onClick={() => ap.mutateAsync({ id: r.id, ...v }).then(x => { setLink(x.data.link); toast(L('اعتُمدت الجهة وأُنشئ حسابها', 'Approved — the organisation account was created')) }).catch(() => null)}>{L('اعتماد وإنشاء الجهة', 'Approve and create')}</Btn></>}>
    {link ? <div className="space-y-2 text-[14px]"><p>{L('أُرسل رابط التفعيل إلى بريد مسؤول التوظيف. يمكنك أيضاً نسخه:', 'The activation link was emailed to the recruiter. You can also copy it:')}</p>
      <div className="flex gap-2"><input readOnly className="field ltr text-start text-[12px]" value={link} /><Btn icon={<Copy size={14} />} onClick={() => { void navigator.clipboard.writeText(link); toast(L('نُسخ', 'Copied')) }}>{L('نسخ', 'Copy')}</Btn></div></div>
    : <div className="space-y-3">
      <p className="text-[13px] text-ink-2">{L('تُنشأ الجهة بخطة «جهة توظيف»: الوظائف، المتقدمون، اكتشاف المواهب، المستخدمون والإعدادات فقط، وتُراجع وظائفها المنشورة قبل ظهورها في البوابة.', 'The organisation is created on the «employer» plan: positions, applicants, talent discovery, users and settings only; its public positions are reviewed before they appear.')}</p>
      <Field req label={L('الاسم المختصر في الرابط', 'Short name in the URL')} hint={<span className="ltr">/c/{v.slug || '…'}</span>} error={err?.field('slug')}><input className="field ltr text-start" value={v.slug} maxLength={40} onChange={e => setV({ ...v, slug: e.target.value.toLowerCase() })} /></Field>
      <Field req label={L('الاسم بالإنكليزية', 'Name in English')} error={err?.field('name_en')}><input className="field ltr text-start" value={v.name_en} maxLength={150} onChange={e => setV({ ...v, name_en: e.target.value })} /></Field>
      {err && !err.field('slug') && !err.field('name_en') && <div role="alert" className="text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.message}</div>}
    </div>}
  </Modal>
}

const EV: Record<string, [string, string]> = { sent: ['أُرسل', 'Sent'], viewed: ['شوهد', 'Viewed'], accepted: ['قُبل', 'Accepted'], declined: ['اعتذار', 'Declined'], expired: ['انتهى', 'Expired'], withdrawn: ['سُحب', 'Withdrawn'] }

/** سجل التعارف: آخر القيود وفحص سلامة السلسلة (أي تعديل على قيد سابق يكسرها) */
export function LedgerView() {
  const L = useL(); const lang = useLang()
  const { data, isLoading } = useTalentLedger()
  if (isLoading || !data) return <div className="h-32 rounded-2xl border border-line bg-surface animate-pulse" />
  return <div className="space-y-3">
    <div className={`rounded-xl border px-4 py-3 text-[14px] flex items-center gap-2 ${data.verify.ok ? 'border-brand/40 bg-brand-soft/40' : 'border-danger/50 bg-danger-soft'}`}>
      {data.verify.ok ? <ShieldCheck size={18} className="text-brand" /> : <ShieldAlert size={18} className="text-danger" />}
      {data.verify.ok ? L(`السلسلة سليمة — ${data.verify.count} قيداً`, `Chain intact — ${data.verify.count} entries`) : L(`انكسرت السلسلة عند القيد ${data.verify.broken_at}`, `Chain broken at entry ${data.verify.broken_at}`)}
      <span className="ms-auto text-[12px] text-ink-3">{L('أُرسل', 'Sent')} <b className="num">{data.stats.sent}</b> · {L('مقبول', 'Accepted')} <b className="num">{data.stats.accepted}</b> · {L('اعتذار', 'Declined')} <b className="num">{data.stats.declined}</b> · {L('مفتوح', 'Open')} <b className="num">{data.stats.open}</b></span></div>
    {data.data.length === 0 ? <Panel><Empty title={L('لا قيود بعد', 'No entries yet')} /></Panel> :
    <Panel pad={false}><table className="tbl w-full"><thead><tr><th>{L('الوقت', 'Time')}</th><th>{L('الحدث', 'Event')}</th><th>{L('الطلب', 'Request')}</th><th className="hidden md:table-cell">{L('الجهة', 'Employer')}</th><th className="hidden sm:table-cell">{L('الملف', 'Profile')}</th><th className="hidden lg:table-cell">Hash</th></tr></thead>
      <tbody>{data.data.map(r => <tr key={r.id}><td className="num text-[12px]">{fmtDateTime(r.at, lang)}</td><td>{lang === 'en' ? EV[r.event]?.[1] ?? r.event : EV[r.event]?.[0] ?? r.event}</td>
        <td className="ltr num text-[12px]">{r.intro}</td><td className="hidden md:table-cell">{r.company ? bi(r.company, lang) : '—'}</td><td className="hidden sm:table-cell ltr num text-[12px]">{r.profile}</td><td className="hidden lg:table-cell ltr text-[11px] text-ink-3">{r.hash}…</td></tr>)}</tbody></table></Panel>}
  </div>
}
