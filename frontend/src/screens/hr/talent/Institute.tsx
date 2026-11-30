import { useState } from 'react'
import { Award, BadgeCheck, Check, Copy, Download, FileUp, Link2, Plus, RefreshCcw, Users, XCircle } from 'lucide-react'
import { useL, useLang, bi, fmtDate } from '../../../lib/store'
import { setQuery, useRoute } from '../../../lib/router'
import { ApiError } from '../../../lib/api'
import { download } from '../../../lib/admin'
import {
  DEGREES, VSTATUS, useCohort, useDecideVerification, useImportCohort, useInstitute, useRotateInvite, useSaveCohort, useSignHonors, useVRequests, useVerifyMatched,
  type Cohort, type ImportResult, type VRequest,
} from '../../../lib/talent'
import { Badge, Btn, Empty, Field, Modal, PageHead, Panel, Tabs, toast } from '../../../ui/kit'
import { DecisionDialog } from '../../../ui/decision'
import { QR } from '../../../ui/vault'
import { AssessmentsTab, OutcomesTab, WindowsTab } from './InstituteMore'

/** المؤسسة التعليمية على UHR TALENT (29c): الدفعات وقوائم الخريجين ورابط الدعوة، طلبات توثيق المؤهل، وترشيح الأوائل */
export function Institute() {
  const L = useL()
  const route = useRoute()
  const tab = (['requests', 'windows', 'outcomes', 'assessments'] as const).find(t => t === route.query.tab) ?? 'cohorts'
  const cohortId = route.query.cohort ? Number(route.query.cohort) : null
  const { data } = useInstitute()
  const [form, setForm] = useState(false)
  const s = data?.stats
  const kpi = (n: number | undefined, t: string) => <div className="bg-surface border border-line rounded-2xl p-4"><div className="text-[22px] font-black num">{n ?? '—'}</div><div className="text-[12px] text-ink-3 mt-1">{t}</div></div>
  return <div className="max-w-[1200px] mx-auto space-y-4">
    <PageHead title={L('الدفعات وتوثيق الخريجين', 'Cohorts & graduate verification')} sub={L('ارفع قوائم دفعاتك، وشارك رابط الدعوة مع الخريجين، ووثّق مؤهلاتهم فتظهر لجهات التوظيف بشارة «موثّق من المعهد».', 'Upload cohort lists, share the invitation link with graduates, and verify their qualifications so employers see a «Verified by the institute» badge.')}
      actions={data?.can.create && <Btn kind="primary" icon={<Plus size={15} />} onClick={() => setForm(true)}>{L('دفعة جديدة', 'New cohort')}</Btn>} />
    <div className="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(150px,1fr))]">
      {kpi(s?.members, L('خريجون في القوائم', 'Graduates listed'))}{kpi(s?.claimed, L('أنشؤوا ملفاتهم', 'Created profiles'))}{kpi(s?.verified, L('مؤهلات موثّقة', 'Verified'))}
      {kpi(s?.published, L('منشورة للجهات', 'Published'))}{kpi(s?.intros, L('طلبات تعارف وصلتهم', 'Introductions received'))}{kpi(s?.accepted, L('تعارفات مقبولة', 'Accepted'))}
    </div>
    <Tabs value={tab} onChange={v => setQuery({ tab: v === 'cohorts' ? undefined : v, cohort: undefined })} tabs={[{ v: 'cohorts', label: L('الدفعات', 'Cohorts') }, { v: 'requests', label: L('طلبات التوثيق', 'Verification requests'), count: s?.pending }, { v: 'windows', label: L('نوافذ التوظيف', 'Hiring windows') }, { v: 'assessments', label: L('تقييمات الكفاءة', 'Assessments') }, { v: 'outcomes', label: L('النتائج', 'Outcomes') }]} />
    {tab === 'windows' ? <WindowsTab canEdit={!!data?.can.edit} canDecide={!!data?.can.decide} /> : tab === 'outcomes' ? <OutcomesTab /> : tab === 'assessments' ? <AssessmentsTab canDecide={!!data?.can.decide} /> : tab === 'requests' ? <Requests canDecide={!!data?.can.decide} /> : cohortId ? <CohortView id={cohortId} canEdit={!!data?.can.edit} canDecide={!!data?.can.decide} /> :
      !data ? <div className="h-32 rounded-2xl border border-line bg-surface animate-pulse" /> : data.cohorts.length === 0 ? <Panel><Empty title={L('لا دفعات بعد', 'No cohorts yet')}>{L('أنشئ دفعة ثم ارفع قائمة خريجيها.', 'Create a cohort, then upload its graduate list.')}</Empty></Panel> :
      <div className="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(280px,1fr))]">{data.cohorts.map(c => <button key={c.id} onClick={() => setQuery({ cohort: String(c.id) })} className="hoverlift text-start rounded-2xl border border-line bg-surface p-4">
        <div className="flex items-center gap-2"><b className="flex-1 truncate">{c.name}</b><Badge tone={c.status === 'open' ? 'brand' : 'neutral'}>{c.status === 'open' ? L('مفتوحة', 'Open') : L('مغلقة', 'Closed')}</Badge></div>
        <div className="text-[13px] text-ink-2">{c.program} · <span className="num">{c.year}</span></div>
        <div className="text-[12px] text-ink-3 mt-1"><Users size={12} className="inline" /> <span className="num">{c.members_count ?? 0}</span> {L('خريجاً', 'graduates')} · <span className="num">{c.claimed_count ?? 0}</span> {L('أنشؤوا ملفاتهم', 'with profiles')}{c.honors_signed_at && <> · <Award size={12} className="inline text-brass" /> {L('الأوائل موقّعون', 'Honors signed')}</>}</div>
      </button>)}</div>}
    {form && <CohortForm onClose={() => setForm(false)} />}
  </div>
}

function CohortForm({ c, onClose }: { c?: Cohort; onClose: () => void }) {
  const L = useL()
  const save = useSaveCohort()
  const [v, setV] = useState({ name: c?.name ?? '', program: c?.program ?? '', year: String(c?.year ?? new Date().getFullYear()), status: c?.status ?? 'open' })
  const err = save.error instanceof ApiError ? save.error : null
  return <Modal open onClose={onClose} width={480} title={c ? L('تعديل الدفعة', 'Edit cohort') : L('دفعة جديدة', 'New cohort')} footer={<><Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn>
    <Btn kind="primary" disabled={save.isPending || !v.name.trim() || !v.program.trim()} onClick={() => save.mutateAsync({ id: c?.id, name: v.name.trim(), program: v.program.trim(), year: Number(v.year), status: v.status }).then(() => { toast(L('حُفظت الدفعة', 'Cohort saved')); onClose() }).catch(() => null)}>{L('حفظ', 'Save')}</Btn></>}>
    <div className="space-y-3">
      <Field req label={L('اسم الدفعة', 'Cohort name')} error={err?.field('name')}><input className="field" maxLength={160} value={v.name} placeholder={L('مثال: دفعة 2026 — فندقة', 'e.g. Class of 2026 — Hospitality')} onChange={e => setV({ ...v, name: e.target.value })} /></Field>
      <Field req label={L('البرنامج / الاختصاص', 'Programme')} error={err?.field('program')}><input className="field" maxLength={160} value={v.program} onChange={e => setV({ ...v, program: e.target.value })} /></Field>
      <div className="grid grid-cols-2 gap-3"><Field req label={L('سنة التخرج', 'Graduation year')} error={err?.field('year')}><input type="number" className="field num" value={v.year} onChange={e => setV({ ...v, year: e.target.value })} /></Field>
        {c && <Field label={L('الحالة', 'Status')}><select className="field" value={v.status} onChange={e => setV({ ...v, status: e.target.value as 'open' })}><option value="open">{L('مفتوحة', 'Open')}</option><option value="closed">{L('مغلقة (يتوقف رابط الدعوة)', 'Closed (invite link stops)')}</option></select></Field>}</div>
    </div>
  </Modal>
}

function CohortView({ id, canEdit, canDecide }: { id: number; canEdit: boolean; canDecide: boolean }) {
  const L = useL(); const lang = useLang()
  const { data: c } = useCohort(id)
  const rotate = useRotateInvite()
  const [edit, setEdit] = useState(false); const [imp, setImp] = useState(false); const [hon, setHon] = useState(false)
  if (!c) return <div className="h-40 rounded-2xl border border-line bg-surface animate-pulse" />
  return <div className="space-y-4">
    <button className="text-[13px] text-brand" onClick={() => setQuery({ cohort: undefined })}>{L('← كل الدفعات', '← All cohorts')}</button>
    <Panel title={<span>{c.name} <span className="text-ink-3 text-[13px] font-normal">· {c.program} · <span className="num">{c.year}</span></span></span>}
      action={canEdit && <Btn size="sm" onClick={() => setEdit(true)}>{L('تعديل', 'Edit')}</Btn>}>
      <div className="grid md:grid-cols-[1fr_auto] gap-4 items-start">
        <div className="space-y-2 text-[14px] min-w-0">
          <div className="font-semibold flex items-center gap-1.5"><Link2 size={15} className="text-brand" />{L('رابط دعوة الخريجين', 'Graduate invitation link')}</div>
          <p className="text-[13px] text-ink-2">{L('شاركه مع خريجي الدفعة (أو اطبع الرمز): ينشئ الخريج ملفه المهني ويطلب توثيق مؤهله برقمه الجامعي، فيظهر الطلب لديكم مطابقاً للقائمة.', 'Share it with the cohort (or print the code): graduates create their profile and request verification with their student number, and the request appears matched to your list.')}</p>
          <div className="flex gap-2"><input readOnly className="field ltr text-start text-[12px]" value={c.status === 'open' ? c.invite_url : L('الدفعة مغلقة — الرابط متوقف', 'Cohort closed — link inactive')} />
            <Btn icon={<Copy size={14} />} disabled={c.status !== 'open'} onClick={() => { void navigator.clipboard.writeText(c.invite_url); toast(L('نُسخ الرابط', 'Link copied')) }}>{L('نسخ', 'Copy')}</Btn></div>
          {canEdit && <Btn size="sm" kind="ghost" icon={<RefreshCcw size={14} />} disabled={rotate.isPending} onClick={() => rotate.mutateAsync(c.id).then(() => toast(L('أُنشئ رابط جديد وتوقف السابق', 'New link created; the old one stopped')))}>{L('رابط جديد', 'New link')}</Btn>}
        </div>
        {c.status === 'open' && <QR text={c.invite_url} size={150} />}
      </div>
    </Panel>
    <Panel title={<span>{L('قائمة الخريجين', 'Graduate list')} <span className="num text-ink-3 font-normal">({c.members?.length ?? 0})</span></span>}
      action={<div className="flex flex-wrap gap-2">{canEdit && <Btn size="sm" icon={<FileUp size={14} />} onClick={() => setImp(true)}>{L('استيراد من Excel', 'Import from Excel')}</Btn>}
        {canDecide && !!c.members?.length && <Btn size="sm" icon={<Award size={14} />} onClick={() => setHon(true)}>{L('ترشيح الأوائل', 'Nominate honors')}</Btn>}</div>} pad={false}>
      {c.honors_signed_at && <div className="px-5 py-2 text-[12px] text-ink-2 border-b border-line"><Award size={13} className="inline text-brass" /> {L('معيار الأوائل:', 'Honors rule:')} {c.honors_rule} — {L('وقّعه', 'signed by')} {c.honors_signed_name} {fmtDate(c.honors_signed_at, lang)}</div>}
      {!c.members?.length ? <div className="p-5"><Empty title={L('القائمة فارغة', 'The list is empty')}>{L('نزّل القالب واملأه ثم استورده.', 'Download the template, fill it, then import it.')}</Empty></div> :
      <table className="tbl w-full"><thead><tr><th>{L('الرقم', 'No.')}</th><th>{L('الاسم', 'Name')}</th><th className="hidden md:table-cell">{L('المؤهل والتخصص', 'Degree & major')}</th><th className="hidden sm:table-cell">{L('التقدير', 'Grade')}</th><th>{L('الحالة', 'Status')}</th></tr></thead>
        <tbody>{c.members.map(m => <tr key={m.id}><td className="ltr num text-[12px]">{m.student_no}</td><td>{m.name}{m.honors && <Award size={13} className="inline ms-1 text-brass" />}</td>
          <td className="hidden md:table-cell text-[13px]">{bi(DEGREES[m.degree], lang)} — {m.major}</td><td className="hidden sm:table-cell text-[13px]">{m.grade ?? '—'}</td>
          <td>{m.verification ? <Badge tone={VSTATUS[m.verification]?.[1] ?? 'neutral'}>{bi(VSTATUS[m.verification]?.[0], lang)}</Badge> : m.claimed ? <Badge tone="info">{L('أنشأ ملفه', 'Has a profile')}</Badge> : <span className="text-[12px] text-ink-3">{L('لم يسجّل بعد', 'Not signed up')}</span>}</td></tr>)}</tbody></table>}
    </Panel>
    {edit && <CohortForm c={c} onClose={() => setEdit(false)} />}
    {imp && <ImportModal c={c} onClose={() => setImp(false)} />}
    {hon && <HonorsModal c={c} onClose={() => setHon(false)} />}
  </div>
}

function ImportModal({ c, onClose }: { c: Cohort; onClose: () => void }) {
  const L = useL()
  const imp = useImportCohort()
  const [file, setFile] = useState<File | null>(null); const [res, setRes] = useState<ImportResult | null>(null)
  const err = imp.error instanceof ApiError ? imp.error : null
  return <Modal open onClose={onClose} width={620} title={L('استيراد قائمة الخريجين', 'Import the graduate list')} footer={<><Btn onClick={onClose}>{res?.imported ? L('إغلاق', 'Close') : L('إلغاء', 'Cancel')}</Btn>
    {!res?.imported && <Btn disabled={!file || imp.isPending} onClick={() => file && imp.mutateAsync({ id: c.id, file, commit: false }).then(setRes).catch(() => null)}>{L('معاينة', 'Preview')}</Btn>}
    {res && !res.imported && !res.errors.length && res.valid > 0 && <Btn kind="primary" disabled={imp.isPending} onClick={() => file && imp.mutateAsync({ id: c.id, file, commit: true }).then(r => { setRes(r); toast(L('استُوردت القائمة', 'List imported')) }).catch(() => null)}>{L(`استيراد ${res.valid} سطراً`, `Import ${res.valid} rows`)}</Btn>}</>}>
    <div className="space-y-3 text-[14px]">
      <p className="text-ink-2">{L('الأعمدة: الرقم الجامعي، الاسم الكامل، التخصص، المؤهل، سنة التخرج، التقدير، من الأوائل (1/0). الرقم الجامعي الموجود يُحدَّث. الاستيراد كله أو لا شيء: صحّح الأخطاء ثم أعد الرفع.', 'Columns: student number, full name, major, degree, graduation year, grade, honors (1/0). Existing numbers are updated. All or nothing: fix errors and re-upload.')}</p>
      <Btn size="sm" icon={<Download size={14} />} onClick={() => void download('/hr/institute/cohorts/template', 'uhr-cohort-template.xlsx')}>{L('تنزيل القالب', 'Download template')}</Btn>
      <Field label={L('الملف (xlsx أو csv)', 'File (xlsx or csv)')} error={err?.field('file')}><input type="file" accept=".xlsx,.csv" className="field !h-auto py-1.5" onChange={e => { setFile(e.target.files?.[0] ?? null); setRes(null) }} /></Field>
      {res && <div className={`rounded-xl border px-3 py-2 ${res.errors.length ? 'border-danger/40 bg-danger-soft' : 'border-brand/40 bg-brand-soft/40'}`}>
        {res.imported ? L(`استُورد ${res.valid} سطراً (${res.new} جديد).`, `Imported ${res.valid} rows (${res.new} new).`) : L(`${res.rows} سطراً · ${res.valid} سليم · ${res.new} جديد · ${res.errors.length} بأخطاء`, `${res.rows} rows · ${res.valid} valid · ${res.new} new · ${res.errors.length} with errors`)}
        {res.errors.length > 0 && <ul className="mt-2 text-[13px] space-y-0.5 max-h-48 overflow-y-auto">{res.errors.map(e => <li key={e.row}>{L('السطر', 'Row')} <span className="num">{e.row}</span>{e.student_no && <span className="ltr"> ({e.student_no})</span>}: {e.errors.join('، ')}</li>)}</ul>}</div>}
    </div>
  </Modal>
}

function HonorsModal({ c, onClose }: { c: Cohort; onClose: () => void }) {
  const L = useL(); const lang = useLang()
  const sign = useSignHonors()
  const [ids, setIds] = useState<number[]>(c.members?.filter(m => m.honors).map(m => m.id) ?? [])
  const [rule, setRule] = useState(c.honors_rule ?? ''); const [name, setName] = useState(c.honors_signed_name ?? '')
  const err = sign.error instanceof ApiError ? sign.error : null
  return <Modal open onClose={onClose} width={620} title={L('ترشيح الأوائل', 'Nominate honors')} footer={<><Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn>
    <Btn kind="primary" icon={<Award size={15} />} disabled={sign.isPending || rule.trim().length < 10 || name.trim().length < 3} onClick={() => sign.mutateAsync({ id: c.id, member_ids: ids, rule: rule.trim(), signed_name: name.trim() }).then(() => { toast(L('وُقّع ترشيح الأوائل', 'Honors nomination signed')); onClose() }).catch(() => null)}>{L('توقيع الترشيح', 'Sign the nomination')}</Btn></>}>
    <div className="space-y-3 text-[14px]">
      <p className="text-ink-2">{L('يظهر للخريجين الموثّقين المختارين شارة «من الأوائل» لجهات التوظيف. المعيار يُعلن مع الشارة.', 'Selected verified graduates get an «Honors» badge for employers. The criterion is published with it.')}</p>
      <Field req label={L('المعيار المعلن', 'Published criterion')} error={err?.field('rule')}><input className="field" maxLength={300} value={rule} placeholder={L('مثال: أعلى 10% بالمعدل التراكمي', 'e.g. top 10% by GPA')} onChange={e => setRule(e.target.value)} /></Field>
      <div className="max-h-64 overflow-y-auto rounded-xl border border-line divide-y divide-line">{c.members?.map(m => <label key={m.id} className="flex items-center gap-2 px-3 py-1.5 text-[13px]">
        <input type="checkbox" checked={ids.includes(m.id)} onChange={e => setIds(e.target.checked ? [...ids, m.id] : ids.filter(x => x !== m.id))} />
        <span className="flex-1">{m.name}</span><span className="text-ink-3">{bi(DEGREES[m.degree], lang)} · {m.grade ?? '—'}</span></label>)}</div>
      <Field req label={L('توقيع: اسم المسؤول الكامل', 'Signature: officer full name')} error={err?.field('signed_name')}><input className="field" maxLength={120} value={name} onChange={e => setName(e.target.value)} /></Field>
    </div>
  </Modal>
}

function Requests({ canDecide }: { canDecide: boolean }) {
  const L = useL(); const lang = useLang()
  const [st, setSt] = useState('pending')
  const { data } = useVRequests(st)
  const bulk = useVerifyMatched(); const decide = useDecideVerification()
  const [dlg, setDlg] = useState<{ v: VRequest; d: 'rejected' | 'revoked' } | null>(null)
  const matched = data?.data.filter(v => v.status === 'pending' && v.member?.name_match).length ?? 0
  return <div className="space-y-3">
    <div className="flex flex-wrap gap-2 items-center">
      <select className="field !w-auto" value={st} onChange={e => setSt(e.target.value)}>{(['pending', 'verified', 'rejected', 'revoked', 'all'] as const).map(k => <option key={k} value={k}>{k === 'all' ? L('الكل', 'All') : bi(VSTATUS[k][0], lang)}</option>)}</select>
      {canDecide && st === 'pending' && matched > 0 && <Btn kind="primary" icon={<BadgeCheck size={15} />} disabled={bulk.isPending} onClick={() => bulk.mutateAsync().then(r => toast(L(`وُثّق ${r.verified} طلباً`, `${r.verified} verified`)))}>{L(`توثيق المطابقين للقائمة (${matched})`, `Verify list matches (${matched})`)}</Btn>}
    </div>
    {data?.data.length === 0 && <Panel><Empty title={L('لا طلبات هنا', 'No requests here')} /></Panel>}
    <div className="grid gap-2">{data?.data.map(v => <article key={v.id} className="rounded-xl border border-line bg-surface p-3 flex flex-wrap items-start gap-3">
      <div className="flex-1 min-w-[240px] text-[13px] space-y-0.5">
        <div className="flex flex-wrap items-center gap-2"><b className="text-[14px]">{v.name}</b><Badge tone={VSTATUS[v.status]?.[1] ?? 'neutral'} dot>{bi(VSTATUS[v.status]?.[0], lang)}</Badge>{v.honors && <Badge tone="brass"><Award size={11} className="inline" /> {L('من الأوائل', 'Honors')}</Badge>}</div>
        <div>{L('يطلب توثيق:', 'Requests:')} {bi(DEGREES[v.entry.degree], lang)} — <b>{v.entry.major}</b>، {v.entry.institution}{v.entry.year ? ` · ${v.entry.year}` : ''} · {L('الرقم', 'No.')} <span className="ltr num">{v.student_no}</span></div>
        {v.member ? <div className={v.member.name_match ? 'text-brand' : 'text-brass'}>{v.member.name_match ? <Check size={13} className="inline" /> : null} {L('في القائمة:', 'In the list:')} {v.member.name} · {bi(DEGREES[v.member.degree], lang)} — {v.member.major}{v.member.grade ? ` · ${v.member.grade}` : ''}{v.member.cohort ? ` · ${v.member.cohort}` : ''}{!v.member.name_match && L(' — الاسم لا يطابق، راجع يدوياً', ' — name differs, review manually')}</div>
          : <div className="text-ink-3">{L('الرقم غير موجود في قوائمكم — راجع يدوياً.', 'Number not in your lists — review manually.')}</div>}
        {v.note && <div className="text-danger">{v.note}</div>}
        <div className="text-ink-3">{fmtDate(v.created_at, lang)}</div>
      </div>
      {canDecide && v.status === 'pending' && <div className="flex gap-2"><Btn size="sm" kind="primary" icon={<BadgeCheck size={14} />} disabled={decide.isPending} onClick={() => decide.mutateAsync({ id: v.id, decision: 'verified' }).then(() => toast(L('وُثّق المؤهل', 'Verified')))}>{L('توثيق', 'Verify')}</Btn>
        <Btn size="sm" kind="danger" icon={<XCircle size={14} />} onClick={() => setDlg({ v, d: 'rejected' })}>{L('رفض', 'Reject')}</Btn></div>}
      {canDecide && v.status === 'verified' && <Btn size="sm" kind="ghost" onClick={() => setDlg({ v, d: 'revoked' })}>{L('سحب التوثيق', 'Withdraw')}</Btn>}
    </article>)}</div>
    <DecisionDialog open={!!dlg} onClose={() => setDlg(null)} tone="danger" reasonRequired title={dlg?.d === 'revoked' ? L('سحب التوثيق', 'Withdraw verification') : L('رفض طلب التوثيق', 'Reject the request')} subject={dlg?.v.name}
      reasonLabel={L('السبب (يصل لصاحب الملف)', 'Reason (sent to the person)')} confirmLabel={L('تأكيد', 'Confirm')}
      presets={dlg?.d === 'revoked' ? [L('ثبت أن بيانات المؤهل غير صحيحة.', 'The qualification data proved incorrect.')] : [L('لا يوجد طالب بهذا الرقم في سجلاتنا.', 'No student with this number in our records.'), L('بيانات المؤهل لا تطابق سجلاتنا.', 'The qualification does not match our records.')]}
      onConfirm={note => decide.mutateAsync({ id: dlg!.v.id, decision: dlg!.d, note }).then(() => toast(L('سُجّل القرار وأُبلغ صاحب الملف', 'Recorded — the person was notified')))} />
  </div>
}
