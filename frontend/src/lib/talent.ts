import { useMutation, useQuery } from '@tanstack/react-query'
import { api } from './api'
import { getPrefs } from './store'
import { queryClient, setMe, type SessionUser } from './session'
import type { Bi } from './types'

// UHR TALENT (29a): «جواز الموهبة» لصاحبه + «الظهور المميّز» بدفع يدوي + لوحة المنصة

export type Degree = 'secondary' | 'diploma' | 'bachelor' | 'master' | 'phd' | 'other'
export type ExpType = 'work' | 'intern' | 'volunteer'
export type LangLevel = 'basic' | 'good' | 'fluent' | 'native'
export type Contract = 'full_time' | 'part_time' | 'seasonal' | 'internship' | 'remote'
// الحقول *_en اختيارية: تُستعمل في السيرة الإنكليزية وبطاقة الجهة الإنكليزية، وإن غابت يظهر النص العربي
export interface Education { degree: Degree; institution: string; institution_en?: string | null; major: string; major_en?: string | null; year: number | null; grade: string | null; ongoing: boolean }
export interface Experience { type: ExpType; org: string; org_en?: string | null; role: string; role_en?: string | null; from: string | null; to: string | null; current: boolean; description: string | null; description_en?: string | null; cert_file_id?: number | null; cert_name?: string | null }
export interface Skill { name: string; name_en?: string | null; level: number }
export interface Language { code?: string | null; lang: string; lang_en?: string | null; level: LangLevel }
export interface Course { title: string; title_en?: string | null; org: string | null; year: number | null; cert_file_id?: number | null; cert_name?: string | null }
export interface Project { title: string; title_en?: string | null; description: string | null; description_en?: string | null; link: string | null }
/** بند من نسبة الاكتمال: النقاط المحتسبة من أصل الحد، وما ينقص، والخطوة التي يُكمل منها */
export interface CompletenessPart { key: string; step: number; label: Bi; points: number; max: number; done: boolean; hint: Bi | null; missing: Bi[] }
export interface LangOpt { code: string; ar: string; en: string }
/** نص العنصر بلغة العرض: الإنكليزية إن وُجدت، وإلا الأصل */
export const tx = <T extends object>(x: T, k: keyof T & string, lang: 'ar' | 'en'): string => {
  const o = x as Record<string, unknown>
  return String((lang === 'en' && o[`${k}_en`]) || o[k] || '')
}
export const langName = (l: Language, lang: 'ar' | 'en', opts?: LangOpt[]): string => {
  // لغة بلا رمز (نص حر قديم): تُطابق بالاسم العربي أو الإنكليزي
  const o = l.code ? opts?.find(x => x.code === l.code) : opts?.find(x => x.ar === l.lang?.trim() || x.en.toLowerCase() === l.lang?.trim().toLowerCase())
  return o ? o[lang] : lang === 'en' && l.lang_en ? l.lang_en : l.lang
}
export const skillName = (s: Skill, lang: 'ar' | 'en') => lang === 'en' ? s.name_en || s.name : s.name
export interface Preferences { roles: string[]; governorates: string[]; relocate: boolean; contracts: Contract[]; salary: number | null; currency: string; available_from: string | null }
export interface Consent { at: string; version: string }
export interface TalentProfile {
  id: number; status: 'draft' | 'published' | 'paused'; step: number; completeness: number; completeness_parts: CompletenessPart[]; publish_min: number
  en: { status: 'pending' | 'running' | 'done' | 'failed' | null; at: string | null; auto: string[]; missing: number }
  name: string; first_name: string; family_name: string | null; name_en: string | null; headline: string | null; headline_en: string | null; about: string | null; about_en: string | null; phone: string | null; dob: string | null
  governorate: string | null; governorate_name: Bi | null; city: string | null; linkedin: string | null; email: string
  education: Education[]; experience: Experience[]; skills: Skill[]; languages: Language[]; courses: Course[]; projects: Project[]; preferences: Preferences
  consents: { profile: Consent | null; showcase: Consent | null; marketing: Consent | null }
  photo_file_id: number | null; cv_file_id: number | null; published_at: string | null; premium: { active: boolean; until: string | null }; updated_at: string
  verified: VBadge[]; verifications: MyVerification[]; assessments: V3[]
}
export interface Package { key: string; ar: string; en: string; days: number; amount: number; currency: string }
export interface Bank { name: string; holder: string; account: string; iban: string; note_ar: string; note_en: string }
export type PremiumStatus = 'pending' | 'paid' | 'rejected' | 'cancelled'
export interface PremiumRequest {
  id: number; package: string; label: Bi; days: number; amount: number; currency: string; status: PremiumStatus; receipt_file_id: number | null; note: string | null
  paid_amount: number | null; reference: string | null; paid_on: string | null; starts_at: string | null; ends_at: string | null; decision_note: string | null; decided_at: string | null; created_at: string
  profile?: { id: number; name: string; name_en: string | null; email: string; phone: string | null; completeness: number; status: string; premium_until: string | null } | null
  decider?: string | null
}
export interface PremiumState { ready: boolean; packages: Package[]; remind_days: number; bank: Bank | null; qr: number | null; active: boolean; until: string | null; requests: PremiumRequest[] }
export interface Gov { code: string; ar: string; en: string }
export interface TalentPage {
  data: TalentProfile | null; premium: PremiumState | null
  options: { governorates: Gov[]; skills: Bi[]; languages: LangOpt[]; majors: Bi[]; degrees: Degree[]; contracts: Contract[]; currencies: string[]; min_age: number; publish_min: number; delete_reasons: { key: string; ar: string; en: string }[] }
  account: { name: string; name_en: string | null; email: string }
}

export const DEGREES: Record<Degree, Bi> = { secondary: { ar: 'ثانوية', en: 'Secondary' }, diploma: { ar: 'معهد / دبلوم', en: 'Institute diploma' }, bachelor: { ar: 'إجازة جامعية', en: "Bachelor's" },
  master: { ar: 'ماجستير', en: "Master's" }, phd: { ar: 'دكتوراه', en: 'PhD' }, other: { ar: 'أخرى', en: 'Other' } }
export const EXP_TYPES: Record<ExpType, Bi> = { work: { ar: 'عمل', en: 'Work' }, intern: { ar: 'تدريب عملي', en: 'Internship' }, volunteer: { ar: 'تطوع', en: 'Volunteering' } }
export const LANG_LEVELS: Record<LangLevel, Bi> = { basic: { ar: 'مبتدئ', en: 'Basic' }, good: { ar: 'جيد', en: 'Good' }, fluent: { ar: 'طليق', en: 'Fluent' }, native: { ar: 'اللغة الأم', en: 'Native' } }
export const SKILL_LEVELS: Bi[] = [{ ar: 'أساسي', en: 'Basic' }, { ar: 'متوسط', en: 'Intermediate' }, { ar: 'متقدم', en: 'Advanced' }]
export const CONTRACTS: Record<Contract, Bi> = { full_time: { ar: 'دوام كامل', en: 'Full time' }, part_time: { ar: 'دوام جزئي', en: 'Part time' }, seasonal: { ar: 'موسمي', en: 'Seasonal' },
  internship: { ar: 'تدريب', en: 'Internship' }, remote: { ar: 'عن بُعد', en: 'Remote' } }
export const PREMIUM_STATUS: Record<PremiumStatus, [Bi, 'brass' | 'brand' | 'danger' | 'neutral']> = {
  pending: [{ ar: 'قيد المراجعة', en: 'Under review' }, 'brass'], paid: [{ ar: 'مثبَّت', en: 'Confirmed' }, 'brand'],
  rejected: [{ ar: 'لم يُثبَّت', en: 'Not confirmed' }, 'danger'], cancelled: [{ ar: 'ملغى', en: 'Cancelled' }, 'neutral'] }

/** خطوات المعالج التسع: القسم المحفوظ لكل خطوة (التاسعة = المراجعة والموافقات) */
export const STEPS: { key: string; label: Bi }[] = [
  { key: 'personal', label: { ar: 'البيانات الشخصية', en: 'Personal' } }, { key: 'education', label: { ar: 'التعليم', en: 'Education' } },
  { key: 'experience', label: { ar: 'الخبرة والتدريب والتطوع', en: 'Experience' } }, { key: 'skills', label: { ar: 'المهارات', en: 'Skills' } },
  { key: 'languages', label: { ar: 'اللغات', en: 'Languages' } }, { key: 'courses', label: { ar: 'الدورات', en: 'Courses' } },
  { key: 'projects', label: { ar: 'المشاريع', en: 'Projects' } }, { key: 'preferences', label: { ar: 'تطلعاتي', en: 'Preferences' } },
  { key: 'review', label: { ar: 'المراجعة والنشر', en: 'Review & publish' } },
]

export const useTalentLanding = () => useQuery({ queryKey: ['public', 'talent'], queryFn: () => api<{ data: { enabled: boolean; min_age: number; stats: { published: number; governorates: number }; premium: boolean; employers: boolean; sectors: string[]; governorates: Gov[] } }>('/public/talent').then(r => r.data) })
export const useTalentRegister = () => useMutation({
  mutationFn: (v: { name: string; family_name: string; name_en?: string; email: string; password: string; password_confirmation: string; agree: boolean; adult: boolean; after?: string }) =>
    api<{ user?: SessionUser; verify?: boolean; email?: string; hours?: number }>('/public/talent/register', { json: v }),
  onSuccess: r => { if (r.user) setMe({ user: r.user }) },
})
/** تأكيد البريد من الرابط المرسل — يسجّل الدخول ويعيد مسار العودة */
export const useTalentVerify = () => useMutation({
  mutationFn: (token: string) => api<{ user: SessionUser; after: string }>('/public/talent/verify', { json: { token } }),
  onSuccess: r => setMe({ user: r.user }),
})
export const useResendVerify = () => useMutation({ mutationFn: (email: string) => api<{ ok: boolean; message: string }>('/public/talent/verify/resend', { json: { email } }) })

const KEY = ['talent', 'me']
const set = (r: TalentPage) => queryClient.setQueryData(KEY, r)
export const useTalent = () => useQuery({ queryKey: KEY, queryFn: () => api<TalentPage>('/me/talent'),
  // أثناء الترجمة التلقائية في الخلفية: تحديث كل 4 ثوانٍ حتى تنتهي
  refetchInterval: q => { const s = q.state.data?.data?.en?.status; return s === 'pending' || s === 'running' ? 4000 : false } })
export const useTalentTranslate = () => useMutation({ mutationFn: () => api<TalentPage>('/me/talent/translate', { method: 'POST' }), onSuccess: set })
export const useTalentStart = () => useMutation({ mutationFn: () => api<TalentPage>('/me/talent/start', { json: { agree: true, adult: true } }), onSuccess: set })
export const useTalentSave = () => useMutation({ mutationFn: (v: { section: string; step?: number; data: unknown }) => api<TalentPage>('/me/talent', { method: 'PUT', json: v }), onSuccess: set })
export const useTalentStep = () => useMutation({ mutationFn: (step: number) => api('/me/talent/step', { method: 'PUT', json: { step } }) })
export const useTalentConsents = () => useMutation({ mutationFn: (v: { showcase: boolean; marketing: boolean }) => api<TalentPage>('/me/talent/consents', { json: v }), onSuccess: set })
export const useTalentPublish = () => useMutation({ mutationFn: (publish: boolean) => api<TalentPage>('/me/talent/publish', { json: { publish } }), onSuccess: set })
const upload = (path: string, field: string, f: File | null) => { const b = new FormData(); if (f) b.append(field, f); return api<TalentPage>(path, { method: 'POST', body: b }) }
export const useTalentPhoto = () => useMutation({ mutationFn: (f: File | null) => upload('/me/talent/photo', 'photo', f), onSuccess: set })
export const useTalentCv = () => useMutation({ mutationFn: (f: File | null) => upload('/me/talent/cv', 'cv', f), onSuccess: set })
/** شهادة خبرة: يُرفع الملف ثم يُربط بالبند عند حفظ القسم */
export const useTalentCert = () => useMutation({ mutationFn: (f: File) => { const b = new FormData(); b.append('file', f); return api<{ data: { id: number; name: string } }>('/me/talent/certificates', { method: 'POST', body: b }).then(r => r.data) } })
export const useTalentDelete = () => useMutation({ mutationFn: (v: { password: string; reason: string; note?: string }) => api('/me/talent', { method: 'DELETE', json: v }), onSuccess: () => queryClient.invalidateQueries({ queryKey: KEY }) })
export const usePremiumRequest = () => useMutation({
  mutationFn: (v: { package: string; note?: string; receipt?: File | null }) => { const b = new FormData(); b.append('package', v.package); if (v.note) b.append('note', v.note); if (v.receipt) b.append('receipt', v.receipt); return api<TalentPage>('/me/talent/premium', { method: 'POST', body: b }) },
  onSuccess: set,
})
export const usePremiumReceipt = () => useMutation({ mutationFn: (v: { id: number; receipt: File }) => { const b = new FormData(); b.append('receipt', v.receipt); return api<TalentPage>(`/me/talent/premium/${v.id}/receipt`, { method: 'POST', body: b }) }, onSuccess: set })
export const usePremiumCancel = () => useMutation({ mutationFn: (id: number) => api<TalentPage>(`/me/talent/premium/${id}/cancel`, { json: {} }), onSuccess: set })
/** «تصدير بياناتي»: ملف Excel بورقة لكل قسم من الملف المهني */
export async function exportTalent() {
  const r = await fetch('/api/me/talent/export', { credentials: 'same-origin', headers: { Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Accept-Language': getPrefs().lang } })
  if (!r.ok) throw new Error(String(r.status))
  const blob = await r.blob(); const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'UHR-my-profile.xlsx'; a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 1000)
}

// لوحة المنصة
export interface TalentRow { id: number; name: string; name_en: string | null; email: string; headline: string | null; governorate: string | null; status: string; completeness: number; premium: boolean; premium_until: string | null; updated_at: string }
export interface TalentAdmin { requests: PremiumRequest[]; profiles: TalentRow[]; counts: { pending: number; profiles: number; published: number; premium: number; paid_month: Record<string, number> }; governorates: Gov[]
  deletions: { total: number; reasons: { key: string; ar: string; en: string; count: number }[]; notes: { reason: string | null; note: string; at: string }[] } }
export interface TalentCfg { enabled: boolean; min_age: number; consent_version: string; publish_min: number; skills: Bi[]; delete_reasons: { key: string; ar: string; en: string }[]; intro: { expire_days: number; remind_hours: number; block_days: number; salary_ratio: number; daily_views: number; daily_intros: number; open_registration: boolean; block_contacts: boolean }; verify: { required: boolean; hours: number; purge_days: number }; match: { skills: number; role: number; degree: number; place: number; languages: number }; reports: { k_min: number }; commission: { fee_model: 'percent' | 'fixed'; fee_value: number; cap: number; currency: string; protection_days: number; guarantee_days: number; payment_days: number }; premium: { enabled: boolean; remind_days: number; packages: Package[]; bank: Bank; qr_file_id: number | null } }
const pRefresh = () => queryClient.invalidateQueries({ queryKey: ['platform', 'talent'] })
export const useTalentAdmin = (status: string, q: string) => useQuery({ queryKey: ['platform', 'talent', status, q], placeholderData: p => p,
  queryFn: () => api<{ data: TalentAdmin }>(`/platform/talent?status=${status}&q=${encodeURIComponent(q)}`).then(r => r.data) })
export const usePremiumDecide = () => useMutation({ mutationFn: (v: { id: number; decision: 'paid' | 'rejected'; paid_amount?: number; reference?: string; paid_on?: string; days?: number; note?: string }) =>
  api(`/platform/talent/premium/${v.id}`, { json: v }), onSuccess: pRefresh })
export const usePremiumRevoke = () => useMutation({ mutationFn: (v: { id: number; reason: string }) => api(`/platform/talent/profiles/${v.id}/revoke`, { json: { reason: v.reason } }), onSuccess: pRefresh })
export const useTalentCfg = () => useQuery({ queryKey: ['platform', 'talent', 'settings'], queryFn: () => api<{ data: TalentCfg; defaults: TalentCfg; ready: boolean }>('/platform/talent/settings') })
export const useSaveTalentCfg = () => useMutation({ mutationFn: (v: TalentCfg) => api('/platform/talent/settings', { method: 'PUT', json: v }), onSuccess: pRefresh })
export const useTalentQr = () => useMutation({ mutationFn: (f: File | null) => { const b = new FormData(); if (f) b.append('qr', f); return api('/platform/talent/settings/qr', { method: 'POST', body: b }) }, onSuccess: pRefresh })

// ─── 29b: اكتشاف المواهب (الجهة) وطلبات التعارف (الطرفان) وتسجيل الجهات ───
export interface MatchInfo { score: number; reasons: { ok: boolean; ar: string; en: string }[] }
export interface TalentCard {
  id: number; alias: string; headline: Bi; governorate: Gov | null
  education: { degree: Degree; major: string; major_en?: string | null; institution: string; institution_en?: string | null; year: number | null; ongoing: boolean; verified: boolean }[]
  experience: { type: ExpType; role: string; role_en?: string | null; months: number; current: boolean; description?: string | null; description_en?: string | null }[]; experience_months: number
  skills: Skill[]; languages: Language[]; preferences: { roles: string[]; contracts: Contract[]; governorates: Gov[]; relocate: boolean; available_from: string | null }
  completeness: number; premium: boolean; updated_at: string; assessments: V3[]; verified: { index: number; level: string; institution: Bi; honors: boolean }[]; shortlisted: boolean; note: string | null; match?: MatchInfo | null
  courses?: Course[]; projects?: { title: string; title_en?: string | null; description: string | null; description_en?: string | null }[]; intros?: IntroRow[]
}
export type IntroStatus = 'sent' | 'viewed' | 'accepted' | 'declined' | 'expired' | 'withdrawn'
export interface CompanyCardLite { slug: string; name: Bi; short: Bi; brand_latin: string | null; logo: string | null; brand_color?: string | null }
export interface IntroRow {
  id: number; ref: string; status: IntroStatus; contract: Contract; salary_min: number; salary_max: number; currency: string; governorate: Bi | null
  start_on: string | null; message: string; expires_at: string; viewed_at: string | null; responded_at: string | null; decline_code: string | null; created_at: string
  job: { id: number; code: string; title: Bi } | null
  alias?: string; headline?: Bi; profile_id?: number | null; candidate_id?: number | null; name?: string | null; decline_note?: string | null; sender?: string | null
  company?: (CompanyCardLite & { id: number }) | null
  placement?: Placement | null
}
export interface DiscoverJob { id: number; code: string; title: Bi; salary_min: number; salary_max: number; currency: string }
export interface DiscoverPage {
  data: TalentCard[]; total: number; jobs: DiscoverJob[]; governorates: Gov[]
  limits: { views: number; views_used: number; intros: number; intros_used: number; salary_ratio: number; expire_days: number }
  counts: { shortlist: number; open: number; accepted: number }; can: { send: boolean }; agreement: Agreement; windows: TWindow[]
}
export const INTRO_STATUS: Record<IntroStatus, [Bi, 'brass' | 'brand' | 'danger' | 'neutral' | 'info']> = {
  sent: [{ ar: 'أُرسل', en: 'Sent' }, 'info'], viewed: [{ ar: 'شوهد — بانتظار الرد', en: 'Seen — awaiting reply' }, 'brass'], accepted: [{ ar: 'مقبول', en: 'Accepted' }, 'brand'],
  declined: [{ ar: 'اعتذر', en: 'Declined' }, 'danger'], expired: [{ ar: 'انتهت المهلة', en: 'Expired' }, 'neutral'], withdrawn: [{ ar: 'مسحوب', en: 'Withdrawn' }, 'neutral'] }

export type DiscoverFilters = { q?: string; job?: string; governorate?: string; degree?: string; contract?: string; language?: string; shortlist?: string; verified?: string; window?: string }
const qs = (f: Record<string, string | undefined>) => new URLSearchParams(Object.entries(f).filter(([, v]) => v !== undefined && v !== '') as [string, string][]).toString()
export const useDiscover = (f: DiscoverFilters) => useQuery({ queryKey: ['talent', 'discover', f], placeholderData: p => p, queryFn: () => api<DiscoverPage>(`/hr/talent?${qs(f)}`) })
export const useTalentCard = (id: number | null, job?: string) => useQuery({ queryKey: ['talent', 'card', id, job], enabled: !!id, retry: false,
  queryFn: () => api<{ data: TalentCard }>(`/hr/talent/${id}${job ? `?job=${job}` : ''}`).then(r => r.data) })
const dRefresh = () => queryClient.invalidateQueries({ queryKey: ['talent'] })
export const useShortlist = () => useMutation({ mutationFn: (v: { id: number; on: boolean; note?: string }) => api(`/hr/talent/${v.id}/shortlist`, { json: v }), onSuccess: dRefresh })
export const useCompanyIntros = (status: string) => useQuery({ queryKey: ['talent', 'intros', status], queryFn: () => api<{ data: IntroRow[]; decline_codes: (Bi & { key: string })[] }>(`/hr/talent/intros?status=${status}`) })
export const useSendIntro = () => useMutation({ mutationFn: (v: { profile_id: number; job_id: number; contract: string; salary_min: number; salary_max: number; currency: string; start_on?: string; message: string }) =>
  api<{ data: IntroRow }>('/hr/talent/intros', { json: v }), onSuccess: dRefresh })
export const useWithdrawIntro = () => useMutation({ mutationFn: (id: number) => api(`/hr/talent/intros/${id}/withdraw`, { json: {} }), onSuccess: dRefresh })

// صاحب الملف
export interface Inbox { intros: IntroRow[]; blocked: { id: number; name: Bi }[]; decline_codes: (Bi & { key: string })[] }
export const useInboxIntros = () => useQuery({ queryKey: ['talent', 'inbox'], queryFn: () => api<{ data: Inbox }>('/me/talent/intros').then(r => r.data) })
const setInbox = (r: { data: Inbox }) => { queryClient.setQueryData(['talent', 'inbox'], r.data); void queryClient.invalidateQueries({ queryKey: ['me', 'applications'] }) }
export const useAcceptIntro = () => useMutation({ mutationFn: (v: { id: number; gender: 'M' | 'F'; phone: string }) => api<{ data: Inbox }>(`/me/talent/intros/${v.id}/accept`, { json: v }), onSuccess: setInbox })
export const useDeclineIntro = () => useMutation({ mutationFn: (v: { id: number; code: string; note?: string }) => api<{ data: Inbox }>(`/me/talent/intros/${v.id}/decline`, { json: v }), onSuccess: setInbox })
export const useBlockCompany = () => useMutation({ mutationFn: (v: { company_id: number; block: boolean }) => api<{ data: Inbox }>('/me/talent/blocks', { json: v }), onSuccess: setInbox })

// تسجيل جهة + لوحة المنصة
export const SECTORS: Record<string, Bi> = { hospitality: { ar: 'الفنادق والضيافة', en: 'Hospitality' }, tourism: { ar: 'السياحة والسفر', en: 'Tourism & travel' }, restaurants: { ar: 'المطاعم', en: 'Restaurants' },
  retail: { ar: 'التجزئة', en: 'Retail' }, industry: { ar: 'الصناعة', en: 'Industry' }, technology: { ar: 'التقنية', en: 'Technology' }, health: { ar: 'الصحة', en: 'Health' }, education: { ar: 'التعليم', en: 'Education' },
  finance: { ar: 'المال والمصارف', en: 'Finance & banking' }, construction: { ar: 'البناء والهندسة', en: 'Construction' }, ngo: { ar: 'منظمات غير ربحية', en: 'Non-profits' }, other: { ar: 'أخرى', en: 'Other' } }
export const useEmployerSignup = () => useMutation({ mutationFn: (b: FormData) => api<{ ok: boolean; ref: string }>('/public/talent/employers', { method: 'POST', body: b }) })
export type ReqStatus = 'pending' | 'reviewing' | 'info' | 'approved' | 'rejected'
export const REQ_STATUS: Record<ReqStatus, [Bi, 'brass' | 'brand' | 'danger' | 'info' | 'neutral']> = {
  pending: [{ ar: 'استُلم', en: 'Received' }, 'neutral'], reviewing: [{ ar: 'قيد المراجعة', en: 'Under review' }, 'brass'], info: [{ ar: 'بانتظار معلومات', en: 'Awaiting information' }, 'info'],
  approved: [{ ar: 'معتمد', en: 'Approved' }, 'brand'], rejected: [{ ar: 'مرفوض', en: 'Rejected' }, 'danger'] }
export interface TrackStep { key: string; ar: string; en: string; state: 'done' | 'current' | 'next' | 'action' | 'failed'; at: string | null }
export interface TrackedReq { ref: string; type: 'employer' | 'institution'; name: Bi; status: ReqStatus; steps: TrackStep[]; info_note: string | null; decision_note: string | null; created_at: string; decided_at: string | null }
export const useEmployerTrack = () => useMutation({ mutationFn: (v: { ref: string; email: string }) => api<{ data: TrackedReq }>('/public/talent/employers/track', { json: v }) })
export const useEmployerReply = () => useMutation({ mutationFn: (b: FormData) => api<{ data: TrackedReq }>('/public/talent/employers/reply', { method: 'POST', body: b }) })
export interface EmployerReq { id: number; ref: string | null; type: 'employer' | 'institution'; inst_kind: string | null; name_ar: string; name_en: string | null; sector: string; governorate: Bi | null; cr_no: string; website: string | null; contact_name: string; contact_title: string | null
  email: string; phone: string; doc_file_id: number | null; note: string | null; status: ReqStatus; decision_note: string | null
  info_note: string | null; info_requested_at: string | null; info_reply: string | null; info_file_id: number | null; info_replied_at: string | null; reviewing_at: string | null; company: { slug: string; id: number } | null; created_at: string; decided_at: string | null; suggest_slug: string | null }
export const useEmployerRequests = (status: string, q = '') => useQuery({ queryKey: ['platform', 'talent', 'employers', status, q], queryFn: () => api<{ data: EmployerReq[]; pending: number }>(`/platform/talent/employers?status=${status}&q=${encodeURIComponent(q)}`) })
export const useReviewEmployer = () => useMutation({ mutationFn: (id: number) => api(`/platform/talent/employers/${id}/review`, { method: 'POST' }), onSuccess: pRefresh })
export const useInfoEmployer = () => useMutation({ mutationFn: (v: { id: number; note: string }) => api(`/platform/talent/employers/${v.id}/info`, { json: v }), onSuccess: pRefresh })
export const useApproveEmployer = () => useMutation({ mutationFn: (v: { id: number; slug: string; name_en: string }) => api<{ data: { slug: string; link: string | null } }>(`/platform/talent/employers/${v.id}/approve`, { json: v }), onSuccess: pRefresh })
export const useRejectEmployer = () => useMutation({ mutationFn: (v: { id: number; note: string }) => api(`/platform/talent/employers/${v.id}/reject`, { json: v }), onSuccess: pRefresh })
export interface LedgerRow { id: number; event: string; intro: string | null; at: string; company: Bi | null; profile: string | null; hash: string }
export const useTalentLedger = () => useQuery({ queryKey: ['platform', 'talent', 'ledger'], queryFn: () => api<{ data: LedgerRow[]; verify: { ok: boolean; count: number; broken_at: number | null }; stats: { sent: number; accepted: number; declined: number; open: number } }>('/platform/talent/ledger') })

// ─── 29c: المؤسسات التعليمية والدفعات وتوثيق المؤهل ───
export interface VBadge { index: number; level: string; institution_id: number; institution: Bi; honors: boolean; at: string | null; entry: { degree: Degree; institution: string; major: string; year: number | null } }
export interface MyVerification { id: number; status: 'pending' | 'verified' | 'rejected' | 'revoked'; entry: { degree: Degree; institution: string; major: string; year: number | null }; student_no: string; note: string | null; honors: boolean; institution: Bi; created_at: string }
export const VSTATUS: Record<string, [Bi, 'brass' | 'brand' | 'danger' | 'neutral']> = { pending: [{ ar: 'قيد المراجعة', en: 'Under review' }, 'brass'], verified: [{ ar: 'موثّق', en: 'Verified' }, 'brand'],
  rejected: [{ ar: 'لم يُؤكَّد', en: 'Not confirmed' }, 'danger'], revoked: [{ ar: 'سُحب التوثيق', en: 'Withdrawn' }, 'neutral'], cancelled: [{ ar: 'ملغى', en: 'Cancelled' }, 'neutral'] }
export const INST_KINDS: Record<string, Bi> = { university: { ar: 'جامعة', en: 'University' }, institute_public: { ar: 'معهد تقاني حكومي', en: 'Public technical institute' }, institute_private: { ar: 'معهد خاص', en: 'Private institute' },
  training_center: { ar: 'مركز تدريب', en: 'Training centre' }, tourism_school: { ar: 'مدرسة فندقية وسياحية', en: 'Hospitality & tourism school' } }
export const useInstitutions = (on: boolean) => useQuery({ queryKey: ['talent', 'institutions'], enabled: on, queryFn: () => api<{ data: { id: number; name: Bi; kind: string }[] }>('/me/talent/institutions').then(r => r.data) })
export const useCohortInfo = (token?: string) => useQuery({ queryKey: ['public', 'talent-cohort', token], enabled: !!token, retry: false,
  queryFn: () => api<{ data: { institution_id: number; institution: Bi; cohort: string; program: string; year: number } }>(`/public/talent/cohort/${token}`).then(r => r.data) })
export const useRequestVerification = () => useMutation({ mutationFn: (v: { institution_id: number; index: number; student_no: string; cohort?: string }) => api<TalentPage>('/me/talent/verifications', { json: v }), onSuccess: set })
export const useCancelVerification = () => useMutation({ mutationFn: (id: number) => api<TalentPage>(`/me/talent/verifications/${id}/cancel`, { json: {} }), onSuccess: set })

export interface Cohort { id: number; name: string; program: string; year: number; status: 'open' | 'closed'; invite_url: string; honors_rule: string | null; honors_signed_name: string | null; honors_signed_at: string | null
  members_count: number | null; claimed_count: number | null
  members?: { id: number; student_no: string; name: string; major: string; degree: Degree; grad_year: number | null; grade: string | null; honors: boolean; claimed: boolean; verification: string | null }[] }
export interface InstStats { members: number; claimed: number; verified: number; published: number; pending: number; intros: number; accepted: number }
export interface VRequest { id: number; status: string; entry: MyVerification['entry']; student_no: string; note: string | null; honors: boolean; name: string | null; name_en: string | null; created_at: string; decided_at: string | null
  member: { id: number; name: string; major: string; degree: Degree; grad_year: number | null; grade: string | null; honors: boolean; cohort: string | null; name_match: boolean } | null }
const iRefresh = () => queryClient.invalidateQueries({ queryKey: ['institute'] })
export const useInstitute = () => useQuery({ queryKey: ['institute'], queryFn: () => api<{ stats: InstStats; cohorts: Cohort[]; can: { edit: boolean; decide: boolean; create: boolean } }>('/hr/institute') })
export const useCohort = (id: number | null) => useQuery({ queryKey: ['institute', 'cohort', id], enabled: !!id, queryFn: () => api<{ data: Cohort }>(`/hr/institute/cohorts/${id}`).then(r => r.data) })
export const useSaveCohort = () => useMutation({ mutationFn: (v: { id?: number; name: string; program: string; year: number; status?: string }) => v.id ? api(`/hr/institute/cohorts/${v.id}`, { method: 'PUT', json: v }) : api('/hr/institute/cohorts', { json: v }), onSuccess: iRefresh })
export const useRotateInvite = () => useMutation({ mutationFn: (id: number) => api(`/hr/institute/cohorts/${id}/invite`, { json: {} }), onSuccess: iRefresh })
export interface ImportResult { rows: number; valid: number; new: number; errors: { row: number; student_no: string; errors: string[] }[]; imported: boolean }
export const useImportCohort = () => useMutation({ mutationFn: (v: { id: number; file: File; commit: boolean }) => { const b = new FormData(); b.append('file', v.file); if (v.commit) b.append('commit', '1'); return api<{ data: ImportResult }>(`/hr/institute/cohorts/${v.id}/import`, { method: 'POST', body: b }).then(r => r.data) }, onSuccess: iRefresh })
export const useSignHonors = () => useMutation({ mutationFn: (v: { id: number; member_ids: number[]; rule: string; signed_name: string }) => api(`/hr/institute/cohorts/${v.id}/honors`, { json: v }), onSuccess: iRefresh })
export const useVRequests = (status: string) => useQuery({ queryKey: ['institute', 'requests', status], queryFn: () => api<{ data: VRequest[]; pending: number }>(`/hr/institute/verifications?status=${status}`) })
export const useDecideVerification = () => useMutation({ mutationFn: (v: { id: number; decision: 'verified' | 'rejected' | 'revoked'; note?: string }) => api(`/hr/institute/verifications/${v.id}`, { json: v }), onSuccess: iRefresh })
export const useVerifyMatched = () => useMutation({ mutationFn: () => api<{ verified: number }>('/hr/institute/verifications/matched', { json: {} }), onSuccess: iRefresh })

// ─── 29d: الاتفاقيات والتوظيفات والرسوم والمؤشرات ───
export interface Agreement { fee_model: 'percent' | 'fixed'; fee_value: number; cap: number; currency: string; protection_days: number; guarantee_days: number; payment_days: number; custom: boolean; note: string | null }
export type FeeStatus = 'needs_rate' | 'due' | 'invoiced' | 'paid' | 'credited' | 'waived'
export const FEE_STATUS: Record<FeeStatus, [Bi, 'brass' | 'brand' | 'danger' | 'neutral' | 'info']> = {
  needs_rate: [{ ar: 'بانتظار سعر الصرف', en: 'Needs exchange rate' }, 'danger'], due: [{ ar: 'مستحق', en: 'Due' }, 'brass'], invoiced: [{ ar: 'صدرت فاتورة', en: 'Invoiced' }, 'info'],
  paid: [{ ar: 'مسدَّد', en: 'Paid' }, 'brand'], credited: [{ ar: 'مُلغى (ضمان الاستبدال)', en: 'Credited (guarantee)' }, 'neutral'], waived: [{ ar: 'معفى', en: 'Waived' }, 'neutral'] }
export interface Placement {
  id: number; intro: string | null; source: 'hire' | 'manual'; start_date: string; protected: boolean; status: 'active' | 'completed' | 'left_early'
  checkpoints: Record<string, { at: string; active: boolean }>; left_on: string | null; agreement: Agreement
  fee: { id: number; ref: string; amount: number | null; currency: string; status: FeeStatus; due_on: string | null; invoice_no: string | null; paid_amount: number | null; paid_on: string | null; note: string | null } | null
  monthly_salary?: number; salary_currency?: string; evidence?: Record<string, string | null> | null; basis?: number | null; fx?: { rate: number; date: string; from: string; source: string } | null; alias?: string
  company?: { id: number; ar: string; en: string }
}
export interface TalentKpis { profiles: number; published: number; verified: number; verified_pct: number; employers: number; intros: number; accept_pct: number; days_to_first_intro: number | null
  placements: number; days_to_hire: number | null; retained_90: number; retention_90_pct: number | null; fees: Record<string, { due: number; paid: number }>; needs_rate: number }
export interface AcceptedIntro { id: number; ref: string; company: Bi; job: Bi | null; salary_min: number; salary_max: number; currency: string; responded_at: string | null }
export const useCommissions = (status: string) => useQuery({ queryKey: ['platform', 'talent', 'commissions', status], queryFn: () => api<{ data: Placement[]; accepted: AcceptedIntro[]; kpis: TalentKpis }>(`/platform/talent/commissions?status=${status}`) })
export const useFeeAction = () => useMutation({ mutationFn: (v: { id: number; action: 'invoice' | 'paid' | 'waive' | 'rate'; invoice_no?: string; paid_amount?: number; paid_reference?: string; paid_on?: string; note?: string; rate?: number }) =>
  api(`/platform/talent/fees/${v.id}`, { json: v }), onSuccess: pRefresh })
export const useManualPlacement = () => useMutation({ mutationFn: (v: { id: number; monthly_salary: number; salary_currency: string; start_date: string; note: string }) => api(`/platform/talent/intros/${v.id}/placement`, { json: v }), onSuccess: pRefresh })
export const useAgreements = () => useQuery({ queryKey: ['platform', 'talent', 'agreements'], queryFn: () => api<{ data: { id: number; name: Bi; plan: string; agreement: Agreement }[]; defaults: Agreement }>('/platform/talent/agreements') })
export const useSaveAgreement = () => useMutation({ mutationFn: (v: { id: number } & Omit<Agreement, 'custom' | 'payment_days'>) => api(`/platform/talent/agreements/${v.id}`, { method: 'PUT', json: v }), onSuccess: pRefresh })

// ─── 29e: نوافذ التوظيف، تقييمات الكفاءة V3، نتائج الدفعات، التقارير المجمّعة ───
export interface TWindow { id: number; title: string; description: string | null; starts_on: string; ends_on: string; status: 'draft' | 'published' | 'closed'; phase: 'draft' | 'closed' | 'upcoming' | 'open' | 'ended'
  sectors: string[]; early_days: number; partners: { id: number; ar: string; en: string }[]; institution: Bi; graduates: number; cohort_ids?: number[]; partner_ids?: number[] }
export interface V3 { level: string; skill: string; score: number; on: string; by: Bi }
export const WINDOW_PHASE: Record<TWindow['phase'], [Bi, 'brass' | 'brand' | 'neutral' | 'info']> = { draft: [{ ar: 'مسودة', en: 'Draft' }, 'neutral'], upcoming: [{ ar: 'قادمة', en: 'Upcoming' }, 'info'],
  open: [{ ar: 'مفتوحة', en: 'Open' }, 'brand'], ended: [{ ar: 'انتهت', en: 'Ended' }, 'neutral'], closed: [{ ar: 'مغلقة', en: 'Closed' }, 'neutral'] }
export const usePublicWindows = () => useQuery({ queryKey: ['public', 'talent-windows'], queryFn: () => api<{ data: TWindow[] }>('/public/talent/windows').then(r => r.data) })
export const useInstWindows = () => useQuery({ queryKey: ['institute', 'windows'], queryFn: () => api<{ data: TWindow[]; cohorts: { id: number; name: string; year: number }[]; partners: { id: number; ar: string; en: string }[]; sectors: string[] }>('/hr/institute/windows') })
export const useSaveWindow = () => useMutation({ mutationFn: (v: { id?: number; title: string; description?: string; starts_on: string; ends_on: string; cohort_ids: number[]; sectors: string[]; early_days: number; partner_ids: number[] }) =>
  v.id ? api(`/hr/institute/windows/${v.id}`, { method: 'PUT', json: v }) : api('/hr/institute/windows', { json: v }), onSuccess: iRefresh })
export const useWindowStatus = () => useMutation({ mutationFn: (v: { id: number; status: 'published' | 'closed' | 'draft' }) => api(`/hr/institute/windows/${v.id}/status`, { json: v }), onSuccess: iRefresh })
export interface Outcome { id: number; name: string; year: number; members: number; claimed: number; verified: number; published: number; intros: number; accepted: number; hired: number; retained_90: number }
export const useOutcomes = () => useQuery({ queryKey: ['institute', 'outcomes'], queryFn: () => api<{ data: Outcome[] }>('/hr/institute/outcomes').then(r => r.data) })
export interface AssessmentRow { id: number; profile_id: number; name: string | null; skill: string; score: number; passed: boolean; assessed_on: string; note: string | null; status: 'valid' | 'revoked' }
export const useAssessments = () => useQuery({ queryKey: ['institute', 'assessments'], queryFn: () => api<{ data: AssessmentRow[]; graduates: { id: number; name: string | null; major: string | null }[] }>('/hr/institute/assessments') })
export const useAssess = () => useMutation({ mutationFn: (v: { profile_id: number; skill: string; score: number; passed: boolean; assessed_on: string; note?: string }) => api('/hr/institute/assessments', { json: v }), onSuccess: iRefresh })
export const useRevokeAssessment = () => useMutation({ mutationFn: (id: number) => api(`/hr/institute/assessments/${id}/revoke`, { json: {} }), onSuccess: iRefresh })
export interface ReportRow { group: Bi; suppressed: boolean; profiles?: number; with_intro?: number; accepted?: number; hired?: number }
export const useTalentReport = (by: string) => useQuery({ queryKey: ['platform', 'talent', 'report', by], queryFn: () => api<{ data: { k: number; rows: ReportRow[]; total: number } }>(`/platform/talent/reports?by=${by}`).then(r => r.data) })
