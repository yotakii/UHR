import { useEffect, useRef, useState, type ReactNode } from 'react'
import { BadgeCheck, Camera, Check, ChevronLeft, ChevronRight, Download, Eye, EyeOff, FileText, Loader2, Pencil, Plus, Printer, Sparkles, Trash2, Upload, X } from 'lucide-react'
import { useL, useLang, bi, fmtDate } from '../../lib/store'
import { navigate, setQuery, useRoute } from '../../lib/router'
import { ApiError } from '../../lib/api'
import { fileUrl } from '../../lib/console'
import {
  CONTRACTS, DEGREES, EXP_TYPES, LANG_LEVELS, PREMIUM_STATUS, SKILL_LEVELS, STEPS, exportTalent,
  usePremiumCancel, usePremiumReceipt, usePremiumRequest, useTalent, useTalentConsents, useTalentCv, useTalentDelete, useTalentPhoto, useTalentPublish, useTalentSave, useTalentStart,
  type Contract, type Course, type Education, type Experience, type Language, type Preferences, type PremiumState, type Project, type Skill, type TalentPage, type TalentProfile,
} from '../../lib/talent'
import { Avatar, Badge, Btn, Empty, Field, Modal, Panel, Progress, toast } from '../../ui/kit'
import { ConfirmSend } from '../../ui/decision'
import { TalentIntros } from './TalentIntros'
import { TalentVerify } from './TalentVerify'

/** UHR TALENT (29a) — «ملفي المهني»: معالج تسع خطوات، الموافقات والنشر، السيرة الذاتية، والظهور المميّز */
export function PassportApp() {
  const L = useL()
  const route = useRoute()
  const { data, isLoading, error, refetch } = useTalent()
  if (isLoading) return <div className="grid place-items-center py-20"><Loader2 className="animate-spin text-brand" /></div>
  if (error || !data) return <Panel><Empty title={L('تعذّر تحميل ملفك المهني', 'Could not load your profile')} action={<Btn onClick={() => refetch()}>{L('إعادة المحاولة', 'Retry')}</Btn>}>{error?.message}</Empty></Panel>
  if (!data.data) return <StartCard page={data} />
  if (route.parts[2] === 'cv') return <CvPrint p={data.data} />
  const step = Number(route.query.step) || 0
  return step >= 1 && step <= 9 ? <Wizard page={data} p={data.data} step={step} /> : <Overview page={data} p={data.data} />
}

function StartCard({ page }: { page: TalentPage }) {
  const L = useL()
  const start = useTalentStart()
  const [agree, setAgree] = useState(false); const [adult, setAdult] = useState(false)
  return <Panel title={L('أنشئ ملفك المهني', 'Create your professional profile')} sub={L('ملف تملكه أنت يصل إلى جهات التوظيف دون اسمك ووسائل تواصلك حتى توافق.', 'A profile you own that reaches employers without your name or contacts until you agree.')}>
    <div className="space-y-3 max-w-[70ch]">
      <label className="flex gap-2 text-[14px]"><input type="checkbox" className="mt-1" checked={agree} onChange={e => setAgree(e.target.checked)} />
        <span>{L('أوافق على إنشاء ملفي المهني وحفظ بياناتي لهذا الغرض. لا يظهر لأي جهة إلا بموافقة منفصلة مني، ويمكنني حذفه في أي وقت.', 'I agree to create my profile and store my data for this purpose. It is shown to no employer without my separate consent, and I can delete it at any time.')}</span></label>
      <label className="flex gap-2 text-[14px]"><input type="checkbox" className="mt-1" checked={adult} onChange={e => setAdult(e.target.checked)} />
        <span>{L(`أقرّ بأن عمري ${page.options.min_age} سنة أو أكثر.`, `I confirm I am ${page.options.min_age} or older.`)}</span></label>
      <Btn kind="primary" disabled={!agree || !adult || start.isPending} onClick={() => start.mutate(undefined, { onSuccess: () => navigate('/my/passport?step=1') })}>{L('ابدأ', 'Start')}</Btn>
    </div>
  </Panel>
}

const STATUS: Record<TalentProfile['status'], [{ ar: string; en: string }, 'neutral' | 'brand' | 'brass']> = {
  draft: [{ ar: 'خاص — غير منشور', en: 'Private — not published' }, 'neutral'], published: [{ ar: 'منشور لجهات التوظيف (دون هويتك)', en: 'Published to employers (anonymous)' }, 'brand'],
  paused: [{ ar: 'الظهور متوقف مؤقتاً', en: 'Visibility paused' }, 'brass'] }

function Header({ p }: { p: TalentProfile }) {
  const L = useL(); const lang = useLang()
  const photo = useTalentPhoto()
  const ref = useRef<HTMLInputElement>(null)
  return <div className="rounded-2xl border border-line bg-surface p-5 flex flex-col sm:flex-row gap-4 sm:items-center">
    <div className="relative shrink-0 self-start">
      <Avatar src={p.photo_file_id ?? undefined} size={76} />
      <button onClick={() => ref.current?.click()} className="absolute -bottom-1 -end-1 size-8 rounded-full bg-surface border border-line grid place-items-center hover:bg-sub" aria-label={L('تغيير الصورة', 'Change photo')}>{photo.isPending ? <Loader2 size={14} className="animate-spin" /> : <Camera size={14} />}</button>
      <input ref={ref} type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={e => { const f = e.target.files?.[0]; if (f) photo.mutate(f, { onError: x => toast(x.message) }); e.target.value = '' }} />
    </div>
    <div className="flex-1 min-w-0">
      <div className="flex flex-wrap items-center gap-2"><h1 className="text-[20px] font-bold">{lang === 'en' && p.name_en ? p.name_en : p.name}</h1>
        <Badge tone={STATUS[p.status][1]} dot>{bi(STATUS[p.status][0], lang)}</Badge>
        {p.verified.length > 0 && <Badge tone="brand"><BadgeCheck size={12} className="inline -mt-0.5" /> {L('مؤهل موثّق', 'Verified qualification')}</Badge>}
        {p.premium.active && <Badge tone="brass"><Sparkles size={12} className="inline -mt-0.5" /> {L('مميّز حتى', 'Featured until')} {fmtDate(p.premium.until ?? undefined, lang)}</Badge>}</div>
      <div className="text-[14px] text-ink-2 truncate">{(lang === 'en' ? p.headline_en || p.headline : p.headline) || L('أضف عنواناً مهنياً قصيراً', 'Add a short professional headline')}</div>
      <div className="mt-2 flex items-center gap-2 max-w-md"><div className="flex-1"><Progress value={p.completeness} tone={p.completeness >= p.publish_min ? 'brand' : 'brass'} /></div>
        <span className="text-[12px] num text-ink-3">{L('اكتمال الملف', 'Complete')} {p.completeness}%</span></div>
      <p className="text-[12px] text-ink-3 mt-1">{L('الصورة تظهر لك وحدك ولا تظهر لجهات التوظيف قبل قبولك.', 'Your photo is visible to you only, and to employers only after you accept.')}</p>
    </div>
  </div>
}

function Overview({ page, p }: { page: TalentPage; p: TalentProfile }) {
  const L = useL(); const lang = useLang()
  const publish = useTalentPublish()
  const [premium, setPremium] = useState(false)
  const fail = (e: unknown) => toast(e instanceof ApiError ? e.message : L('تعذّر التنفيذ', 'Could not complete'))
  const counts: Record<string, number> = { personal: [p.phone, p.governorate, p.dob, p.headline, p.about].filter(Boolean).length, education: p.education.length, experience: p.experience.length,
    skills: p.skills.length, languages: p.languages.length, courses: p.courses.length, projects: p.projects.length, preferences: p.preferences.roles.length + p.preferences.contracts.length }
  return <div className="space-y-4">
    <Header p={p} />
    <div className="flex flex-wrap gap-2">
      <Btn kind="primary" icon={<Pencil size={15} />} onClick={() => navigate(`/my/passport?step=${Math.min(p.step || 1, 9)}`)}>{p.completeness < 100 ? L('أكمل ملفي', 'Continue my profile') : L('تعديل الملف', 'Edit profile')}</Btn>
      {p.status === 'published'
        ? <Btn icon={<EyeOff size={15} />} disabled={publish.isPending} onClick={() => publish.mutateAsync(false).then(() => toast(L('أُوقف الظهور مؤقتاً', 'Visibility paused'))).catch(fail)}>{L('إيقاف الظهور', 'Pause visibility')}</Btn>
        : <Btn icon={<Eye size={15} />} onClick={() => navigate('/my/passport?step=9')}>{L('النشر لجهات التوظيف', 'Publish to employers')}</Btn>}
      <a href="/my/passport/cv" className="inline-flex items-center gap-2 rounded-lg border border-line bg-surface h-9 px-3.5 text-[14px] font-semibold hover:bg-sub"><Printer size={15} />{L('سيرتي الذاتية', 'My CV')}</a>
      {page.premium?.ready && <Btn icon={<Sparkles size={15} />} onClick={() => setPremium(true)}>{p.premium.active ? L('تجديد الظهور المميّز', 'Renew featured listing') : L('اجعل ملفي مميّزاً', 'Feature my profile')}</Btn>}
    </div>
    {page.premium && page.premium.requests.some(r => r.status === 'pending') && <div className="rounded-xl border border-brass/40 bg-brass-soft/40 px-4 py-3 text-[13px]">{L('طلب الاشتراك المميّز قيد المراجعة — سيصلك إشعار عند تثبيت الدفع.', 'Your featured-listing request is under review — you will be notified when the payment is confirmed.')} <button className="underline text-brand" onClick={() => setPremium(true)}>{L('التفاصيل', 'Details')}</button></div>}
    <TalentIntros phone={p.phone} />
    <TalentVerify p={p} />
    <Panel title={L('أقسام الملف', 'Profile sections')} pad={false}>
      <ul className="divide-y divide-line">{STEPS.slice(0, 8).map((s, i) => <li key={s.key}>
        <a href={`/my/passport?step=${i + 1}`} className="flex items-center gap-3 px-5 py-3 hover:bg-sub">
          <span className={`size-7 rounded-full grid place-items-center text-[12px] num ${counts[s.key] ? 'bg-brand-soft text-brand' : 'bg-sub text-ink-3'}`}>{counts[s.key] ? <Check size={14} /> : i + 1}</span>
          <span className="flex-1 font-medium">{bi(s.label, lang)}</span><span className="text-[12px] text-ink-3 num">{counts[s.key] || '—'}</span><ChevronLeft size={16} className="text-ink-3 ltr:rotate-180" /></a></li>)}</ul>
    </Panel>
    <PrivacyPanel p={p} />
    {page.premium && <PremiumModal open={premium} onClose={() => setPremium(false)} s={page.premium} />}
  </div>
}

/** المعالج: خطوة لكل قسم مع حفظ تلقائي بعد التوقف عن الكتابة، و«التالي» يحفظ وينتقل */
function Wizard({ page, p, step }: { page: TalentPage; p: TalentProfile; step: number }) {
  const L = useL(); const lang = useLang()
  const go = (n: number) => { setQuery({ step: String(n) }); window.scrollTo({ top: 0 }) }
  return <div className="space-y-4">
    <div className="flex items-center justify-between gap-3"><a href="/my/passport" className="text-[13px] text-brand inline-flex items-center gap-1"><ChevronRight size={14} className="ltr:rotate-180" />{L('ملفي المهني', 'My profile')}</a>
      <span className="text-[12px] text-ink-3 num">{L('اكتمال', 'Complete')} {p.completeness}%</span></div>
    <ol className="flex flex-wrap gap-1.5">{STEPS.map((s, i) => <li key={s.key}><button onClick={() => go(i + 1)} className={`h-8 px-3 rounded-full text-[12px] font-semibold border ${i + 1 === step ? 'bg-brand text-on-brand border-brand' : 'bg-surface border-line text-ink-2 hover:bg-sub'}`}><span className="num">{i + 1}</span> · {bi(s.label, lang)}</button></li>)}</ol>
    {step === 9 ? <Review page={page} p={p} back={() => go(8)} /> : <StepForm key={step} page={page} p={p} step={step} go={go} />}
  </div>
}

type Draft = Record<string, unknown>
function initial(p: TalentProfile, key: string): Draft {
  if (key === 'personal') return { name: p.name, name_en: p.name_en ?? '', headline: p.headline ?? '', headline_en: p.headline_en ?? '', about: p.about ?? '', phone: p.phone ?? '', dob: p.dob ?? '', governorate: p.governorate ?? '', city: p.city ?? '', linkedin: p.linkedin ?? '' }
  if (key === 'preferences') return { preferences: { ...p.preferences, salary: p.preferences.salary ?? '' } }
  return { [key]: (p as unknown as Record<string, unknown[]>)[key] ?? [] }
}

function StepForm({ page, p, step, go }: { page: TalentPage; p: TalentProfile; step: number; go: (n: number) => void }) {
  const L = useL(); const lang = useLang()
  const key = STEPS[step - 1].key
  const save = useTalentSave()
  const [d, setD] = useState<Draft>(() => initial(p, key))
  const [dirty, setDirty] = useState(false)
  const [state, setState] = useState<'idle' | 'saving' | 'saved' | 'error'>('idle')
  const err = save.error instanceof ApiError ? save.error : null
  const payload = () => key === 'personal' ? Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v === '' ? null : v])) as Draft
    : key === 'preferences' ? { preferences: { ...(d.preferences as Preferences), salary: (d.preferences as { salary: unknown }).salary === '' ? null : Number((d.preferences as { salary: unknown }).salary) } } : d
  const run = (next?: number) => { setState('saving'); return save.mutateAsync({ section: key, step: next ?? step, data: payload() }).then(() => { setDirty(false); setState('saved'); if (next) go(next) }).catch(() => setState('error')) }
  // حفظ تلقائي بعد ثانية ونصف من آخر تعديل
  useEffect(() => { if (!dirty) return; const t = window.setTimeout(() => void run(), 1500); return () => window.clearTimeout(t) }, [d, dirty])   // eslint-disable-line react-hooks/exhaustive-deps
  const upd = (v: Draft) => { setD(v); setDirty(true); setState('idle') }
  const fe = (f: string) => err?.field(f)
  return <Panel title={bi(STEPS[step - 1].label, lang)} action={<span className="text-[12px] text-ink-3">{state === 'saving' ? L('جارٍ الحفظ…', 'Saving…') : state === 'saved' ? L('حُفظ', 'Saved') : state === 'error' ? <span className="text-danger">{L('لم يُحفظ — راجع الحقول', 'Not saved — check the fields')}</span> : dirty ? L('تعديلات غير محفوظة', 'Unsaved changes') : ''}</span>}>
    <div className="space-y-4">
      {key === 'personal' && <Personal d={d} set={upd} page={page} fe={fe} />}
      {key === 'education' && <ListEdit<Education> items={d.education as Education[]} set={v => upd({ education: v })} max={6} add={{ degree: 'diploma', institution: '', major: '', year: null, grade: null, ongoing: false }} addLabel={L('إضافة مؤهل', 'Add a qualification')}
        render={(e, s, i) => <div className="grid sm:grid-cols-2 gap-3">
          <Field req label={L('المؤهل', 'Degree')}><select className="field" value={e.degree} onChange={x => s({ ...e, degree: x.target.value as Education['degree'] })}>{page.options.degrees.map(g => <option key={g} value={g}>{bi(DEGREES[g], lang)}</option>)}</select></Field>
          <Field req label={L('الجامعة / المعهد', 'University / institute')} error={fe(`education.${i}.institution`)}><input className="field" value={e.institution} maxLength={160} onChange={x => s({ ...e, institution: x.target.value })} /></Field>
          <Field req label={L('التخصص', 'Major')} error={fe(`education.${i}.major`)}><input className="field" value={e.major} maxLength={120} onChange={x => s({ ...e, major: x.target.value })} /></Field>
          <div className="grid grid-cols-2 gap-3"><Field label={L('سنة التخرج', 'Graduation year')}><input type="number" className="field num" value={e.year ?? ''} onChange={x => s({ ...e, year: x.target.value ? Number(x.target.value) : null })} /></Field>
            <Field label={L('المعدل / التقدير', 'Grade')}><input className="field" value={e.grade ?? ''} maxLength={40} onChange={x => s({ ...e, grade: x.target.value || null })} /></Field></div>
          <label className="flex items-center gap-2 text-[13px]"><input type="checkbox" checked={e.ongoing} onChange={x => s({ ...e, ongoing: x.target.checked })} />{L('ما زلت أدرس', 'Still studying')}</label></div>} />}
      {key === 'experience' && <><p className="text-[13px] text-ink-3">{L('لا خبرة بعد؟ أضف تدريبك العملي أو تطوعك — يُحتسب في ملفك تماماً كالعمل.', 'No experience yet? Add your internship or volunteering — it counts just like work.')}</p>
        <ListEdit<Experience> items={d.experience as Experience[]} set={v => upd({ experience: v })} max={12} add={{ type: 'intern', org: '', role: '', from: null, to: null, current: false, description: null }} addLabel={L('إضافة خبرة أو تدريب أو تطوع', 'Add experience, internship or volunteering')}
          render={(e, s, i) => <div className="grid sm:grid-cols-2 gap-3">
            <Field req label={L('النوع', 'Type')}><select className="field" value={e.type} onChange={x => s({ ...e, type: x.target.value as Experience['type'] })}>{(Object.keys(EXP_TYPES) as Experience['type'][]).map(k => <option key={k} value={k}>{bi(EXP_TYPES[k], lang)}</option>)}</select></Field>
            <Field req label={L('الجهة', 'Organisation')} error={fe(`experience.${i}.org`)}><input className="field" value={e.org} maxLength={160} onChange={x => s({ ...e, org: x.target.value })} /></Field>
            <Field req label={L('الدور / المسمى', 'Role')} error={fe(`experience.${i}.role`)}><input className="field" value={e.role} maxLength={120} onChange={x => s({ ...e, role: x.target.value })} /></Field>
            <div className="grid grid-cols-2 gap-3"><Field label={L('من', 'From')}><input type="month" className="field" value={e.from ?? ''} onChange={x => s({ ...e, from: x.target.value || null })} /></Field>
              <Field label={L('إلى', 'To')} error={fe(`experience.${i}.to`)}><input type="month" className="field" disabled={e.current} value={e.to ?? ''} onChange={x => s({ ...e, to: x.target.value || null })} /></Field></div>
            <label className="flex items-center gap-2 text-[13px]"><input type="checkbox" checked={e.current} onChange={x => s({ ...e, current: x.target.checked, to: x.target.checked ? null : e.to })} />{L('ما زلت فيها', 'Current')}</label>
            <Field label={L('ماذا أنجزت؟', 'What did you achieve?')} className="sm:col-span-2"><textarea className="field" rows={2} maxLength={800} value={e.description ?? ''} onChange={x => s({ ...e, description: x.target.value || null })} /></Field></div>} /></>}
      {key === 'skills' && <Skills items={d.skills as Skill[]} set={v => upd({ skills: v })} suggestions={page.options.skills} />}
      {key === 'languages' && <ListEdit<Language> items={d.languages as Language[]} set={v => upd({ languages: v })} max={8} add={{ lang: '', level: 'good' }} addLabel={L('إضافة لغة', 'Add a language')}
        render={(e, s, i) => <div className="grid grid-cols-2 gap-3"><Field req label={L('اللغة', 'Language')} error={fe(`languages.${i}.lang`)}><input className="field" list="talent-langs" value={e.lang} maxLength={40} onChange={x => s({ ...e, lang: x.target.value })} /></Field>
          <Field req label={L('المستوى', 'Level')}><select className="field" value={e.level} onChange={x => s({ ...e, level: x.target.value as Language['level'] })}>{(Object.keys(LANG_LEVELS) as Language['level'][]).map(k => <option key={k} value={k}>{bi(LANG_LEVELS[k], lang)}</option>)}</select></Field>
          <datalist id="talent-langs">{['العربية', 'English', 'Français', 'Deutsch', 'Türkçe', 'Русский'].map(x => <option key={x} value={x} />)}</datalist></div>} />}
      {key === 'courses' && <ListEdit<Course> items={d.courses as Course[]} set={v => upd({ courses: v })} max={15} add={{ title: '', org: null, year: null }} addLabel={L('إضافة دورة', 'Add a course')}
        render={(e, s, i) => <div className="grid sm:grid-cols-[2fr_1.4fr_.8fr] gap-3"><Field req label={L('الدورة', 'Course')} error={fe(`courses.${i}.title`)}><input className="field" value={e.title} maxLength={160} onChange={x => s({ ...e, title: x.target.value })} /></Field>
          <Field label={L('الجهة', 'Provider')}><input className="field" value={e.org ?? ''} maxLength={120} onChange={x => s({ ...e, org: x.target.value || null })} /></Field>
          <Field label={L('السنة', 'Year')}><input type="number" className="field num" value={e.year ?? ''} onChange={x => s({ ...e, year: x.target.value ? Number(x.target.value) : null })} /></Field></div>} />}
      {key === 'projects' && <ListEdit<Project> items={d.projects as Project[]} set={v => upd({ projects: v })} max={10} add={{ title: '', description: null, link: null }} addLabel={L('إضافة مشروع', 'Add a project')}
        render={(e, s, i) => <div className="grid gap-3"><Field req label={L('المشروع', 'Project')} error={fe(`projects.${i}.title`)}><input className="field" value={e.title} maxLength={160} onChange={x => s({ ...e, title: x.target.value })} /></Field>
          <Field label={L('الوصف', 'Description')}><textarea className="field" rows={2} maxLength={800} value={e.description ?? ''} onChange={x => s({ ...e, description: x.target.value || null })} /></Field>
          <Field label={L('رابط (اختياري)', 'Link (optional)')} error={fe(`projects.${i}.link`)}><input className="field ltr text-start" value={e.link ?? ''} placeholder="https://" onChange={x => s({ ...e, link: x.target.value || null })} /></Field></div>} />}
      {key === 'preferences' && <Prefs d={d.preferences as PrefDraft} set={v => upd({ preferences: v })} page={page} />}
      {err && <div role="alert" className="text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.message}</div>}
      <div className="flex flex-wrap justify-between gap-2 pt-2 border-t border-line">
        <Btn disabled={step === 1 || save.isPending} onClick={() => (dirty ? run(step - 1) : Promise.resolve(go(step - 1)))}>{L('السابق', 'Back')}</Btn>
        <Btn kind="primary" disabled={save.isPending} onClick={() => void run(step + 1)}>{save.isPending ? L('جارٍ الحفظ…', 'Saving…') : L('حفظ ومتابعة', 'Save and continue')}</Btn>
      </div>
    </div>
  </Panel>
}

function Personal({ d, set, page, fe }: { d: Draft; set: (v: Draft) => void; page: TalentPage; fe: (f: string) => string | undefined }) {
  const L = useL(); const lang = useLang()
  const t = (k: string) => (d[k] as string) ?? ''
  const f = (k: string, v: string) => set({ ...d, [k]: v })
  return <div className="grid sm:grid-cols-2 gap-3">
    <Field req label={L('الاسم الكامل', 'Full name')} error={fe('name')}><input className="field" value={t('name')} maxLength={120} onChange={e => f('name', e.target.value)} /></Field>
    <Field label={L('الاسم بالإنكليزية', 'Name in English')}><input className="field ltr text-start" value={t('name_en')} maxLength={120} onChange={e => f('name_en', e.target.value)} /></Field>
    <Field label={L('عنوان مهني قصير', 'Professional headline')} hint={L('مثال: خريجة فندقة وضيافة تبحث عن عمل في الاستقبال', 'e.g. Hospitality graduate looking for a front-desk role')}><input className="field" value={t('headline')} maxLength={160} onChange={e => f('headline', e.target.value)} /></Field>
    <Field label={L('العنوان المهني بالإنكليزية', 'Headline in English')}><input className="field ltr text-start" value={t('headline_en')} maxLength={160} onChange={e => f('headline_en', e.target.value)} /></Field>
    <Field label={L('نبذة عني', 'About me')} className="sm:col-span-2" hint={L('ثلاثة أسطر عن نفسك وما تبحث عنه (40 حرفاً على الأقل).', 'Three lines about you and what you are looking for (40+ characters).')}><textarea className="field" rows={3} maxLength={1500} value={t('about')} onChange={e => f('about', e.target.value)} /></Field>
    <Field label={L('الجوال', 'Mobile')} error={fe('phone')} hint={L('لا يظهر لأي جهة قبل قبولك.', 'Hidden from employers until you accept.')}><input className="field ltr text-start" value={t('phone')} maxLength={30} onChange={e => f('phone', e.target.value)} /></Field>
    <Field label={L('تاريخ الميلاد', 'Date of birth')} error={fe('dob')} hint={L(`للتحقق من العمر (${page.options.min_age}+) فقط — لا يظهر لأحد ولا يدخل المطابقة.`, `Age check (${page.options.min_age}+) only — never shown or used for matching.`)}><input type="date" className="field" value={t('dob')} onChange={e => f('dob', e.target.value)} /></Field>
    <Field label={L('المحافظة', 'Governorate')}><select className="field" value={t('governorate')} onChange={e => f('governorate', e.target.value)}><option value="">—</option>{page.options.governorates.map(g => <option key={g.code} value={g.code}>{bi(g, lang)}</option>)}</select></Field>
    <Field label={L('المدينة / المنطقة', 'City / area')}><input className="field" value={t('city')} maxLength={80} onChange={e => f('city', e.target.value)} /></Field>
    <Field label="LinkedIn" error={fe('linkedin')} className="sm:col-span-2"><input className="field ltr text-start" value={t('linkedin')} placeholder="https://www.linkedin.com/in/…" onChange={e => f('linkedin', e.target.value)} /></Field>
  </div>
}

function ListEdit<T>({ items, set, render, add, addLabel, max }: { items: T[]; set: (v: T[]) => void; render: (x: T, s: (v: T) => void, i: number) => ReactNode; add: T; addLabel: string; max: number }) {
  const L = useL()
  return <div className="space-y-3">
    {items.length === 0 && <p className="text-[13px] text-ink-3">{L('لا شيء بعد.', 'Nothing yet.')}</p>}
    {items.map((x, i) => <div key={i} className="rounded-xl border border-line p-3 relative">
      <button className="absolute top-2 end-2 p-1 rounded hover:bg-sub text-ink-3" aria-label={L('حذف', 'Remove')} onClick={() => set(items.filter((_, j) => j !== i))}><X size={15} /></button>
      <div className="pe-7">{render(x, v => set(items.map((y, j) => j === i ? v : y)), i)}</div></div>)}
    {items.length < max && <Btn size="sm" icon={<Plus size={14} />} onClick={() => set([...items, add])}>{addLabel}</Btn>}
  </div>
}

function Skills({ items, set, suggestions }: { items: Skill[]; set: (v: Skill[]) => void; suggestions: string[] }) {
  const L = useL(); const lang = useLang()
  const [q, setQ] = useState('')
  const has = (n: string) => items.some(s => s.name.trim().toLowerCase() === n.trim().toLowerCase())
  const addOne = (n: string) => { if (!n.trim() || has(n) || items.length >= 30) return; set([...items, { name: n.trim(), level: 2 }]); setQ('') }
  return <div className="space-y-3">
    <div className="flex gap-2"><input className="field flex-1" value={q} maxLength={60} placeholder={L('اكتب مهارة واضغط Enter', 'Type a skill and press Enter')} onChange={e => setQ(e.target.value)} onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); addOne(q) } }} />
      <Btn icon={<Plus size={14} />} onClick={() => addOne(q)} disabled={!q.trim()}>{L('إضافة', 'Add')}</Btn></div>
    <div className="flex flex-wrap gap-1.5">{suggestions.filter(s => !has(s) && (!q || s.toLowerCase().includes(q.toLowerCase()))).slice(0, 14).map(s =>
      <button key={s} onClick={() => addOne(s)} className="h-7 px-2.5 rounded-full border border-dashed border-line text-[12px] text-ink-2 hover:bg-sub">+ {s}</button>)}</div>
    <ul className="grid gap-2 [grid-template-columns:repeat(auto-fill,minmax(240px,1fr))]">{items.map((s, i) => <li key={s.name} className="rounded-xl border border-line px-3 py-2 flex items-center gap-2">
      <span className="flex-1 min-w-0 truncate font-medium text-[14px]">{s.name}</span>
      <select className="field !h-8 !w-auto text-[12px]" value={s.level} onChange={e => set(items.map((x, j) => j === i ? { ...x, level: Number(e.target.value) } : x))}>{SKILL_LEVELS.map((l, k) => <option key={k} value={k + 1}>{bi(l, lang)}</option>)}</select>
      <button className="p-1 rounded hover:bg-sub text-ink-3" aria-label={L('حذف', 'Remove')} onClick={() => set(items.filter((_, j) => j !== i))}><X size={14} /></button></li>)}</ul>
  </div>
}

type PrefDraft = Omit<Preferences, 'salary'> & { salary: number | string | null }

function Prefs({ d, set, page }: { d: PrefDraft; set: (v: PrefDraft) => void; page: TalentPage }) {
  const L = useL(); const lang = useLang()
  const [role, setRole] = useState('')
  const toggle = <K extends 'governorates' | 'contracts'>(k: K, v: string) => set({ ...d, [k]: d[k].includes(v as never) ? d[k].filter(x => x !== v) : [...d[k], v] })
  return <div className="space-y-4">
    <Field label={L('الوظائف التي أبحث عنها', 'Roles I am looking for')} hint={L('حتى 6 أدوار.', 'Up to 6 roles.')}>
      <div className="flex gap-2"><input className="field flex-1" value={role} maxLength={80} onChange={e => setRole(e.target.value)} onKeyDown={e => { if (e.key === 'Enter' && role.trim() && d.roles.length < 6) { e.preventDefault(); set({ ...d, roles: [...d.roles, role.trim()] }); setRole('') } }} />
        <Btn icon={<Plus size={14} />} disabled={!role.trim() || d.roles.length >= 6} onClick={() => { set({ ...d, roles: [...d.roles, role.trim()] }); setRole('') }}>{L('إضافة', 'Add')}</Btn></div></Field>
    {d.roles.length > 0 && <div className="flex flex-wrap gap-1.5">{d.roles.map((r, i) => <span key={i} className="h-7 ps-3 pe-1 rounded-full bg-brand-soft text-brand-2 text-[12px] font-semibold inline-flex items-center gap-1">{r}<button aria-label={L('حذف', 'Remove')} className="p-0.5" onClick={() => set({ ...d, roles: d.roles.filter((_, j) => j !== i) })}><X size={12} /></button></span>)}</div>}
    <Field div label={L('نوع العمل', 'Work type')}><div className="flex flex-wrap gap-1.5">{page.options.contracts.map(c => <Chip key={c} on={d.contracts.includes(c)} onClick={() => toggle('contracts', c)}>{bi(CONTRACTS[c as Contract], lang)}</Chip>)}</div></Field>
    <Field div label={L('المحافظات التي أقبل العمل فيها', 'Governorates I would work in')}><div className="flex flex-wrap gap-1.5">{page.options.governorates.map(g => <Chip key={g.code} on={d.governorates.includes(g.code)} onClick={() => toggle('governorates', g.code)}>{bi(g, lang)}</Chip>)}</div></Field>
    <label className="flex items-center gap-2 text-[14px]"><input type="checkbox" checked={d.relocate} onChange={e => set({ ...d, relocate: e.target.checked })} />{L('مستعد للانتقال إلى محافظة أخرى', 'Willing to relocate')}</label>
    <div className="grid sm:grid-cols-3 gap-3">
      <Field label={L('الراتب الشهري المتوقع', 'Expected monthly salary')} hint={L('خاص بك — لا يظهر لأي جهة.', 'Private — never shown to employers.')}><input type="number" min={0} className="field num" value={d.salary ?? ''} onChange={e => set({ ...d, salary: e.target.value })} /></Field>
      <Field label={L('العملة', 'Currency')}><select className="field" value={d.currency} onChange={e => set({ ...d, currency: e.target.value })}>{page.options.currencies.map(c => <option key={c} value={c}>{c}</option>)}</select></Field>
      <Field label={L('متاح للعمل من', 'Available from')}><input type="date" className="field" value={d.available_from ?? ''} onChange={e => set({ ...d, available_from: e.target.value || null })} /></Field>
    </div>
  </div>
}

function Chip({ on, onClick, children }: { on: boolean; onClick: () => void; children: ReactNode }) {
  return <button type="button" onClick={onClick} aria-pressed={on} className={`h-8 px-3 rounded-full text-[12px] font-semibold border ${on ? 'bg-brand text-on-brand border-brand' : 'bg-surface border-line text-ink-2 hover:bg-sub'}`}>{children}</button>
}

/** الخطوة 9: المراجعة والموافقات والنشر */
function Review({ page, p, back }: { page: TalentPage; p: TalentProfile; back: () => void }) {
  const L = useL()
  const consents = useTalentConsents(); const publish = useTalentPublish()
  const fail = (e: unknown) => toast(e instanceof ApiError ? e.message : L('تعذّر التنفيذ', 'Could not complete'))
  const showcase = !!p.consents.showcase; const marketing = !!p.consents.marketing
  const ready = p.completeness >= p.publish_min && showcase && !!p.dob
  return <div className="space-y-4">
    <Panel title={L('المراجعة والموافقات', 'Review & consents')}>
      <div className="space-y-4">
        <div className="flex items-center gap-3"><div className="flex-1"><Progress value={p.completeness} tone={p.completeness >= p.publish_min ? 'brand' : 'brass'} /></div><span className="num text-[13px]">{p.completeness}%</span></div>
        {p.completeness < p.publish_min && <p className="text-[13px] text-ink-2">{L(`يُنشر الملف عند اكتماله بنسبة ${p.publish_min}% على الأقل.`, `Profiles publish at ${p.publish_min}% complete or more.`)}</p>}
        {!showcase && <p className="text-[13px] text-ink-2">{L('للنشر: وافق أدناه على عرض ملفك لجهات التوظيف دون هويتك.', 'To publish: agree below to show your profile to employers without your identity.')}</p>}
        {!p.dob && <p className="text-[13px] text-ink-2">{L('أدخل تاريخ ميلادك في الخطوة الأولى (للتحقق من العمر فقط).', 'Enter your date of birth in step 1 (age check only).')}</p>}
        <ConsentRow on={showcase} busy={consents.isPending} onChange={v => consents.mutateAsync({ showcase: v, marketing }).catch(fail)}
          title={L('عرض ملفي لجهات التوظيف دون هويتي', 'Show my profile to employers without my identity')}
          text={L('تظهر لجهات التوظيف المعتمدة: مؤهلي وتخصصي ومهاراتي ولغاتي ومحافظتي وخبراتي — دون اسمي وصورتي وجوالي وبريدي. لا تُكشف هويتي إلا لجهة أقبل طلب تعارفها. يمكنني سحب الموافقة فيختفي ملفي فوراً.', 'Approved employers see my qualification, major, skills, languages, governorate and experience — without my name, photo, phone or email. My identity is revealed only to an employer whose introduction I accept. Withdrawing hides my profile immediately.')}
          at={p.consents.showcase?.at} />
        <ConsentRow on={marketing} busy={consents.isPending} onChange={v => consents.mutateAsync({ showcase, marketing: v }).catch(fail)}
          title={L('رسائل عن فرص وفعاليات توظيف (اختياري)', 'Messages about jobs and hiring events (optional)')} text={L('بريد عن نوافذ التوظيف والفعاليات المناسبة لملفي. يمكن الإيقاف في أي وقت.', 'Emails about hiring windows and events that fit my profile. Stop any time.')} at={p.consents.marketing?.at} />
      </div>
    </Panel>
    <Panel title={L('سيرتي الذاتية المرفقة (اختياري)', 'My attached CV (optional)')}><CvUpload p={p} /></Panel>
    <div className="flex flex-wrap justify-between gap-2">
      <Btn onClick={back}>{L('السابق', 'Back')}</Btn>
      <div className="flex flex-wrap gap-2">
        <a href="/my/passport/cv" className="inline-flex items-center gap-2 rounded-lg border border-line bg-surface h-9 px-3.5 text-[14px] font-semibold hover:bg-sub"><FileText size={15} />{L('معاينة السيرة', 'Preview CV')}</a>
        {p.status === 'published' ? <Btn icon={<EyeOff size={15} />} disabled={publish.isPending} onClick={() => publish.mutateAsync(false).then(() => toast(L('أُوقف الظهور مؤقتاً', 'Visibility paused'))).catch(fail)}>{L('إيقاف الظهور', 'Pause visibility')}</Btn>
          : <ConfirmSend label={<><Eye size={15} className="inline" /> {L('نشر ملفي', 'Publish my profile')}</>} disabled={!ready} busy={publish.isPending}
              summary={L('سيظهر ملفك لجهات التوظيف المعتمدة دون اسمك ووسائل تواصلك.', 'Your profile will be visible to approved employers without your name or contacts.')} confirmLabel={L('تأكيد النشر', 'Confirm publishing')}
              onConfirm={() => publish.mutateAsync(true).then(() => { toast(L('نُشر ملفك', 'Your profile is published')); navigate('/my/passport') }).catch(fail)} />}
      </div>
    </div>
    {page.premium?.ready && !p.premium.active && <p className="text-[13px] text-ink-3"><Sparkles size={13} className="inline text-brass" /> {L('يمكنك لاحقاً اختيار الظهور المميّز من صفحة ملفك.', 'You can later choose a featured listing from your profile page.')}</p>}
  </div>
}

function ConsentRow({ on, onChange, title, text, at, busy }: { on: boolean; onChange: (v: boolean) => void; title: string; text: string; at?: string; busy: boolean }) {
  const L = useL(); const lang = useLang()
  return <label className={`flex gap-3 rounded-xl border p-3 ${on ? 'border-brand/50 bg-brand-soft/30' : 'border-line'}`}>
    <input type="checkbox" className="mt-1" checked={on} disabled={busy} onChange={e => onChange(e.target.checked)} />
    <span><span className="font-semibold text-[14px]">{title}</span><span className="block text-[13px] text-ink-2 mt-0.5">{text}</span>
      {on && at && <span className="block text-[12px] text-ink-3 mt-1">{L('وافقت في', 'Agreed on')} {fmtDate(at, lang)}</span>}</span>
  </label>
}

function CvUpload({ p }: { p: TalentProfile }) {
  const L = useL()
  const cv = useTalentCv()
  const ref = useRef<HTMLInputElement>(null)
  return <div className="flex flex-wrap items-center gap-2">
    {p.cv_file_id ? <a className="text-brand underline text-[14px]" href={fileUrl(p.cv_file_id, true)} target="_blank" rel="noreferrer">{L('عرض السيرة المرفقة', 'View attached CV')}</a> : <span className="text-[13px] text-ink-3">{L('PDF أو Word حتى 5 MB. السيرة المولّدة من ملفك تكفي عادةً.', 'PDF or Word up to 5 MB. The CV generated from your profile is usually enough.')}</span>}
    <Btn size="sm" icon={cv.isPending ? <Loader2 size={14} className="animate-spin" /> : <Upload size={14} />} onClick={() => ref.current?.click()}>{p.cv_file_id ? L('استبدال', 'Replace') : L('إرفاق', 'Attach')}</Btn>
    {p.cv_file_id && <Btn size="sm" kind="ghost" icon={<Trash2 size={14} />} onClick={() => cv.mutate(null)}>{L('إزالة', 'Remove')}</Btn>}
    <input ref={ref} type="file" hidden accept=".pdf,.docx" onChange={e => { const f = e.target.files?.[0]; if (f) cv.mutate(f, { onError: x => toast(x.message) }); e.target.value = '' }} />
  </div>
}

/** الخصوصية: تصدير بياناتي وحذف الملف بكلمة المرور */
function PrivacyPanel({ p }: { p: TalentProfile }) {
  const L = useL()
  const del = useTalentDelete()
  const [open, setOpen] = useState(false); const [pw, setPw] = useState('')
  const err = del.error instanceof ApiError ? del.error : null
  return <Panel title={L('خصوصيتي', 'My privacy')}>
    <div className="space-y-3 text-[14px]">
      <p className="text-ink-2">{p.consents.showcase ? L('وافقت على عرض ملفك لجهات التوظيف دون هويتك. طلبات التعارف تظهر في الأعلى.', 'You agreed to show your profile to employers anonymously. Introduction requests appear above.') : L('ملفك خاص ولا تراه أي جهة.', 'Your profile is private and no employer can see it.')}</p>
      <div className="flex flex-wrap gap-2"><Btn icon={<Download size={15} />} onClick={() => void exportTalent()}>{L('تصدير بياناتي', 'Export my data')}</Btn>
        {!open && <Btn kind="danger" icon={<Trash2 size={15} />} onClick={() => setOpen(true)}>{L('حذف ملفي المهني', 'Delete my profile')}</Btn>}</div>
      {open && <form className="flex flex-wrap items-end gap-3" onSubmit={e => { e.preventDefault(); del.mutate(pw, { onSuccess: () => { toast(L('حُذف ملفك المهني', 'Your profile was deleted')); navigate('/my') } }) }}>
        <Field label={L('كلمة مرور حسابك للتأكيد', 'Your password to confirm')} error={err?.field('password') ?? (err && !err.field('password') ? err.message : undefined)} className="flex-1 min-w-[220px]">
          <input type="password" className="field ltr text-start" value={pw} onChange={e => { setPw(e.target.value); del.reset() }} autoComplete="current-password" autoFocus /></Field>
        <Btn type="button" onClick={() => setOpen(false)}>{L('إلغاء', 'Cancel')}</Btn><Btn kind="danger" type="submit" disabled={!pw || del.isPending}>{L('تأكيد الحذف النهائي', 'Confirm permanent deletion')}</Btn>
        <p className="w-full text-[12px] text-ink-3">{L('يُحذف الملف وصورته وسيرته المرفقة نهائياً، ويبقى حسابك وطلبات التوظيف التي قدّمتها.', 'The profile, its photo and attached CV are deleted permanently; your account and job applications stay.')}</p>
      </form>}
    </div>
  </Panel>
}

/** الظهور المميّز: الباقات + الحساب البنكي و QR + رفع الإيصال، وحالة الطلبات */
function PremiumModal({ open, onClose, s }: { open: boolean; onClose: () => void; s: PremiumState }) {
  const L = useL(); const lang = useLang()
  const req = usePremiumRequest(); const cancel = usePremiumCancel(); const attach = usePremiumReceipt()
  const [pkg, setPkg] = useState(s.packages[0]?.key ?? ''); const [note, setNote] = useState(''); const [file, setFile] = useState<File | null>(null)
  const pending = s.requests.find(r => r.status === 'pending')
  const chosen = s.packages.find(x => x.key === pkg)
  const ref = useRef<HTMLInputElement>(null)
  const fail = (e: unknown) => toast(e instanceof ApiError ? e.message : L('تعذّر التنفيذ', 'Could not complete'))
  const amount = (n: number, c: string) => <span className="num ltr">{n.toLocaleString('en')} {c}</span>
  return <Modal open={open} onClose={onClose} width={640} title={<span className="inline-flex items-center gap-2"><Sparkles size={18} className="text-brass" />{L('الظهور المميّز', 'Featured listing')}</span>}>
    <div className="space-y-4 text-[14px]">
      <p className="text-ink-2">{L('يظهر ملفك في مقدمة قوائم المرشحين بشارة «مميّز» معلنة لجهات التوظيف طوال مدة الباقة. الشارة تعني الاشتراك فقط ولا تعني توثيقاً أو توصية.', 'Your profile appears first in candidate lists with a disclosed «Featured» badge for the package period. The badge means a subscription only — not verification or a recommendation.')}</p>
      {s.active && <div className="rounded-xl bg-brand-soft/50 border border-brand/30 px-3 py-2"><BadgeCheck size={15} className="inline text-brand" /> {L('ملفك مميّز حتى', 'Featured until')} <b>{fmtDate(s.until ?? undefined, lang)}</b>. {L('التجديد يمتد من نهاية المدة الحالية.', 'Renewing extends from the current end date.')}</div>}
      {pending ? <div className="rounded-xl border border-brass/40 bg-brass-soft/40 p-3 space-y-2">
        <div className="font-semibold">{L('طلبك قيد المراجعة', 'Your request is under review')}: {bi(pending.label, lang)} — {amount(pending.amount, pending.currency)}</div>
        <p className="text-[13px] text-ink-2">{pending.receipt_file_id ? L('وصلنا الإيصال. سيصلك إشعار عند تثبيت الدفع.', 'We received your receipt. You will be notified when the payment is confirmed.') : L('بعد التحويل أرفق صورة الإيصال لتسريع التثبيت.', 'After transferring, attach the receipt to speed up confirmation.')}</p>
        <div className="flex flex-wrap gap-2"><Btn size="sm" icon={attach.isPending ? <Loader2 size={14} className="animate-spin" /> : <Upload size={14} />} onClick={() => ref.current?.click()}>{pending.receipt_file_id ? L('استبدال الإيصال', 'Replace receipt') : L('إرفاق الإيصال', 'Attach receipt')}</Btn>
          <Btn size="sm" kind="ghost" disabled={cancel.isPending} onClick={() => cancel.mutateAsync(pending.id).then(() => toast(L('أُلغي الطلب', 'Request cancelled'))).catch(fail)}>{L('إلغاء الطلب', 'Cancel request')}</Btn></div>
        <input ref={ref} type="file" hidden accept="image/*,.pdf" onChange={e => { const f = e.target.files?.[0]; if (f) attach.mutateAsync({ id: pending.id, receipt: f }).then(() => toast(L('أُرفق الإيصال', 'Receipt attached'))).catch(fail); e.target.value = '' }} />
      </div> : <>
        <div className="grid gap-2 [grid-template-columns:repeat(auto-fill,minmax(160px,1fr))]">{s.packages.map(x => <button key={x.key} onClick={() => setPkg(x.key)} aria-pressed={pkg === x.key}
          className={`rounded-xl border p-3 text-start ${pkg === x.key ? 'border-brand bg-brand-soft/40' : 'border-line hover:bg-sub'}`}><div className="font-bold">{bi(x, lang)}</div>
          <div className="text-[18px] font-black mt-1">{amount(x.amount, x.currency)}</div><div className="text-[12px] text-ink-3 num">{x.days} {L('يوماً', 'days')}</div></button>)}</div>
        {s.bank && <div className="rounded-xl border border-line p-3 grid sm:grid-cols-[1fr_auto] gap-3 items-start">
          <div className="space-y-1 text-[13px]"><div className="font-semibold text-[14px]">{L('حوّل المبلغ إلى الحساب', 'Transfer the amount to')}</div>
            {s.bank.name && <div>{L('البنك', 'Bank')}: <b>{s.bank.name}</b></div>}{s.bank.holder && <div>{L('اسم الحساب', 'Account name')}: <b>{s.bank.holder}</b></div>}
            {s.bank.account && <div>{L('رقم الحساب', 'Account no.')}: <b className="ltr num">{s.bank.account}</b></div>}{s.bank.iban && <div>IBAN: <b className="ltr num">{s.bank.iban}</b></div>}
            {(lang === 'en' ? s.bank.note_en : s.bank.note_ar) && <div className="text-ink-2">{lang === 'en' ? s.bank.note_en : s.bank.note_ar}</div>}</div>
          {s.qr && <QrImage id={s.qr} />}</div>}
        <Field label={L('ملاحظة للمراجع (اختياري)', 'Note for the reviewer (optional)')} hint={L('مثال: اسم المحوِّل أو رقم الحوالة.', 'e.g. the sender name or transfer number.')}><input className="field" value={note} maxLength={500} onChange={e => setNote(e.target.value)} /></Field>
        <Field label={L('صورة إيصال التحويل (يمكن إرفاقها لاحقاً)', 'Transfer receipt (you can attach it later)')}><input type="file" accept="image/*,.pdf" className="field !h-auto py-1.5" onChange={e => setFile(e.target.files?.[0] ?? null)} /></Field>
        <ConfirmSend block label={L('أرسلت المبلغ — اطلب التثبيت', 'I have paid — request confirmation')} disabled={!chosen} busy={req.isPending}
          summary={chosen ? <>{bi(chosen, lang)} — {amount(chosen.amount, chosen.currency)}. {L('يثبّت فريق المنصة الدفع يدوياً بعد التحقق من وصول الحوالة.', 'The platform team confirms the payment manually once the transfer arrives.')}</> : undefined}
          onConfirm={() => req.mutateAsync({ package: pkg, note: note.trim() || undefined, receipt: file }).then(() => { toast(L('أُرسل الطلب للمراجعة', 'Request sent for review')); setNote(''); setFile(null) }).catch(fail)} />
      </>}
      {s.requests.length > 0 && <div><div className="font-semibold mb-1">{L('طلباتي', 'My requests')}</div>
        <ul className="divide-y divide-line rounded-xl border border-line">{s.requests.map(r => <li key={r.id} className="px-3 py-2 flex flex-wrap items-center gap-2 text-[13px]">
          <span className="flex-1 min-w-0">{bi(r.label, lang)} — {amount(r.amount, r.currency)} · <span className="text-ink-3">{fmtDate(r.created_at, lang)}</span>
            {r.status === 'paid' && r.ends_at && <span className="text-ink-3"> · {L('حتى', 'until')} {fmtDate(r.ends_at, lang)}</span>}
            {r.status === 'rejected' && r.decision_note && <span className="block text-danger">{r.decision_note}</span>}</span>
          <Badge tone={PREMIUM_STATUS[r.status][1]}>{bi(PREMIUM_STATUS[r.status][0], lang)}</Badge></li>)}</ul></div>}
    </div>
  </Modal>
}

/** رمز QR للحساب البنكي: ملف المنصة المحمي (لأي حساب مسجّل) */
function QrImage({ id }: { id: number }) {
  return <img src={fileUrl(id, true)} alt="QR" className="size-36 rounded-lg border border-line bg-white p-1" />
}

/** السيرة الذاتية المولّدة من الحقول فقط (عربي/إنكليزي) — للطباعة أو الحفظ PDF */
function CvPrint({ p }: { p: TalentProfile }) {
  const L = useL(); const ui = useLang()
  const [lang, setLang] = useState<'ar' | 'en'>(ui)
  const t = (ar: string, en: string) => lang === 'en' ? en : ar
  const sec = (title: string, body: ReactNode, show: boolean) => show ? <section className="mt-5"><h2 className="text-[13px] font-bold tracking-wide text-brand border-b border-line pb-1 mb-2">{title}</h2>{body}</section> : null
  const period = (a: string | null, b: string | null, cur: boolean) => [a, cur ? t('حتى الآن', 'Present') : b].filter(Boolean).join(' – ')
  return <div className="space-y-4">
    <div className="flex flex-wrap items-center justify-between gap-2 print:hidden">
      <a href="/my/passport" className="text-[13px] text-brand inline-flex items-center gap-1"><ChevronRight size={14} className="ltr:rotate-180" />{L('ملفي المهني', 'My profile')}</a>
      <div className="flex gap-2"><Btn size="sm" kind={lang === 'ar' ? 'primary' : 'secondary'} onClick={() => setLang('ar')}>العربية</Btn><Btn size="sm" kind={lang === 'en' ? 'primary' : 'secondary'} onClick={() => setLang('en')}>English</Btn>
        <Btn size="sm" icon={<Printer size={14} />} onClick={() => window.print()}>{L('طباعة / حفظ PDF', 'Print / save PDF')}</Btn></div>
    </div>
    <article dir={lang === 'ar' ? 'rtl' : 'ltr'} className="cv-paper mx-auto bg-white text-[#111] rounded-xl border border-line shadow-sm p-8 md:p-10 max-w-[820px] text-[13px] leading-relaxed">
      <header className="flex items-start justify-between gap-4">
        <div><h1 className="text-[24px] font-black">{lang === 'en' && p.name_en ? p.name_en : p.name}</h1>
          <div className="text-[14px] text-[#444]">{lang === 'en' ? p.headline_en || p.headline : p.headline}</div>
          <div className="mt-1 text-[12px] text-[#555] flex flex-wrap gap-x-3">{p.email && <span className="ltr">{p.email}</span>}{p.phone && <span className="ltr">{p.phone}</span>}
            {p.governorate_name && <span>{bi(p.governorate_name, lang)}{p.city ? ` · ${p.city}` : ''}</span>}{p.linkedin && <span className="ltr">{p.linkedin}</span>}</div></div>
        <span className="text-[10px] font-bold tracking-[.25em] text-[#0f766e] ltr">UHR TALENT</span>
      </header>
      {sec(t('نبذة', 'Profile'), <p>{p.about}</p>, !!p.about)}
      {sec(t('التعليم', 'Education'), <ul className="space-y-1">{p.education.map((e, i) => <li key={i}><b>{bi(DEGREES[e.degree], lang)} — {e.major}</b>{t('، ', ', ')}{e.institution}{e.year ? ` · ${e.year}` : ''}{e.ongoing ? ` (${t('قيد الدراسة', 'in progress')})` : ''}{e.grade ? ` · ${e.grade}` : ''}{p.verified.some(b => b.index === i) && <span className="text-[#0f766e] font-semibold"> ✓ {t('موثّق من', 'verified by')} {bi(p.verified.find(b => b.index === i)!.institution, lang)}</span>}</li>)}</ul>, p.education.length > 0)}
      {sec(t('الخبرة والتدريب والتطوع', 'Experience, internships & volunteering'), <ul className="space-y-2">{p.experience.map((e, i) => <li key={i}><div><b>{e.role}</b> — {e.org} <span className="text-[#666]">({bi(EXP_TYPES[e.type], lang)}{period(e.from, e.to, e.current) ? ` · ${period(e.from, e.to, e.current)}` : ''})</span></div>{e.description && <div className="text-[#333]">{e.description}</div>}</li>)}</ul>, p.experience.length > 0)}
      {sec(t('المشاريع', 'Projects'), <ul className="space-y-1">{p.projects.map((x, i) => <li key={i}><b>{x.title}</b>{x.description ? ` — ${x.description}` : ''}{x.link && <span className="ltr text-[#0f766e]"> {x.link}</span>}</li>)}</ul>, p.projects.length > 0)}
      {sec(t('المهارات', 'Skills'), <div className="flex flex-wrap gap-1.5">{p.skills.map(s => <span key={s.name} className="px-2 py-0.5 rounded border border-[#ccc]">{s.name} · {bi(SKILL_LEVELS[s.level - 1], lang)}</span>)}</div>, p.skills.length > 0)}
      {sec(t('اللغات', 'Languages'), <div>{p.languages.map(x => `${x.lang} (${bi(LANG_LEVELS[x.level], lang)})`).join(' · ')}</div>, p.languages.length > 0)}
      {sec(t('الدورات', 'Courses'), <ul className="space-y-0.5">{p.courses.map((c, i) => <li key={i}>{c.title}{c.org ? ` — ${c.org}` : ''}{c.year ? ` · ${c.year}` : ''}</li>)}</ul>, p.courses.length > 0)}
      <footer className="mt-8 pt-2 border-t border-[#ddd] text-[10px] text-[#777] flex justify-between"><span>{t('أُنشئت من ملفي المهني على UHR TALENT', 'Generated from my UHR TALENT profile')}</span><span className="num">{fmtDate(p.updated_at, lang)}</span></footer>
    </article>
  </div>
}
