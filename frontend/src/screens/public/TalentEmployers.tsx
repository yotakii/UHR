import { useEffect, useState } from 'react'
import { Building2, CheckCircle2, Loader2 } from 'lucide-react'
import { useL, useLang, bi } from '../../lib/store'
import { setMeta } from '../../lib/seo'
import { ApiError } from '../../lib/api'
import { INST_KINDS, SECTORS, useEmployerSignup, useTalentLanding } from '../../lib/talent'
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
  const ok = v.name_ar.trim().length >= 3 && (institution ? v.inst_kind : v.sector) && v.governorate && v.cr_no.trim() && v.contact_name.trim().length >= 3 && /.+@.+\..+/.test(v.email) && v.phone.trim().length >= 7 && v.agree
  if (sign.isSuccess) return <div className="max-w-xl mx-auto px-5 py-10"><Panel><div className="text-center space-y-2 py-4">
    <CheckCircle2 size={40} className="mx-auto text-brand" /><h1 className="text-[20px] font-bold">{L('استلمنا طلب تسجيل جهتكم', 'We received your sign-up request')}</h1>
    <p className="text-ink-2">{L('يراجع فريق المنصة البيانات والسجل التجاري، ثم يصل إلى بريد مسؤول التوظيف رابط لتفعيل الحساب واختيار كلمة المرور.', 'The platform team reviews your details and commercial register; the recruiter then receives an email link to activate the account and choose a password.')}</p></div></Panel></div>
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
        <Field label={institution ? L('صورة الترخيص (PDF أو صورة، حتى 5 MB)', 'Licence copy (PDF or image, up to 5 MB)') : L('صورة السجل التجاري (PDF أو صورة، حتى 5 MB)', 'Commercial register copy (PDF or image, up to 5 MB)')} className="sm:col-span-2" error={err?.field('doc')}><input type="file" accept=".pdf,image/jpeg,image/png" className="field !h-auto py-1.5" onChange={e => setDoc(e.target.files?.[0] ?? null)} /></Field>
        <Field req label={institution ? L('اسم المسؤول (شؤون الطلاب أو مكتب التوظيف)', 'Officer name (student affairs or careers office)') : L('اسم مسؤول التوظيف', 'Recruiter name')} error={err?.field('contact_name')}><input className="field" value={v.contact_name} maxLength={120} onChange={e => set('contact_name', e.target.value)} /></Field>
        <Field label={L('المسمى الوظيفي', 'Job title')}><input className="field" value={v.contact_title} maxLength={120} onChange={e => set('contact_title', e.target.value)} /></Field>
        <Field req label={L('بريد العمل', 'Work email')} hint={L('يصل إليه رابط تفعيل الحساب بعد الاعتماد.', 'The activation link is sent here after approval.')} error={err?.field('email')}><input type="email" className="field ltr text-start" value={v.email} onChange={e => set('email', e.target.value)} /></Field>
        <Field req label={L('الهاتف', 'Phone')} error={err?.field('phone')}><input className="field ltr text-start" value={v.phone} maxLength={30} onChange={e => set('phone', e.target.value)} /></Field>
        <Field label={L('ملاحظات (اختياري)', 'Notes (optional)')} className="sm:col-span-2"><textarea className="field" rows={2} maxLength={1000} value={v.note} onChange={e => set('note', e.target.value)} /></Field>
        <label className="sm:col-span-2 flex gap-2 text-[13px]"><input type="checkbox" className="mt-1" checked={v.agree} onChange={e => set('agree', e.target.checked)} />
          <span>{institution ? L('نلتزم بأن تكون البيانات التي نوثّقها مطابقة لسجلاتنا الرسمية، وألا نستخدم بيانات الخريجين إلا للتوثيق ومتابعة التوظيف، وألا نعدّل ملف أي خريج إلا بموافقته.', 'We confirm only data matching our official records, use graduate data for verification and outcome follow-up only, and never edit a graduate profile without consent.') : L('نلتزم باستخدام ملفات الباحثين عن عمل لغرض التوظيف فقط، وعدم طلب أي رسوم منهم، وعدم مشاركة بياناتهم، وبأن أي توظيف لمرشح عُرّفنا به عبر المنصة يُسجَّل عليها.', 'We will use job-seeker profiles for hiring only, never charge candidates, never share their data, and record on the platform any hire of a candidate introduced through it.')}</span></label>
        {err && !Object.keys(err.errors).length && <div role="alert" className="sm:col-span-2 text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.message}</div>}
        <div className="sm:col-span-2"><Btn kind="primary" type="submit" className="w-full" disabled={!ok || sign.isPending} icon={sign.isPending ? <Loader2 size={15} className="animate-spin" /> : <Building2 size={15} />}>{L('إرسال طلب التسجيل', 'Send the sign-up request')}</Btn></div>
      </form>
    </Panel>
  </div>
}
