import { useEffect, useState, type ReactNode } from 'react'
import { BadgeCheck, Building2, EyeOff, FileUser, GraduationCap, Handshake, Loader2, MapPin, ShieldCheck, Sparkles, UserPlus, Users } from 'lucide-react'
import { useL, useLang, bi } from '../../lib/store'
import { useMe } from '../../lib/session'
import { navigate, useRoute } from '../../lib/router'
import { setMeta } from '../../lib/seo'
import { ApiError } from '../../lib/api'
import { WINDOW_PHASE, useCohortInfo, usePublicWindows, useTalentLanding, useTalentRegister } from '../../lib/talent'
import { Btn, Field, Panel } from '../../ui/kit'
import { PasswordFields, passwordOk } from '../../ui/password'

/** UHR TALENT (29a) — «التوظيف الموثّق للخريجين»: الصفحة العامة بجانب «فرص العمل» */
export function TalentLanding() {
  const L = useL()
  const d = useTalentLanding().data
  const me = useMe().data
  useEffect(() => setMeta({ title: L('UHR TALENT — ملفك المهني يصل إلى جهات التوظيف', 'UHR TALENT — your profile reaches employers'),
    description: L('أنشئ ملفك المهني مرة واحدة، واختر ظهوره لجهات التوظيف دون اسمك ووسائل تواصلك حتى توافق أنت.', 'Build your professional profile once and show it to employers without your name or contacts until you agree.') }), [L])
  const cta = me ? (me.portal === 'candidate' ? '/my/passport' : null) : '/talent/join'
  const stats: [ReactNode, number | undefined, string][] = [
    [<FileUser key="p" />, d?.stats.published, L('ملفاً منشوراً', 'published profiles')],
    [<MapPin key="g" />, d?.stats.governorates, L('محافظات', 'governorates')],
  ]
  const steps: [ReactNode, string, string][] = [
    [<UserPlus key="1" size={20} />, L('أنشئ ملفك', 'Build your profile'), L('تسع خطوات قصيرة: تعليمك، تدريبك، مهاراتك، لغاتك ومشاريعك. تتولّد منها سيرة ذاتية بالعربية والإنكليزية.', 'Nine short steps: education, training, skills, languages and projects. A bilingual CV is generated from them.')],
    [<EyeOff key="2" size={20} />, L('اختر الظهور', 'Choose your visibility'), L('تراه جهات التوظيف دون اسمك وصورتك ووسائل تواصلك. يمكنك إيقاف الظهور متى شئت.', 'Employers see it without your name, photo or contacts. Pause it any time.')],
    [<Handshake key="3" size={20} />, L('تصلك طلبات التعارف', 'Receive introduction requests'), L('الجهة المهتمة ترسل طلب تعارف بنطاق راتب معلن، وأنت تقرر القبول أو الرفض.', 'An interested employer sends a request with a stated salary range — you accept or decline.')],
    [<BadgeCheck key="4" size={20} />, L('من التعارف إلى التوظيف', 'From introduction to hire'), L('عند قبولك فقط تظهر هويتك لتلك الجهة وحدها، ثم تتابع المقابلة والعرض من حسابك.', 'Only after you accept does that employer alone see who you are; follow the interview and offer from your account.')],
  ]
  const who: [ReactNode, string, string][] = [
    [<GraduationCap key="g" size={22} />, L('للخريجين والباحثين عن عمل', 'For graduates and job seekers'), L('ملف واحد منظّم يُرى دون واسطة، وفرص بنطاق راتب واضح.', 'One structured profile seen on merit, and offers with a clear salary range.')],
    [<Building2 key="e" size={22} />, L('لجهات التوظيف', 'For employers'), L('مرشحون منظّمون قابلون للمقارنة، وتعارف مباشر بدل فرز مئات السير الذاتية.', 'Structured, comparable candidates and direct introductions instead of sifting hundreds of CVs.')],
    [<Users key="i" size={22} />, L('للمعاهد والجامعات', 'For institutes and universities'), L('ارفع قوائم دفعاتك، ووثّق مؤهلات خريجيك، وتابع وصولهم لجهات التوظيف.', 'Upload cohort lists, verify your graduates’ qualifications and follow their reach to employers.')],
  ]
  return <div className="max-w-6xl mx-auto px-5 md:px-8 py-6 md:py-8 space-y-8">
    <section className="show-root relative overflow-hidden rounded-3xl px-7 py-9 md:px-12 md:py-12">
      <div className="show-bg" aria-hidden><i /><i /></div><div className="show-grid" aria-hidden />
      <div className="relative grid md:grid-cols-[1.4fr_1fr] gap-8 items-center show-in">
        <div><div className="text-[12px] font-bold tracking-[.3em] text-brand ltr text-start">UHR TALENT</div>
          <h1 className="mt-3 text-[clamp(28px,4vw,48px)] font-black leading-[1.15]">{L('ملفك المهني يصل إلى جهات التوظيف — وأنت من يقرر', 'Your profile reaches employers — and you decide')}</h1>
          <p className="mt-3 text-show-fg/70 text-[16px] max-w-[54ch]">{L('التوظيف الموثّق للخريجين: ملف تملكه أنت، يظهر دون هويتك، وتصلك الفرص كطلبات تعارف بنطاق راتب معلن.', 'Verified graduate hiring: a profile you own, shown without your identity, with opportunities arriving as introduction requests with a stated salary range.')}</p>
          <div className="mt-6 flex flex-wrap gap-2">
            {cta ? <a href={cta} className="h-11 px-5 rounded-xl bg-brand text-on-brand font-bold hover:brightness-110 inline-flex items-center gap-2"><FileUser size={18} />{me ? L('افتح ملفي المهني', 'Open my profile') : L('أنشئ ملفك مجاناً', 'Create your free profile')}</a>
              : <span className="text-[13px] text-show-fg/70">{L('الملف المهني متاح لحسابات الباحثين عن عمل.', 'The profile is for job-seeker accounts.')}</span>}
            <a href="/talent/employers" className="h-11 px-5 rounded-xl border border-show-fg/20 font-bold hover:bg-show-fg/[.06] inline-flex items-center">{L('سجّل جهتك للتوظيف', 'Register as an employer')}</a>
            <a href="/talent/institutes" className="h-11 px-5 rounded-xl border border-show-fg/20 font-bold hover:bg-show-fg/[.06] inline-flex items-center">{L('سجّل معهدك أو جامعتك', 'Register your institute')}</a>
          </div></div>
        <div className="grid grid-cols-2 gap-3">{stats.map(([ic, n, t], k) =>
          <div key={k} className="rounded-2xl border border-show-fg/10 bg-show-fg/[.05] p-4 text-center"><div className="icon-orb mx-auto size-12 rounded-full border border-brand/40 grid place-items-center text-brand">{ic}</div>
            <div className="mt-3 text-[22px] font-black num">{n ?? '—'}</div><div className="text-[12px] font-semibold text-show-fg/75">{t}</div></div>)}</div>
      </div>
    </section>

    <Windows />

    <section>
      <h2 className="text-[18px] font-bold mb-3">{L('كيف يعمل؟', 'How it works')}</h2>
      <ol className="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(230px,1fr))]">{steps.map(([ic, t, s], i) =>
        <li key={i} className="rounded-2xl border border-line bg-surface p-5"><div className="flex items-center gap-2"><span className="size-9 rounded-xl grid place-items-center bg-brand-soft text-brand">{ic}</span><span className="text-[12px] text-ink-3 num">{i + 1}</span></div>
          <div className="mt-3 font-bold">{t}</div><p className="mt-1 text-[13px] text-ink-2 leading-relaxed">{s}</p></li>)}</ol>
    </section>

    <section className="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(260px,1fr))]">{who.map(([ic, t, s], i) =>
      <div key={i} className="rounded-2xl border border-line bg-surface p-5 flex gap-3"><span className="size-11 shrink-0 rounded-xl grid place-items-center bg-info-soft text-info">{ic}</span>
        <div><div className="font-bold">{t}</div><p className="mt-1 text-[13px] text-ink-2">{s}</p></div></div>)}</section>

    <section className="grid md:grid-cols-2 gap-3">
      <div className="rounded-2xl border border-line bg-surface p-5"><div className="flex items-center gap-2 font-bold"><ShieldCheck size={18} className="text-brand" />{L('خصوصيتك أولاً', 'Your privacy first')}</div>
        <ul className="mt-2 text-[13px] text-ink-2 space-y-1.5 list-disc ps-5">
          <li>{L('لا يظهر اسمك وصورتك ووسائل تواصلك لأي جهة قبل أن تقبل طلبها.', 'Your name, photo and contacts are never shown to an employer before you accept its request.')}</li>
          <li>{L('الجنس والعمر والجنسية والصورة لا تدخل في أي ترتيب أو مطابقة.', 'Gender, age, nationality and photo never enter any ranking or matching.')}</li>
          <li>{L('راتبك المتوقع خاص بك، ويمكنك تصدير بياناتك أو حذف ملفك في أي وقت.', 'Your expected salary stays private, and you can export your data or delete your profile at any time.')}</li>
        </ul></div>
      <div className="rounded-2xl border border-brass/40 bg-brass-soft/40 p-5"><div className="flex items-center gap-2 font-bold"><Sparkles size={18} className="text-brass" />{L('الظهور المميّز (اختياري)', 'Featured listing (optional)')}</div>
        <p className="mt-2 text-[13px] text-ink-2">{L('إنشاء الملف ونشره مجاني. يمكنك اختيارياً الاشتراك بالظهور المميّز ليظهر ملفك في مقدمة القوائم بشارة «مميّز» معلنة لجهات التوظيف، لمدة الباقة التي تختارها.', 'Creating and publishing your profile is free. Optionally, a featured listing shows your profile first with a disclosed «Featured» badge for the package period you choose.')}</p>
        <p className="mt-2 text-[12px] text-ink-3">{L('الشارة تعني الاشتراك فقط، ولا تعني توثيقاً أو توصية.', 'The badge means a subscription only — not verification or a recommendation.')}</p></div>
    </section>
  </div>
}

/** نوافذ التوظيف الجارية والقادمة — وقاعدة الوصول المبكر معلنة */
function Windows() {
  const L = useL(); const lang = useLang()
  const ws = usePublicWindows().data
  if (!ws?.length) return null
  return <section>
    <h2 className="text-[18px] font-bold mb-3">{L('نوافذ التوظيف', 'Hiring windows')}</h2>
    <div className="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(280px,1fr))]">{ws.map(w => <article key={w.id} className="rounded-2xl border border-line bg-surface p-4 text-[13px] space-y-1">
      <div className="flex items-center gap-2"><b className="text-[15px] flex-1">{w.title}</b><span className={`px-2 py-0.5 rounded-full text-[11px] font-bold ${w.phase === 'open' ? 'bg-brand-soft text-brand-2' : 'bg-info-soft text-info'}`}>{bi(WINDOW_PHASE[w.phase][0], lang)}</span></div>
      <div className="text-ink-2">{bi(w.institution, lang)} · <span className="num">{w.graduates}</span> {L('خريجاً', 'graduates')}</div>
      <div className="text-ink-3">{w.starts_on} — {w.ends_on}</div>
      {w.early_days > 0 && <div className="text-ink-3">{L(`وصول مبكر معلن: ${w.early_days} أيام قبل البداية لـ`, `Published early access: ${w.early_days} days before the start for`)} {w.partners.map(p => lang === 'en' ? p.en : p.ar).join('، ')}</div>}
    </article>)}</div>
  </section>
}

/** إنشاء حساب + بدء الملف (موافقة إنشاء الملف وإقرار العمر) */
export function TalentJoin() {
  const L = useL()
  const me = useMe().data
  const land = useTalentLanding().data
  const reg = useTalentRegister()
  const cohort = useRoute().query.cohort
  const lang = useLang()
  const inv = useCohortInfo(cohort).data
  const next = cohort ? `/my/passport?cohort=${cohort}` : '/my/passport'
  const [v, setV] = useState({ name: '', name_en: '', email: '', password: '', password_confirmation: '', agree: false, adult: false })
  useEffect(() => { if (me?.portal === 'candidate') navigate(next) }, [me, next])
  const err = reg.error instanceof ApiError ? reg.error : null
  const ok = v.name.trim().length >= 3 && /.+@.+\..+/.test(v.email) && passwordOk(v) && v.agree && v.adult
  if (me && me.portal !== 'candidate') return <div className="max-w-lg mx-auto px-5 py-10"><Panel><p className="text-ink-2">{L('أنت مسجّل بحساب شركة. الملف المهني متاح لحسابات الباحثين عن عمل؛ سجّل الخروج أولاً لإنشاء حساب جديد.', 'You are signed in with a company account. Profiles are for job-seeker accounts — sign out first to create one.')}</p></Panel></div>
  return <div className="max-w-lg mx-auto px-5 py-8">
    <Panel title={L('أنشئ ملفك المهني', 'Create your profile')} sub={L('حساب واحد لملفك المهني ولطلبات التوظيف لدى كل الشركات.', 'One account for your profile and your job applications at every company.')}>
      {inv && <div className="mb-3 rounded-xl border border-brand/40 bg-brand-soft/40 px-3 py-2 text-[13px]">{L('دعوة من', 'Invitation from')} <b>{bi(inv.institution, lang)}</b> — {inv.cohort}. {L('بعد إنشاء ملفك اطلب توثيق مؤهلك برقمك الجامعي.', 'After creating your profile, request verification with your student number.')}</div>}
      {land && !land.enabled ? <p className="text-ink-2">{L('التسجيل متوقف حالياً.', 'Sign-up is currently closed.')}</p> :
      <form className="space-y-3" onSubmit={e => { e.preventDefault(); if (ok) reg.mutate({ ...v, name: v.name.trim(), name_en: v.name_en.trim() || undefined }, { onSuccess: () => navigate(next) }) }}>
        <Field req label={L('الاسم الكامل', 'Full name')} error={err?.field('name')}><input className="field" value={v.name} maxLength={120} onChange={e => setV({ ...v, name: e.target.value })} autoFocus /></Field>
        <Field label={L('الاسم بالإنكليزية (اختياري)', 'Name in English (optional)')}><input className="field ltr text-start" value={v.name_en} maxLength={120} onChange={e => setV({ ...v, name_en: e.target.value })} /></Field>
        <Field req label={L('البريد الإلكتروني', 'Email')} error={err?.field('email')}><input type="email" className="field ltr text-start" value={v.email} onChange={e => setV({ ...v, email: e.target.value })} autoComplete="email" /></Field>
        <PasswordFields label={L('كلمة المرور', 'Password')} v={v} set={(k, x) => setV({ ...v, [k]: x })} errs={{ password: err?.field('password') }} />
        <label className="flex gap-2 text-[13px]"><input type="checkbox" checked={v.agree} onChange={e => setV({ ...v, agree: e.target.checked })} className="mt-1" />
          <span>{L('أوافق على إنشاء ملفي المهني وحفظ بياناتي لهذا الغرض. لا يظهر ملفي لأي جهة إلا بعد موافقة منفصلة مني، ويمكنني حذفه في أي وقت.', 'I agree to create my professional profile and store my data for this purpose. It is shown to no employer without my separate consent, and I can delete it at any time.')}</span></label>
        <label className="flex gap-2 text-[13px]"><input type="checkbox" checked={v.adult} onChange={e => setV({ ...v, adult: e.target.checked })} className="mt-1" />
          <span>{L(`أقرّ بأن عمري ${land?.min_age ?? 18} سنة أو أكثر.`, `I confirm I am ${land?.min_age ?? 18} or older.`)}</span></label>
        {err && !err.field('name') && !err.field('email') && !err.field('password') && <div role="alert" className="text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.message}</div>}
        <Btn kind="primary" type="submit" className="w-full" disabled={!ok || reg.isPending} icon={reg.isPending ? <Loader2 size={15} className="animate-spin" /> : <UserPlus size={15} />}>{L('إنشاء الحساب والبدء', 'Create account and start')}</Btn>
        <p className="text-[13px] text-ink-3 text-center">{L('لديك حساب؟', 'Have an account?')} <a href="/login" className="text-brand underline">{L('سجّل الدخول', 'Sign in')}</a></p>
      </form>}
    </Panel>
  </div>
}
