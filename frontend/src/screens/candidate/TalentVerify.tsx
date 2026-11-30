import { useEffect, useState } from 'react'
import { Award, BadgeCheck, GraduationCap, ShieldCheck } from 'lucide-react'
import { useL, useLang, bi } from '../../lib/store'
import { navigate, setQuery, useRoute } from '../../lib/router'
import { ApiError } from '../../lib/api'
import { DEGREES, VSTATUS, useCancelVerification, useCohortInfo, useInstitutions, useRequestVerification, type TalentProfile } from '../../lib/talent'
import { Badge, Btn, Field, Modal, Panel, toast } from '../../ui/kit'

/** «توثيق مؤهلاتي» (29c): طلب التوثيق من المؤسسة التعليمية برقمك الجامعي — تظهر لجهات التوظيف شارة «موثّق من المعهد» */
export function TalentVerify({ p }: { p: TalentProfile }) {
  const L = useL(); const lang = useLang()
  const route = useRoute()
  const cohort = route.query.cohort
  const info = useCohortInfo(cohort).data
  const [open, setOpen] = useState<number | null>(null)
  const cancel = useCancelVerification()
  useEffect(() => { if (cohort && info && p.education.length) setOpen(0) }, [cohort, info, p.education.length])
  const badgeFor = (i: number) => p.verified.find(b => b.index === i)
  const pending = p.verifications.filter(v => v.status === 'pending')
  return <Panel title={<span className="inline-flex items-center gap-2"><ShieldCheck size={17} className="text-brand" />{L('توثيق مؤهلاتي', 'Verify my qualifications')}</span>}
    sub={L('اطلب من جامعتك أو معهدك تأكيد مؤهلك برقمك الجامعي، فيظهر لجهات التوظيف بشارة «موثّق من المعهد». تُشارك مع المؤسسة بيانات المؤهل واسمك ورقمك الجامعي فقط.', 'Ask your university or institute to confirm your qualification with your student number; employers then see a «Verified by the institute» badge. Only the qualification, your name and student number are shared.')}>
    {cohort && info && <div className="mb-3 rounded-xl border border-brand/40 bg-brand-soft/40 px-3 py-2 text-[13px]">{L('دعوة من', 'Invitation from')} <b>{bi(info.institution, lang)}</b> — {info.cohort}. {p.education.length ? L('اختر مؤهلك واكتب رقمك الجامعي.', 'Choose your qualification and enter your student number.') : L('أضف مؤهلك في خطوة «التعليم» أولاً.', 'Add your qualification in the «Education» step first.')}
      {!p.education.length && <> <button className="underline text-brand" onClick={() => navigate(`/my/passport?step=2&cohort=${cohort}`)}>{L('إضافة المؤهل', 'Add it')}</button></>}</div>}
    {p.education.length === 0 ? <p className="text-[14px] text-ink-3">{L('لا مؤهلات في ملفك بعد.', 'No qualifications in your profile yet.')}</p> :
    <ul className="space-y-2">{p.education.map((e, i) => { const b = badgeFor(i); const pend = pending.find(v => v.entry.major === e.major && v.entry.institution === e.institution)
      return <li key={i} className="flex flex-wrap items-center gap-2 rounded-xl border border-line px-3 py-2">
        <GraduationCap size={16} className="text-ink-3" /><span className="flex-1 min-w-[180px] text-[14px]">{bi(DEGREES[e.degree], lang)} — <b>{e.major}</b>، {e.institution}{e.year ? ` · ${e.year}` : ''}</span>
        {b ? <><Badge tone="brand"><BadgeCheck size={12} className="inline -mt-0.5" /> {L('موثّق من', 'Verified by')} {bi(b.institution, lang)}</Badge>{b.honors && <Badge tone="brass"><Award size={12} className="inline -mt-0.5" /> {L('من الأوائل', 'Honors')}</Badge>}</>
          : pend ? <><Badge tone="brass">{L('قيد المراجعة لدى', 'Under review at')} {bi(pend.institution, lang)}</Badge><button className="text-[12px] text-ink-3 underline" disabled={cancel.isPending} onClick={() => cancel.mutate(pend.id)}>{L('إلغاء', 'Cancel')}</button></>
          : <Btn size="sm" onClick={() => setOpen(i)}>{L('اطلب التوثيق', 'Request verification')}</Btn>}
      </li> })}</ul>}
    {p.verifications.some(v => ['rejected', 'revoked'].includes(v.status)) && <ul className="mt-3 text-[12px] space-y-1">{p.verifications.filter(v => ['rejected', 'revoked'].includes(v.status)).slice(0, 5).map(v =>
      <li key={v.id} className="text-ink-2"><Badge tone={VSTATUS[v.status][1]}>{bi(VSTATUS[v.status][0], lang)}</Badge> {v.entry.major} — {bi(v.institution, lang)}{v.note ? `: ${v.note}` : ''}</li>)}</ul>}
    {p.assessments.length > 0 && <div className="mt-3"><div className="text-[13px] font-semibold mb-1">{L('تقييمات الكفاءة', 'Competency assessments')}</div>
      <ul className="flex flex-wrap gap-1.5">{p.assessments.map((a, i) => <li key={i}><Badge tone="info">{a.skill} · <span className="num">{a.score}/100</span> · {bi(a.by, lang)}</Badge></li>)}</ul></div>}
    {open !== null && <VerifyModal p={p} index={open} cohort={cohort} preset={info?.institution_id} onClose={() => { setOpen(null); if (cohort) setQuery({ cohort: undefined }) }} />}
  </Panel>
}

function VerifyModal({ p, index, cohort, preset, onClose }: { p: TalentProfile; index: number; cohort?: string; preset?: number; onClose: () => void }) {
  const L = useL(); const lang = useLang()
  const list = useInstitutions(true).data
  const req = useRequestVerification()
  const [v, setV] = useState({ institution_id: preset ? String(preset) : '', index: String(index), student_no: '' })
  useEffect(() => { if (preset) setV(x => ({ ...x, institution_id: String(preset) })) }, [preset])
  const err = req.error instanceof ApiError ? req.error : null
  return <Modal open onClose={onClose} width={520} title={L('طلب توثيق مؤهل', 'Request qualification verification')} footer={<><Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn>
    <Btn kind="primary" disabled={!v.institution_id || !v.student_no.trim() || req.isPending} onClick={() => req.mutateAsync({ institution_id: Number(v.institution_id), index: Number(v.index), student_no: v.student_no.trim(), cohort })
      .then(() => { toast(L('أُرسل طلب التوثيق للمؤسسة', 'Verification request sent')); onClose() }).catch(() => null)}>{L('إرسال الطلب', 'Send request')}</Btn></>}>
    <div className="space-y-3 text-[14px]">
      <Field req label={L('المؤهل', 'Qualification')} error={err?.field('index')}><select className="field" value={v.index} onChange={e => setV({ ...v, index: e.target.value })}>{p.education.map((e, i) => <option key={i} value={i}>{bi(DEGREES[e.degree], lang)} — {e.major} ({e.institution})</option>)}</select></Field>
      <Field req label={L('المؤسسة التعليمية على UHR TALENT', 'Institution on UHR TALENT')} hint={!list?.length ? L('لا مؤسسات مسجّلة بعد — اطلب من معهدك التسجيل من صفحة المواهب.', 'No institutions yet — ask your institute to register from the Talent page.') : undefined} error={err?.field('institution_id')}>
        <select className="field" value={v.institution_id} onChange={e => setV({ ...v, institution_id: e.target.value })}><option value="">—</option>{list?.map(i => <option key={i.id} value={i.id}>{bi(i.name, lang)}</option>)}</select></Field>
      <Field req label={L('رقمك الجامعي / رقم الطالب', 'Your student number')} error={err?.field('student_no')}><input className="field ltr text-start" maxLength={40} value={v.student_no} onChange={e => setV({ ...v, student_no: e.target.value })} /></Field>
      <p className="text-[12px] text-ink-3">{L('بالإرسال توافق على مشاركة هذا المؤهل واسمك ورقمك الجامعي مع المؤسسة لغرض التوثيق فقط. تعديل المؤهل لاحقاً يُسقط الشارة حتى يُوثَّق من جديد.', 'By sending you agree to share this qualification, your name and student number with the institution for verification only. Editing the qualification later removes the badge until it is verified again.')}</p>
      {err && !err.field('index') && !err.field('institution_id') && !err.field('student_no') && <div role="alert" className="text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.message}</div>}
    </div>
  </Modal>
}
