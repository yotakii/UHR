import { useEffect, useState } from 'react'
import { Building2, Check, CheckCircle2, Copy, Loader2, Search, Send, X, AlertCircle, Clock } from 'lucide-react'
import { useL, useLang, bi } from '../../lib/store'
import { setMeta } from '../../lib/seo'
import { ApiError } from '../../lib/api'
import { INST_KINDS, REQ_STATUS, SECTORS, useEmployerReply, useEmployerSignup, useEmployerTrack, useTalentLanding, type TrackedReq } from '../../lib/talent'
import { useRoute } from '../../lib/router'
import { Badge } from '../../ui/kit'
import { Btn, Field, Panel } from '../../ui/kit'

/** تسجيل جهة توظيف في UHR TALENT (29b): طلب بمستند السجل التجاري، تراجعه المنصة ثم يصل رابط تفعيل لحساب مسؤول التوظيف */
export function TalentEmployers({ institution = false }: { institution?: boolean }) {
  const L = useL(); const lang = useLang()
  const land = useTalentLanding().data
  const sign = useEmployerSignup()
  const [v, setV] = useState({ type: institution ? 'institution' : 'employer', inst_kind: '', name_ar: '', name_en: '', sector: '', governorate: '', cr_no: '', website: '', contact_name: '', contact_title: '', email: '', phone: '', note: '', agree: false })
  const [doc, setDoc] = useState<File | null>(null)
  useEffect(() => setMeta({ title: L('سجّل جهتك في UHR TALENT', 'Register your organisation on UHR TALENT'), description: L('ابحث في ملفات الخريجين والباحثين عن عمل وأرسل طلبات تعارف بنطاق راتب معلن.', 'Search graduate and job-seeker profiles and send introductions with a stated salary range.') }), [L])
  const err = sign.error instanceof ApiError ? sign.error : null
  const set = (k: keyof typeof v, x: string | boolean) => setV({ ...v, [k]: x })
  const ok = v.name_ar.trim().length >= 3 && (institution ? v.inst_kind : v.sector) && v.governorate && v.cr_no.trim() && v.contact_name.trim().length >= 3 && /.+@.+\..+/.test(v.email) && v.phone.trim().length >= 7 && !!doc && v.agree
  if (sign.isSuccess) return <div className="max-w-xl mx-auto px-5 py-10"><Panel><div className="text-center space-y-3 py-4">
    <CheckCircle2 size={40} className="mx-auto text-brand" /><h1 className="text-[20px] font-bold">{institution ? L('استلمنا طلب تسجيل مؤسستكم', 'We received your sign-up request') : L('استلمنا طلب تسجيل جهتكم', 'We received your sign-up request')}</h1>
    <div className="inline-flex items-center gap-2 rounded-xl border border-line bg-sub px-4 py-2"><span className="text-ink-3 text-[13px]">{L('الرقم المرجعي', 'Reference number')}</span><b className="ltr text-[18px] tracking-wide">{sign.data.ref}</b><CopyBtn text={sign.data.ref} /></div>
    <p className="text-ink-2">{L('احتفظوا بهذا الرقم — أرسلناه أيضاً إلى بريد المسؤول. يراجع فريق المنصة البيانات والمستند، وقد يطلب معلومات إضافية، ثم يصل إلى بريد المسؤول رابط لتفعيل الحساب عند الاعتماد.', 'Keep this number — we also emailed it to the contact. The platform team reviews your details and document, may ask for more information, and on approval the contact receives an account activation link.')}</p>
    <a href={`/talent/track?ref=${encodeURIComponent(sign.data.ref)}`} className="inline-flex items-center gap-1.5 text-brand underline text-[14px]"><Search size={14} />{L('متابعة حالة الطلب', 'Track the request')}</a></div></Panel></div>
  if (land && !land.employers) return <div className="max-w-xl mx-auto px-5 py-10"><Panel><p className="text-ink-2">{L('تسجيل جهات التوظيف متوقف حالياً.', 'Employer sign-up is currently closed.')}</p></Panel></div>
  return <div className="max-w-3xl mx-auto px-5 py-8">
    <Panel title={<span className="inline-flex items-center gap-2"><Building2 size={18} className="text-brand" />{institution ? L('سجّل معهدك أو جامعتك في UHR TALENT', 'Register your institute or university') : L('سجّل جهتك في UHR TALENT', 'Register your organisation')}</span>}
      sub={institution ? L('بعد اعتماد المنصة ترفعون قوائم الدفعات، وتدعون الخريجين برابط، وتوثّقون مؤهلاتهم فتظهر لجهات التوظيف بشارة «موثّق من المعهد».', 'Once approved you upload cohort lists, invite graduates by link and verify their qualifications, shown to employers with a «Verified by the institute» badge.')
        : L('بعد اعتماد المنصة تستطيع نشر وظائفكم، والبحث في ملفات الباحثين عن عمل دون هوياتهم، وإرسال طلبات تعارف بنطاق راتب معلن.', 'Once approved you can publish positions, search job-seeker profiles anonymously and send introductions with a stated salary range.')}>
      <form className="grid sm:grid-cols-2 gap-3" onSubmit={e => {
        e.preventDefault(); if (!ok) return
        const b = new FormData(); Object.entries(v).forEach(([k, x]) => b.append(k, typeof x === 'boolean' ? (x ? '1' : '0') : x.trim())); if (doc) b.append('doc', doc)
        sign.mutate(b)
      }}>
        <Field req label={L('اسم الجهة', 'Organisation name')} error={err?.field('name_ar')}><input className="field" value={v.name_ar} maxLength={160} onChange={e => set('name_ar', e.target.value)} /></Field>
        <Field label={L('الاسم بالإنكليزية', 'Name in English')}><input className="field ltr text-start" value={v.name_en} maxLength={160} onChange={e => set('name_en', e.target.value)} /></Field>
        {institution ? <Field req label={L('نوع المؤسسة', 'Institution type')} error={err?.field('inst_kind')}><select className="field" value={v.inst_kind} onChange={e => set('inst_kind', e.target.value)}><option value="">—</option>{Object.keys(INST_KINDS).map(k => <option key={k} value={k}>{bi(INST_KINDS[k], lang)}</option>)}</select></Field>
          : <Field req label={L('القطاع', 'Sector')} error={err?.field('sector')}><select className="field" value={v.sector} onChange={e => set('sector', e.target.value)}><option value="">—</option>{(land?.sectors ?? Object.keys(SECTORS)).map(s => <option key={s} value={s}>{bi(SECTORS[s], lang)}</option>)}</select></Field>}
        <Field req label={L('المحافظة', 'Governorate')} error={err?.field('governorate')}><select className="field" value={v.governorate} onChange={e => set('governorate', e.target.value)}><option value="">—</option>{land?.governorates.map(g => <option key={g.code} value={g.code}>{bi(g, lang)}</option>)}</select></Field>
        <Field req label={institution ? L('رقم الترخيص أو قرار الإحداث', 'Licence or founding decision no.') : L('رقم السجل التجاري / الترخيص', 'Commercial register / licence no.')} error={err?.field('cr_no')}><input className="field ltr text-start" value={v.cr_no} maxLength={60} onChange={e => set('cr_no', e.target.value)} /></Field>
        <Field label={L('الموقع الإلكتروني', 'Website')} error={err?.field('website')}><input className="field ltr text-start" placeholder="https://" value={v.website} onChange={e => set('website', e.target.value)} /></Field>
        <Field req label={institution ? L('صورة الترخيص (PDF أو صورة، حتى 5 MB)', 'Licence copy (PDF or image, up to 5 MB)') : L('صورة السجل التجاري (PDF أو صورة، حتى 5 MB)', 'Commercial register copy (PDF or image, up to 5 MB)')} className="sm:col-span-2" error={err?.field('doc')}><input type="file" accept=".pdf,image/jpeg,image/png" className="field !h-auto py-1.5" onChange={e => setDoc(e.target.files?.[0] ?? null)} /></Field>
        <Field req label={institution ? L('اسم المسؤول (شؤون الطلاب أو مكتب التوظيف)', 'Officer name (student affairs or careers office)') : L('اسم مسؤول التوظيف', 'Recruiter name')} error={err?.field('contact_name')}><input className="field" value={v.contact_name} maxLength={120} onChange={e => set('contact_name', e.target.value)} /></Field>
        <Field label={L('المسمى الوظيفي', 'Job title')}><input className="field" value={v.contact_title} maxLength={120} onChange={e => set('contact_title', e.target.value)} /></Field>
        <Field req label={L('بريد العمل', 'Work email')} hint={L('يصل إليه رابط تفعيل الحساب بعد الاعتماد.', 'The activation link is sent here after approval.')} error={err?.field('email')}><input type="email" className="field ltr text-start" value={v.email} onChange={e => set('email', e.target.value)} /></Field>
        <Field req label={L('الهاتف', 'Phone')} error={err?.field('phone')}><input className="field ltr text-start" value={v.phone} maxLength={30} onChange={e => set('phone', e.target.value)} /></Field>
        <Field label={L('ملاحظات (اختياري)', 'Notes (optional)')} className="sm:col-span-2"><textarea className="field" rows={2} maxLength={1000} value={v.note} onChange={e => set('note', e.target.value)} /></Field>
        <label className="sm:col-span-2 flex gap-2 text-[13px]"><input type="checkbox" className="mt-1" checked={v.agree} onChange={e => set('agree', e.target.checked)} />
          <span>{institution ? L('نلتزم بأن تكون البيانات التي نوثّقها مطابقة لسجلاتنا الرسمية، وألا نستخدم بيانات الخريجين إلا للتوثيق ومتابعة التوظيف، وألا نعدّل ملف أي خريج إلا بموافقته.', 'We confirm only data matching our official records, use graduate data for verification and outcome follow-up only, and never edit a graduate profile without consent.') : L('نلتزم باستخدام ملفات الباحثين عن عمل لغرض التوظيف فقط، وعدم طلب أي رسوم منهم، وعدم مشاركة بياناتهم، وبأن أي توظيف لمرشح عُرّفنا به عبر المنصة يُسجَّل عليها.', 'We will use job-seeker profiles for hiring only, never charge candidates, never share their data, and record on the platform any hire of a candidate introduced through it.')}</span></label>
        {err && !Object.keys(err.errors).length && <div role="alert" className="sm:col-span-2 text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.message}
          {typeof err.data.ref === 'string' && <a className="block mt-1 underline font-semibold" href={`/talent/track?ref=${encodeURIComponent(err.data.ref)}`}>{L('متابعة الطلب السابق', 'Track the earlier request')}</a>}</div>}
        <div className="sm:col-span-2 space-y-2"><Btn kind="primary" type="submit" className="w-full" disabled={!ok || sign.isPending} icon={sign.isPending ? <Loader2 size={15} className="animate-spin" /> : <Building2 size={15} />}>{L('إرسال طلب التسجيل', 'Send the sign-up request')}</Btn>
          <p className="text-center text-[13px] text-ink-3">{L('سجّلتم سابقاً؟', 'Already registered?')} <a href="/talent/track" className="text-brand underline">{L('تابعوا طلبكم بالرقم المرجعي', 'Track your request by its reference number')}</a></p></div>
      </form>
    </Panel>
  </div>
}

function CopyBtn({ text }: { text: string }) {
  const L = useL(); const [done, setDone] = useState(false)
  return <button type="button" className="text-ink-3 hover:text-ink" aria-label={L('نسخ', 'Copy')} onClick={() => { void navigator.clipboard?.writeText(text); setDone(true); setTimeout(() => setDone(false), 1500) }}>{done ? <Check size={15} className="text-brand" /> : <Copy size={15} />}</button>
}

const STEP_ICON = { done: <Check size={14} />, current: <Clock size={14} />, next: <span className="w-1.5 h-1.5 rounded-full bg-current" />, action: <AlertCircle size={14} />, failed: <X size={14} /> }
const STEP_TONE = { done: 'bg-brand text-white', current: 'bg-brass-soft text-brass', next: 'bg-sub text-ink-3', action: 'bg-info-soft text-info', failed: 'bg-danger-soft text-danger' }

/** متابعة طلب تسجيل جهة أو معهد بالرقم المرجعي + بريد المسؤول: المراحل، وطلب المعلومات والرد عليه */
export function TalentTrack() {
  const L = useL(); const lang = useLang()
  const q = useRoute().query
  const track = useEmployerTrack()
  const reply = useEmployerReply()
  const [v, setV] = useState({ ref: q.ref ?? '', email: '' })
  const [text, setText] = useState(''); const [doc, setDoc] = useState<File | null>(null)
  const [r, setR] = useState<TrackedReq | null>(null)
  useEffect(() => setMeta({ title: L('متابعة طلب التسجيل', 'Track a sign-up request'), description: L('تابعوا حالة طلب تسجيل جهتكم أو معهدكم في UHR TALENT.', 'Follow your organisation sign-up request on UHR TALENT.') }), [L])
  const err = track.error instanceof ApiError ? track.error : null
  const rerr = reply.error instanceof ApiError ? reply.error : null
  const fmt = (d: string | null) => d ? new Date(d).toLocaleString(lang === 'ar' ? 'ar-SY-u-nu-latn' : 'en-GB', { dateStyle: 'medium', timeStyle: 'short' }) : ''
  return <div className="max-w-2xl mx-auto px-5 py-8 space-y-4">
    <Panel title={L('متابعة طلب التسجيل', 'Track a sign-up request')} sub={L('أدخلوا الرقم المرجعي الوارد في رسالة الاستلام وبريد المسؤول نفسه.', 'Enter the reference number from the confirmation email and the same contact email.')}>
      <form className="grid sm:grid-cols-[1fr_1fr_auto] gap-3 items-end" onSubmit={e => { e.preventDefault(); if (v.ref.trim() && v.email.trim()) track.mutate({ ref: v.ref.trim(), email: v.email.trim() }, { onSuccess: d => setR(d.data) }) }}>
        <Field req label={L('الرقم المرجعي', 'Reference number')}><input className="field ltr text-start" placeholder="REG-2026-00001" value={v.ref} onChange={e => setV({ ...v, ref: e.target.value.toUpperCase() })} /></Field>
        <Field req label={L('بريد المسؤول', 'Contact email')}><input type="email" className="field ltr text-start" value={v.email} onChange={e => setV({ ...v, email: e.target.value })} /></Field>
        <Btn kind="primary" type="submit" disabled={!v.ref.trim() || !v.email.trim() || track.isPending} icon={track.isPending ? <Loader2 size={15} className="animate-spin" /> : <Search size={15} />}>{L('عرض الحالة', 'Show status')}</Btn>
      </form>
      {err && <div role="alert" className="mt-3 text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.field('email') ?? err.field('ref') ?? err.message}</div>}
    </Panel>
    {r && <Panel title={<span className="flex flex-wrap items-center gap-2">{bi(r.name, lang)} <Badge tone={REQ_STATUS[r.status][1]}>{bi(REQ_STATUS[r.status][0], lang)}</Badge></span>}
      sub={<span className="ltr inline-block">{r.ref}</span>}>
      <ol className="space-y-3">
        {r.steps.map(s => <li key={s.key} className="flex items-start gap-3">
          <span className={`shrink-0 w-7 h-7 rounded-full grid place-items-center ${STEP_TONE[s.state]}`}>{STEP_ICON[s.state]}</span>
          <div className="min-w-0"><div className={`font-semibold text-[14px] ${s.state === 'next' ? 'text-ink-3' : ''}`}>{lang === 'ar' ? s.ar : s.en}</div>
            {s.at && <div className="text-[12px] text-ink-3">{fmt(s.at)}</div>}
            {s.state === 'action' && <div className="text-[12px] text-info">{L('بانتظار ردّكم', 'Awaiting your reply')}</div>}</div>
        </li>)}
      </ol>
      {r.status === 'approved' && <p className="mt-4 text-[13px] text-ink-2 bg-brand-soft rounded px-3 py-2">{L('اعتُمد الطلب. أُرسل إلى بريد المسؤول رابط تفعيل الحساب واختيار كلمة المرور.', 'Approved. An activation link was sent to the contact email to choose a password.')}</p>}
      {r.status === 'rejected' && r.decision_note && <p className="mt-4 text-[13px] text-danger bg-danger-soft rounded px-3 py-2"><b>{L('سبب عدم الاعتماد: ', 'Reason: ')}</b>{r.decision_note}</p>}
      {r.status === 'info' && <div className="mt-4 rounded-xl border border-info/40 p-3 space-y-3">
        <div className="text-[13px]"><b>{L('تطلب المنصة: ', 'The platform asks: ')}</b><span className="whitespace-pre-line">{r.info_note}</span></div>
        <form className="space-y-2" onSubmit={e => { e.preventDefault(); const b = new FormData(); b.append('ref', r.ref); b.append('email', v.email.trim()); b.append('reply', text.trim()); if (doc) b.append('doc', doc); reply.mutate(b, { onSuccess: d => { setR(d.data); setText(''); setDoc(null) } }) }}>
          <Field req label={L('ردّكم', 'Your reply')} error={rerr?.field('reply')}><textarea className="field" rows={3} maxLength={2000} value={text} onChange={e => setText(e.target.value)} /></Field>
          <Field label={L('مستند مرفق (اختياري — PDF أو صورة حتى 5 MB)', 'Attachment (optional — PDF or image up to 5 MB)')} error={rerr?.field('doc')}><input type="file" accept=".pdf,image/jpeg,image/png" className="field !h-auto py-1.5" onChange={e => setDoc(e.target.files?.[0] ?? null)} /></Field>
          {rerr && !Object.keys(rerr.errors).length && <div role="alert" className="text-[13px] text-danger">{rerr.message}</div>}
          <Btn kind="primary" type="submit" disabled={text.trim().length < 5 || reply.isPending} icon={reply.isPending ? <Loader2 size={15} className="animate-spin" /> : <Send size={15} />}>{L('إرسال الرد', 'Send reply')}</Btn>
        </form>
      </div>}
      {reply.isSuccess && r.status === 'reviewing' && <p className="mt-3 text-[13px] text-brand">{L('وصل ردّكم وعاد الطلب إلى المراجعة.', 'Your reply was received and the request is back under review.')}</p>}
    </Panel>}
  </div>
}
