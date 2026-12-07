import { useEffect, useState } from 'react'
import { Award, BadgeCheck, Briefcase, CalendarRange, Medal, Check, GraduationCap, Handshake, Languages, Loader2, MapPin, Search, Sparkles, Star, X } from 'lucide-react'
import { useL, useLang, bi, fmtDate } from '../../../lib/store'
import { setQuery, useRoute } from '../../../lib/router'
import { ApiError } from '../../../lib/api'
import {
  CONTRACTS, DEGREES, EXP_TYPES, FEE_STATUS, INTRO_STATUS, LANG_LEVELS, SKILL_LEVELS, langName, skillName, tx,
  useCompanyIntros, useDiscover, useSendIntro, useShortlist, useTalentCard, useWithdrawIntro,
  type Contract, type DiscoverJob, type DiscoverPage, type IntroRow, type TalentCard,
} from '../../../lib/talent'
import { Badge, Btn, Drawer, Empty, Field, Modal, PageHead, Panel, Tabs, toast } from '../../../ui/kit'
import { ConfirmSend, DecisionDialog } from '../../../ui/decision'

const DEG_MIN = [{ v: '1', ar: 'معهد فأعلى', en: 'Diploma+' }, { v: '2', ar: 'إجازة فأعلى', en: "Bachelor's+" }, { v: '3', ar: 'ماجستير فأعلى', en: "Master's+" }]
const yrs = (m: number, L: (a: string, e: string) => string) => m < 12 ? L(`${m} شهر`, `${m} mo`) : L(`${Math.floor(m / 12)} سنة${m % 12 ? ` و${m % 12} شهر` : ''}`, `${Math.floor(m / 12)} yr${m % 12 ? ` ${m % 12} mo` : ''}`)

/** «اكتشاف المواهب» (UHR TALENT 29b): ملفات مجهولة الهوية، الملاءمة المفسّرة لوظيفة الجهة، القائمة المختصرة، وطلب التعارف بنطاق راتب */
export function TalentDiscover() {
  const L = useL(); const lang = useLang()
  const route = useRoute(); const qy = route.query
  const tab = qy.tab === 'intros' ? 'intros' : 'discover'
  const [q, setQ] = useState(qy.q ?? '')
  useEffect(() => { const t = window.setTimeout(() => { if ((qy.q ?? '') !== q) setQuery({ q: q || undefined }) }, 350); return () => window.clearTimeout(t) }, [q])   // eslint-disable-line react-hooks/exhaustive-deps
  const f = { q: qy.q, job: qy.job, governorate: qy.gov, degree: qy.degree, contract: qy.contract, shortlist: qy.shortlist, verified: qy.verified, window: qy.window }
  const { data, isLoading, error, refetch } = useDiscover(f)
  const [open, setOpen] = useState<number | null>(null)
  const [intro, setIntro] = useState<TalentCard | null>(null)
  const premium = data?.data.filter(c => c.premium) ?? []
  const rest = data?.data.filter(c => !c.premium) ?? []
  return <div className="max-w-[1250px] mx-auto space-y-4">
    <PageHead title={L('اكتشاف المواهب', 'Talent discovery')} sub={L('ملفات الباحثين عن عمل على UHR TALENT دون أسمائهم ووسائل تواصلهم. تنكشف الهوية فقط عند قبول طلب التعارف.', 'Job-seeker profiles on UHR TALENT without names or contacts. Identity is revealed only when your introduction is accepted.')}
      actions={data && <div className="text-[12px] text-ink-3 text-end leading-5" title={L('رسم التوظيف وفق اتفاقية جهتك — يُستحق عند توظيف مرشح عُرّفتم به خلال فترة الحماية، ويُلغى إن ترك العمل خلال فترة الضمان. لا رسوم على المرشح.', 'Hiring fee per your agreement — due when you hire an introduced candidate within the protection period; cancelled if they leave within the guarantee. Candidates are never charged.')}>
        {L('رسم التوظيف:', 'Hiring fee:')} <b>{data.agreement.fee_model === 'percent' ? L(`${data.agreement.fee_value}% من الراتب السنوي`, `${data.agreement.fee_value}% of annual salary`) : `${data.agreement.fee_value} ${data.agreement.currency}`}</b>{data.agreement.cap ? ` (${L('سقف', 'cap')} ${data.agreement.cap} ${data.agreement.currency})` : ''}<br />{L('المشاهدات اليوم', 'Views today')} <b className="num">{data.limits.views_used}/{data.limits.views}</b><br />{L('طلبات اليوم', 'Requests today')} <b className="num">{data.limits.intros_used}/{data.limits.intros}</b></div>} />
    <Tabs value={tab} onChange={v => setQuery({ tab: v === 'discover' ? undefined : v })} tabs={[{ v: 'discover', label: L('الملفات', 'Profiles') }, { v: 'intros', label: L('طلبات التعارف', 'Introductions'), count: data?.counts.open }]} />
    {tab === 'intros' ? <IntrosList /> : <>
      <div className="flex flex-wrap gap-2 items-center">
        <label className="relative flex-1 min-w-[220px]"><Search size={15} className="absolute top-1/2 -translate-y-1/2 start-3 text-ink-3" />
          <input className="field ps-9" value={q} onChange={e => setQ(e.target.value)} placeholder={L('مهارة، تخصص، مسمى… (مثال: Laravel)', 'Skill, major, role… (e.g. Laravel)')} /></label>
        <select className="field !w-auto max-w-[240px]" value={qy.job ?? ''} onChange={e => setQuery({ job: e.target.value || undefined })} aria-label={L('الملاءمة لوظيفة', 'Match against a job')}>
          <option value="">{L('— الملاءمة لوظيفة —', '— Match against a job —')}</option>{data?.jobs.map(j => <option key={j.id} value={j.id}>{bi(j.title, lang)}</option>)}</select>
        <select className="field !w-auto" value={qy.gov ?? ''} onChange={e => setQuery({ gov: e.target.value || undefined })}><option value="">{L('كل المحافظات', 'All governorates')}</option>{data?.governorates.map(g => <option key={g.code} value={g.code}>{bi(g, lang)}</option>)}</select>
        <select className="field !w-auto" value={qy.degree ?? ''} onChange={e => setQuery({ degree: e.target.value || undefined })}><option value="">{L('أي مؤهل', 'Any degree')}</option>{DEG_MIN.map(d => <option key={d.v} value={d.v}>{bi(d, lang)}</option>)}</select>
        <select className="field !w-auto" value={qy.contract ?? ''} onChange={e => setQuery({ contract: e.target.value || undefined })}><option value="">{L('أي نوع عمل', 'Any work type')}</option>{(Object.keys(CONTRACTS) as Contract[]).map(c => <option key={c} value={c}>{bi(CONTRACTS[c], lang)}</option>)}</select>
        <button onClick={() => setQuery({ verified: qy.verified ? undefined : '1' })} aria-pressed={!!qy.verified} className={`h-9 px-3 rounded-lg border text-[13px] font-semibold inline-flex items-center gap-1.5 ${qy.verified ? 'bg-brand-soft border-brand/40 text-brand-2' : 'border-line bg-surface hover:bg-sub'}`}>
          <BadgeCheck size={14} />{L('موثّق فقط', 'Verified only')}</button>
        <button onClick={() => setQuery({ shortlist: qy.shortlist ? undefined : '1' })} aria-pressed={!!qy.shortlist} className={`h-9 px-3 rounded-lg border text-[13px] font-semibold inline-flex items-center gap-1.5 ${qy.shortlist ? 'bg-brass-soft border-brass/40 text-brass' : 'border-line bg-surface hover:bg-sub'}`}>
          <Star size={14} />{L('القائمة المختصرة', 'Shortlist')} <span className="num">{data?.counts.shortlist ?? 0}</span></button>
      </div>
      {!!data?.windows.length && <div className="flex flex-wrap items-center gap-2 rounded-xl border border-brand/30 bg-brand-soft/30 px-3 py-2 text-[13px]">
        <CalendarRange size={15} className="text-brand" /><b>{L('نوافذ التوظيف:', 'Hiring windows:')}</b>
        {data.windows.map(w => <button key={w.id} onClick={() => setQuery({ window: qy.window === String(w.id) ? undefined : String(w.id) })} aria-pressed={qy.window === String(w.id)}
          className={`h-7 px-2.5 rounded-full border text-[12px] font-semibold ${qy.window === String(w.id) ? 'bg-brand text-on-brand border-brand' : 'bg-surface border-line hover:bg-sub'}`}>
          {w.title} · {bi(w.institution, lang)} <span className="num">({w.graduates})</span>{w.phase === 'upcoming' ? L(' — وصول مبكر', ' — early access') : ''}</button>)}</div>}
      {error && <Panel><Empty title={L('تعذّر التحميل', 'Could not load')} action={<Btn onClick={() => refetch()}>{L('إعادة المحاولة', 'Retry')}</Btn>}>{error.message}</Empty></Panel>}
      {isLoading && <div className="h-48 rounded-2xl border border-line bg-surface animate-pulse" />}
      {data && data.total === 0 && <Panel><Empty title={L('لا ملفات مطابقة', 'No matching profiles')}>{L('جرّب كلمات أو فلاتر أقل.', 'Try fewer words or filters.')}</Empty></Panel>}
      {data && data.total > 0 && <p className="text-[13px] text-ink-3">{L('عدد الملفات: ', 'Profiles: ')}<b className="num">{data.total}</b>{qy.job ? L(' — مرتّبة بالملاءمة للوظيفة المختارة.', ' — sorted by fit for the selected job.') : ''}</p>}
      {premium.length > 0 && <section><h2 className="text-[14px] font-bold mb-2 flex items-center gap-1.5"><Sparkles size={15} className="text-brass" />{L('ملفات مميّزة', 'Featured profiles')}
        <span className="text-[12px] font-normal text-ink-3">{L('— اشتراك معلن من أصحابها، لا يعني توثيقاً ولا يغيّر نسبة الملاءمة', '— a disclosed subscription; not verification and no effect on fit')}</span></h2>
        <Grid rows={premium} onOpen={setOpen} onIntro={data!.can.send ? setIntro : undefined} /></section>}
      {rest.length > 0 && <section>{premium.length > 0 && <h2 className="text-[14px] font-bold mb-2">{L('كل الملفات', 'All profiles')}</h2>}<Grid rows={rest} onOpen={setOpen} onIntro={data!.can.send ? setIntro : undefined} /></section>}
      {open && <CardDrawer id={open} job={qy.job} canSend={!!data?.can.send} onClose={() => setOpen(null)} onIntro={c => setIntro(c)} />}
      {intro && data && <IntroModal card={intro} page={data} job={qy.job} onClose={() => setIntro(null)} />}
    </>}
  </div>
}

function Grid({ rows, onOpen, onIntro }: { rows: TalentCard[]; onOpen: (id: number) => void; onIntro?: (c: TalentCard) => void }) {
  return <div className="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(290px,1fr))]">{rows.map(c => <Card key={c.id} c={c} onOpen={() => onOpen(c.id)} onIntro={onIntro ? () => onIntro(c) : undefined} />)}</div>
}

function Card({ c, onOpen, onIntro }: { c: TalentCard; onOpen: () => void; onIntro?: () => void }) {
  const L = useL(); const lang = useLang()
  const sl = useShortlist()
  const e = c.education[0]
  return <article className={`rounded-2xl border bg-surface p-4 flex flex-col gap-2 ${c.premium ? 'border-brass/50' : 'border-line'}`}>
    <div className="flex items-start gap-2">
      <div className="flex-1 min-w-0"><div className="flex flex-wrap items-center gap-1.5"><span className="font-bold ltr num text-[13px]">{c.alias}</span>
        {c.premium && <Badge tone="brass"><Sparkles size={11} className="inline -mt-0.5" /> {L('مميّز', 'Featured')}</Badge>}
        {c.verified.length > 0 && <Badge tone="brand"><BadgeCheck size={11} className="inline -mt-0.5" /> {L('موثّق من المعهد', 'Institute-verified')}</Badge>}
        {c.verified.some(v => v.honors) && <Badge tone="brass"><Award size={11} className="inline -mt-0.5" /> {L('من الأوائل', 'Honors')}</Badge>}
        {c.assessments.length > 0 && <Badge tone="info"><Medal size={11} className="inline -mt-0.5" /> {L('اجتاز تقييماً', 'Assessed')}</Badge>}</div>
        <div className="font-semibold text-[15px] truncate">{bi(c.headline, lang) || '—'}</div></div>
      {c.match && <span className={`shrink-0 rounded-lg px-2 py-1 text-[13px] font-black num ${c.match.score >= 70 ? 'bg-brand-soft text-brand' : c.match.score >= 45 ? 'bg-brass-soft text-brass' : 'bg-sub text-ink-3'}`} title={L('الملاءمة للوظيفة', 'Fit for the job')}>{c.match.score}%</span>}
      <button onClick={() => sl.mutate({ id: c.id, on: !c.shortlisted })} aria-pressed={c.shortlisted} aria-label={L('القائمة المختصرة', 'Shortlist')} className={`p-1.5 rounded-lg hover:bg-sub ${c.shortlisted ? 'text-brass' : 'text-ink-3'}`}><Star size={17} fill={c.shortlisted ? 'currentColor' : 'none'} /></button>
    </div>
    <div className="text-[13px] text-ink-2 space-y-1">
      {e && <div className="flex gap-1.5"><GraduationCap size={14} className="mt-0.5 shrink-0 text-ink-3" /><span className="min-w-0">{bi(DEGREES[e.degree], lang)} — {tx(e, 'major', lang)}{e.ongoing ? L(' (قيد الدراسة)', ' (in progress)') : ''}</span></div>}
      <div className="flex gap-1.5"><Briefcase size={14} className="mt-0.5 shrink-0 text-ink-3" /><span>{c.experience_months ? L('خبرة عمل ', 'Work experience ') + yrs(c.experience_months, L) : c.experience.length ? L('تدريب أو تطوع', 'Internship or volunteering') : L('خريج بلا خبرة بعد', 'Graduate, no experience yet')}</span></div>
      {c.governorate && <div className="flex gap-1.5"><MapPin size={14} className="mt-0.5 shrink-0 text-ink-3" /><span>{bi(c.governorate, lang)}{c.preferences.relocate ? L(' · مستعد للانتقال', ' · will relocate') : ''}</span></div>}
      {c.languages.length > 0 && <div className="flex gap-1.5"><Languages size={14} className="mt-0.5 shrink-0 text-ink-3" /><span className="truncate">{c.languages.map(l => `${langName(l, lang)} (${bi(LANG_LEVELS[l.level], lang)})`).join(' · ')}</span></div>}
    </div>
    <div className="flex flex-wrap gap-1">{c.skills.slice(0, 6).map(s => <span key={s.name} className="h-6 px-2 rounded-full bg-sub text-[11.5px] inline-flex items-center">{skillName(s, lang)}</span>)}{c.skills.length > 6 && <span className="text-[11.5px] text-ink-3 num">+{c.skills.length - 6}</span>}</div>
    <div className="mt-auto pt-2 flex gap-2"><Btn size="sm" className="flex-1" onClick={onOpen}>{L('التفاصيل', 'Details')}</Btn>
      {onIntro && <Btn size="sm" kind="primary" className="flex-1" icon={<Handshake size={14} />} onClick={onIntro}>{L('طلب تعارف', 'Introduce')}</Btn>}</div>
  </article>
}

function CardDrawer({ id, job, canSend, onClose, onIntro }: { id: number; job?: string; canSend: boolean; onClose: () => void; onIntro: (c: TalentCard) => void }) {
  const L = useL(); const lang = useLang()
  const { data: c, error } = useTalentCard(id, job)
  const sl = useShortlist()
  const [note, setNote] = useState<string | null>(null)
  return <Drawer open onClose={onClose} width={600}>
    <header className="flex items-center justify-between gap-3 px-5 h-14 border-b border-line-2"><h3 className="font-display font-bold text-[15px] ltr num">{c?.alias ?? '…'}</h3>
      <button className="p-1.5 rounded-lg hover:bg-sub" onClick={onClose} aria-label={L('إغلاق', 'Close')}><X size={18} /></button></header>
    {error ? <div className="p-5"><Empty title={error.message} /></div> : !c ? <div className="grid place-items-center py-16"><Loader2 className="animate-spin text-brand" /></div> :
    <div className="flex-1 overflow-y-auto p-5 space-y-4 text-[14px]">
      <div><div className="flex flex-wrap gap-1.5">{c.premium && <Badge tone="brass"><Sparkles size={11} className="inline -mt-0.5" /> {L('مميّز (اشتراك معلن)', 'Featured (disclosed subscription)')}</Badge>}
        <Badge tone="neutral">{L('اكتمال', 'Complete')} {c.completeness}%</Badge></div>
        <h4 className="text-[17px] font-bold mt-1.5">{bi(c.headline, lang) || '—'}</h4>
        <p className="text-[12px] text-ink-3">{L('الاسم والصورة والجوال والبريد وجهات العمل لا تظهر قبل قبول طلب التعارف.', 'Name, photo, phone, email and employers stay hidden until the introduction is accepted.')}</p></div>
      {c.match && <Panel title={<span>{L('الملاءمة للوظيفة', 'Fit for the job')} <b className="num">{c.match.score}%</b></span>}><ul className="space-y-1 text-[13px]">{c.match.reasons.map((r, i) => <li key={i} className="flex gap-1.5">
        {r.ok ? <Check size={14} className="text-brand mt-0.5 shrink-0" /> : <X size={14} className="text-ink-3 mt-0.5 shrink-0" />}<span>{lang === 'en' ? r.en : r.ar}</span></li>)}</ul>
        <p className="text-[11.5px] text-ink-3 mt-2">{L('استرشادية فقط — لا تدخل فيها الجنس أو العمر أو الجنسية أو الصورة، ولا تتأثر بالاشتراك المميّز.', 'Guidance only — gender, age, nationality and photo are not used, and featured status does not change it.')}</p></Panel>}
      <Sec t={L('التعليم', 'Education')}>{c.education.map((e, i) => <li key={i}>{bi(DEGREES[e.degree], lang)} — <b>{tx(e, 'major', lang)}</b>{L('، ', ', ')}{tx(e, 'institution', lang)}{e.year ? ` · ${e.year}` : ''}{e.verified && <span className="text-brand text-[12px] font-semibold"> <BadgeCheck size={12} className="inline" /> {L('موثّق من المعهد', 'Institute-verified')}</span>}</li>)}</Sec>
      <Sec t={L('الخبرة والتدريب والتطوع', 'Experience')}>{c.experience.map((e, i) => <li key={i}><b>{tx(e, 'role', lang)}</b> <span className="text-ink-3">({bi(EXP_TYPES[e.type], lang)} · {yrs(e.months, L)}{e.current ? L(' · حالياً', ' · current') : ''})</span>{e.description && <div className="text-ink-2">{tx(e, 'description', lang)}</div>}</li>)}</Sec>
      {c.assessments.length > 0 && <Sec t={L('تقييمات الكفاءة', 'Competency assessments')}>{c.assessments.map((a, i) => <li key={i}><Medal size={12} className="inline text-info" /> <b>{a.skill}</b> — <span className="num">{a.score}/100</span> · {bi(a.by, lang)} · {fmtDate(a.on, lang)}</li>)}</Sec>}
      <Sec t={L('المهارات', 'Skills')}><li className="flex flex-wrap gap-1.5 list-none">{c.skills.map(s => <span key={s.name} className="px-2 py-0.5 rounded-full bg-sub text-[12px]">{skillName(s, lang)} · {bi(SKILL_LEVELS[s.level - 1], lang)}</span>)}</li></Sec>
      <Sec t={L('اللغات', 'Languages')}><li>{c.languages.map(l => `${langName(l, lang)} (${bi(LANG_LEVELS[l.level], lang)})`).join(' · ') || '—'}</li></Sec>
      {!!c.courses?.length && <Sec t={L('الدورات', 'Courses')}>{c.courses.map((x, i) => <li key={i}>{tx(x, 'title', lang)}{x.org ? ` — ${x.org}` : ''}{x.year ? ` · ${x.year}` : ''}</li>)}</Sec>}
      {!!c.projects?.length && <Sec t={L('المشاريع', 'Projects')}>{c.projects.map((x, i) => <li key={i}><b>{tx(x, 'title', lang)}</b>{x.description ? ` — ${tx(x, 'description', lang)}` : ''}</li>)}</Sec>}
      <Sec t={L('يبحث عن', 'Looking for')}><li>{c.preferences.roles.join('، ') || '—'}</li><li>{c.preferences.contracts.map(k => bi(CONTRACTS[k], lang)).join(' · ')}</li>
        <li>{c.preferences.governorates.map(g => bi(g, lang)).join('، ')}{c.preferences.relocate ? L(' — مستعد للانتقال', ' — will relocate') : ''}</li>
        {c.preferences.available_from && <li>{L('متاح من', 'Available from')} {fmtDate(c.preferences.available_from, lang)}</li>}</Sec>
      <Panel title={L('ملاحظة جهتك (خاصة)', 'Your private note')}><div className="flex gap-2"><input className="field flex-1" maxLength={1000} value={note ?? c.note ?? ''} onChange={e => setNote(e.target.value)} />
        <Btn size="sm" disabled={sl.isPending} icon={<Star size={14} />} onClick={() => sl.mutateAsync({ id: c.id, on: true, note: (note ?? c.note ?? '').trim() || undefined }).then(() => { setNote(null); toast(L('حُفظ في القائمة المختصرة', 'Saved to the shortlist')) })}>{L('حفظ', 'Save')}</Btn></div>
        {c.shortlisted && <button className="mt-2 text-[12px] text-danger underline" onClick={() => sl.mutate({ id: c.id, on: false })}>{L('إزالة من القائمة المختصرة', 'Remove from shortlist')}</button>}</Panel>
      {!!c.intros?.length && <Panel title={L('طلبات جهتك لهذا الملف', 'Your requests for this profile')}><ul className="space-y-1 text-[13px]">{c.intros.map(i => <li key={i.id} className="flex flex-wrap gap-2 items-center"><span className="ltr num">{i.ref}</span><span>{i.job ? bi(i.job.title, lang) : ''}</span><Badge tone={INTRO_STATUS[i.status][1]}>{bi(INTRO_STATUS[i.status][0], lang)}</Badge></li>)}</ul></Panel>}
      {canSend && <Btn kind="primary" className="w-full" icon={<Handshake size={15} />} onClick={() => onIntro(c)}>{L('طلب تعارف', 'Send an introduction')}</Btn>}
    </div>}
  </Drawer>
}

function Sec({ t, children }: { t: string; children: React.ReactNode }) {
  return <section><h5 className="text-[12px] font-bold text-brand mb-1">{t}</h5><ul className="space-y-1">{children}</ul></section>
}

/** طلب التعارف: وظيفة مفتوحة لدى الجهة + نطاق راتب إلزامي + رسالة، بتأكيد ثانٍ */
function IntroModal({ card, page, job, onClose }: { card: TalentCard; page: DiscoverPage; job?: string; onClose: () => void }) {
  const L = useL(); const lang = useLang()
  const send = useSendIntro()
  const pick = (id?: string): DiscoverJob | undefined => page.jobs.find(j => String(j.id) === id) ?? page.jobs[0]
  const j0 = pick(job)
  const [v, setV] = useState({ job_id: j0 ? String(j0.id) : '', contract: card.preferences.contracts[0] ?? 'full_time', salary_min: j0?.salary_min ? String(j0.salary_min) : '', salary_max: j0?.salary_max ? String(j0.salary_max) : '',
    currency: j0?.currency || 'USD', start_on: '', message: '' })
  const err = send.error instanceof ApiError ? send.error : null
  const min = Number(v.salary_min), max = Number(v.salary_max), ratio = page.limits.salary_ratio
  const wide = ratio > 0 && min > 0 && max > min * ratio
  const ok = v.job_id && min > 0 && max >= min && !wide && v.message.trim().length >= 20
  const setJob = (id: string) => { const j = pick(id); setV({ ...v, job_id: id, salary_min: j?.salary_min ? String(j.salary_min) : v.salary_min, salary_max: j?.salary_max ? String(j.salary_max) : v.salary_max, currency: j?.currency || v.currency }) }
  return <Modal open onClose={onClose} width={600} title={<span className="inline-flex items-center gap-2"><Handshake size={18} className="text-brand" />{L('طلب تعارف', 'Introduction request')} <span className="ltr num text-ink-3 text-[13px]">{card.alias}</span></span>}>
    {page.jobs.length === 0 ? <Empty title={L('لا وظائف مفتوحة لدى جهتك', 'Your organisation has no open positions')}>{L('أنشئ وظيفة من «الوظائف الشاغرة» أولاً — طلب التعارف يكون لوظيفة محددة.', 'Create a position under «Job openings» first — an introduction is for a specific position.')}</Empty> :
    <div className="space-y-3">
      <div className="grid sm:grid-cols-2 gap-3">
        <Field req label={L('الوظيفة', 'Position')} error={err?.field('job_id')}><select className="field" value={v.job_id} onChange={e => setJob(e.target.value)}>{page.jobs.map(j => <option key={j.id} value={j.id}>{bi(j.title, lang)}</option>)}</select></Field>
        <Field req label={L('نوع العمل', 'Work type')}><select className="field" value={v.contract} onChange={e => setV({ ...v, contract: e.target.value as Contract })}>{(Object.keys(CONTRACTS) as Contract[]).map(c => <option key={c} value={c}>{bi(CONTRACTS[c], lang)}</option>)}</select></Field>
        <Field req label={L('الراتب الشهري من', 'Monthly salary from')} error={err?.field('salary_min')}><input type="number" min={0} className="field num" value={v.salary_min} onChange={e => setV({ ...v, salary_min: e.target.value })} /></Field>
        <div className="grid grid-cols-[1fr_90px] gap-2"><Field req label={L('إلى', 'To')} error={err?.field('salary_max') ?? (wide ? L(`لا يتجاوز ${ratio}× الحد الأدنى`, `Up to ${ratio}× the minimum`) : undefined)}><input type="number" min={0} className="field num" value={v.salary_max} onChange={e => setV({ ...v, salary_max: e.target.value })} /></Field>
          <Field req label={L('العملة', 'Currency')}><input className="field ltr text-start uppercase" maxLength={3} value={v.currency} onChange={e => setV({ ...v, currency: e.target.value.toUpperCase() })} /></Field></div>
        <Field label={L('تاريخ البدء المتوقع', 'Expected start')}><input type="date" className="field" value={v.start_on} onChange={e => setV({ ...v, start_on: e.target.value })} /></Field>
      </div>
      <Field req label={L('رسالتك لصاحب الملف', 'Your message')} hint={L('اذكر طبيعة الدور ولماذا يناسبه (20 حرفاً على الأقل). لا تطلب بيانات تواصل — تظهر تلقائياً عند القبول.', 'Describe the role and why it fits (20+ characters). Do not ask for contacts — they appear on acceptance.')} error={err?.field('message')}>
        <textarea className="field" rows={4} maxLength={2000} value={v.message} onChange={e => setV({ ...v, message: e.target.value })} /></Field>
      <p className="text-[12px] text-ink-3">{L(`نطاق الراتب يظهر لصاحب الملف. أمامه ${page.limits.expire_days} أيام للرد، وإذا اعتذر لا يمكن إعادة الطلب قبل مدة المنع.`, `The salary range is shown to the person. They have ${page.limits.expire_days} days to reply; after a decline you cannot ask again until the waiting period ends.`)}</p>
      {err && !err.field('salary_max') && !err.field('salary_min') && !err.field('message') && !err.field('job_id') && <div role="alert" className="text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.message}</div>}
      <ConfirmSend block label={L('إرسال طلب التعارف', 'Send the introduction')} disabled={!ok} busy={send.isPending}
        summary={<>{L('نطاق', 'Range')} <span className="num ltr">{v.salary_min}–{v.salary_max} {v.currency}</span>.</>}
        onConfirm={() => send.mutateAsync({ profile_id: card.id, job_id: Number(v.job_id), contract: v.contract, salary_min: min, salary_max: max, currency: v.currency, start_on: v.start_on || undefined, message: v.message.trim() })
          .then(() => { toast(L('أُرسل طلب التعارف', 'Introduction sent')); onClose() }).catch(() => null)} />
    </div>}
  </Modal>
}

function IntrosList() {
  const L = useL(); const lang = useLang()
  const [st, setSt] = useState('all')
  const { data, isLoading } = useCompanyIntros(st)
  const wd = useWithdrawIntro()
  const [w, setW] = useState<IntroRow | null>(null)
  const code = (k: string | null) => k === 'blocked' ? L('حظر جهتكم', 'Blocked your organisation') : bi(data?.decline_codes.find(x => x.key === k), lang)
  return <div className="space-y-3">
    <select className="field !w-auto" value={st} onChange={e => setSt(e.target.value)}>{[['all', L('الكل', 'All')], ['open', L('بانتظار الرد', 'Awaiting reply')], ['accepted', L('مقبولة', 'Accepted')], ['closed', L('مغلقة', 'Closed')]].map(([k, t]) => <option key={k} value={k}>{t}</option>)}</select>
    {isLoading && <div className="h-32 rounded-2xl border border-line bg-surface animate-pulse" />}
    {data?.data.length === 0 && <Panel><Empty title={L('لا طلبات بعد', 'No requests yet')}>{L('أرسل طلب تعارف من بطاقة أي ملف.', 'Send an introduction from any profile card.')}</Empty></Panel>}
    <div className="grid gap-2">{data?.data.map(i => <article key={i.id} className="rounded-xl border border-line bg-surface p-3 flex flex-wrap items-center gap-3">
      <div className="flex-1 min-w-[220px]"><div className="flex flex-wrap items-center gap-2"><span className="font-semibold">{i.name ?? <span className="ltr num">{i.alias}</span>}</span>
        <Badge tone={INTRO_STATUS[i.status][1]} dot>{bi(INTRO_STATUS[i.status][0], lang)}</Badge><span className="ltr num text-[12px] text-ink-3">{i.ref}</span></div>
        <div className="text-[13px] text-ink-2">{i.job ? bi(i.job.title, lang) : ''} · <span className="num ltr">{i.salary_min}–{i.salary_max} {i.currency}</span> · {fmtDate(i.created_at, lang)}{i.sender ? ` · ${i.sender}` : ''}</div>
        {i.status === 'declined' && <div className="text-[12px] text-danger">{code(i.decline_code)}{i.decline_note ? ` — ${i.decline_note}` : ''}</div>}
        {['sent', 'viewed'].includes(i.status) && <div className="text-[12px] text-ink-3">{L('ينتهي في', 'Expires')} {fmtDate(i.expires_at, lang)}</div>}
        {i.placement && <div className="text-[12px] text-ink-2">{L('توظيف مسجّل — المباشرة', 'Hire recorded — start')} {fmtDate(i.placement.start_date, lang)}{i.placement.fee ? <> · {L('رسم التوظيف', 'Hiring fee')} <span className="num ltr">{i.placement.fee.amount ?? '—'} {i.placement.fee.currency}</span> <Badge tone={FEE_STATUS[i.placement.fee.status][1]}>{bi(FEE_STATUS[i.placement.fee.status][0], lang)}</Badge></> : <> · {L('خارج فترة الحماية — بلا رسم', 'Outside protection — no fee')}</>}</div>}</div>
      {i.status === 'accepted' && i.candidate_id && <a href={`/hr/candidates/${i.candidate_id}`} className="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg bg-brand text-on-brand text-[13px] font-semibold"><BadgeCheck size={15} />{L('ملف المتقدم', 'Applicant file')}</a>}
      {['sent', 'viewed'].includes(i.status) && <Btn size="sm" kind="ghost" onClick={() => setW(i)}>{L('سحب الطلب', 'Withdraw')}</Btn>}
    </article>)}</div>
    <DecisionDialog open={!!w} onClose={() => setW(null)} tone="danger" title={L('سحب طلب التعارف', 'Withdraw the introduction')} subject={w?.ref} confirmLabel={L('تأكيد السحب', 'Confirm')}
      onConfirm={() => wd.mutateAsync(w!.id).then(() => toast(L('سُحب الطلب', 'Request withdrawn')))} />
    <p className="text-[12px] text-ink-3">{L('كل طلب يُقيَّد في سجل تعارف ثابت لدى المنصة.', 'Every request is recorded in the platform’s tamper-evident introduction log.')}</p>
  </div>
}
