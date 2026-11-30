import { useMutation, useQuery } from '@tanstack/react-query'
import { api } from './api'
import { queryClient, setMe, type SessionUser } from './session'
import type { Bi } from './types'

// UHR TALENT (29a): «جواز الموهبة» لصاحبه + «الظهور المميّز» بدفع يدوي + لوحة المنصة

export type Degree = 'secondary' | 'diploma' | 'bachelor' | 'master' | 'phd' | 'other'
export type ExpType = 'work' | 'intern' | 'volunteer'
export type LangLevel = 'basic' | 'good' | 'fluent' | 'native'
export type Contract = 'full_time' | 'part_time' | 'seasonal' | 'internship' | 'remote'
export interface Education { degree: Degree; institution: string; major: string; year: number | null; grade: string | null; ongoing: boolean }
export interface Experience { type: ExpType; org: string; role: string; from: string | null; to: string | null; current: boolean; description: string | null }
export interface Skill { name: string; level: number }
export interface Language { lang: string; level: LangLevel }
export interface Course { title: string; org: string | null; year: number | null }
export interface Project { title: string; description: string | null; link: string | null }
export interface Preferences { roles: string[]; governorates: string[]; relocate: boolean; contracts: Contract[]; salary: number | null; currency: string; available_from: string | null }
export interface Consent { at: string; version: string }
export interface TalentProfile {
  id: number; status: 'draft' | 'published' | 'paused'; step: number; completeness: number; publish_min: number
  name: string; name_en: string | null; headline: string | null; headline_en: string | null; about: string | null; phone: string | null; dob: string | null
  governorate: string | null; governorate_name: Bi | null; city: string | null; linkedin: string | null; email: string
  education: Education[]; experience: Experience[]; skills: Skill[]; languages: Language[]; courses: Course[]; projects: Project[]; preferences: Preferences
  consents: { profile: Consent | null; showcase: Consent | null; marketing: Consent | null }
  photo_file_id: number | null; cv_file_id: number | null; published_at: string | null; premium: { active: boolean; until: string | null }; updated_at: string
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
  options: { governorates: Gov[]; skills: string[]; degrees: Degree[]; contracts: Contract[]; currencies: string[]; min_age: number; publish_min: number }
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

export const useTalentLanding = () => useQuery({ queryKey: ['public', 'talent'], queryFn: () => api<{ data: { enabled: boolean; min_age: number; stats: { published: number; governorates: number }; premium: boolean } }>('/public/talent').then(r => r.data) })
export const useTalentRegister = () => useMutation({
  mutationFn: (v: { name: string; name_en?: string; email: string; password: string; password_confirmation: string; agree: boolean; adult: boolean }) => api<{ user: SessionUser }>('/public/talent/register', { json: v }),
  onSuccess: r => setMe(r),
})

const KEY = ['talent', 'me']
const set = (r: TalentPage) => queryClient.setQueryData(KEY, r)
export const useTalent = () => useQuery({ queryKey: KEY, queryFn: () => api<TalentPage>('/me/talent') })
export const useTalentStart = () => useMutation({ mutationFn: () => api<TalentPage>('/me/talent/start', { json: { agree: true, adult: true } }), onSuccess: set })
export const useTalentSave = () => useMutation({ mutationFn: (v: { section: string; step?: number; data: unknown }) => api<TalentPage>('/me/talent', { method: 'PUT', json: v }), onSuccess: set })
export const useTalentStep = () => useMutation({ mutationFn: (step: number) => api('/me/talent/step', { method: 'PUT', json: { step } }) })
export const useTalentConsents = () => useMutation({ mutationFn: (v: { showcase: boolean; marketing: boolean }) => api<TalentPage>('/me/talent/consents', { json: v }), onSuccess: set })
export const useTalentPublish = () => useMutation({ mutationFn: (publish: boolean) => api<TalentPage>('/me/talent/publish', { json: { publish } }), onSuccess: set })
const upload = (path: string, field: string, f: File | null) => { const b = new FormData(); if (f) b.append(field, f); return api<TalentPage>(path, { method: 'POST', body: b }) }
export const useTalentPhoto = () => useMutation({ mutationFn: (f: File | null) => upload('/me/talent/photo', 'photo', f), onSuccess: set })
export const useTalentCv = () => useMutation({ mutationFn: (f: File | null) => upload('/me/talent/cv', 'cv', f), onSuccess: set })
export const useTalentDelete = () => useMutation({ mutationFn: (password: string) => api('/me/talent', { method: 'DELETE', json: { password } }), onSuccess: () => queryClient.invalidateQueries({ queryKey: KEY }) })
export const usePremiumRequest = () => useMutation({
  mutationFn: (v: { package: string; note?: string; receipt?: File | null }) => { const b = new FormData(); b.append('package', v.package); if (v.note) b.append('note', v.note); if (v.receipt) b.append('receipt', v.receipt); return api<TalentPage>('/me/talent/premium', { method: 'POST', body: b }) },
  onSuccess: set,
})
export const usePremiumReceipt = () => useMutation({ mutationFn: (v: { id: number; receipt: File }) => { const b = new FormData(); b.append('receipt', v.receipt); return api<TalentPage>(`/me/talent/premium/${v.id}/receipt`, { method: 'POST', body: b }) }, onSuccess: set })
export const usePremiumCancel = () => useMutation({ mutationFn: (id: number) => api<TalentPage>(`/me/talent/premium/${id}/cancel`, { json: {} }), onSuccess: set })
export async function exportTalent() {
  const r = await fetch('/api/me/talent/export', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
  const blob = await r.blob(); const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'uhr-talent-profile.json'; a.click(); URL.revokeObjectURL(a.href)
}

// لوحة المنصة
export interface TalentRow { id: number; name: string; name_en: string | null; email: string; headline: string | null; governorate: string | null; status: string; completeness: number; premium: boolean; premium_until: string | null; updated_at: string }
export interface TalentAdmin { requests: PremiumRequest[]; profiles: TalentRow[]; counts: { pending: number; profiles: number; published: number; premium: number; paid_month: Record<string, number> }; governorates: Gov[] }
export interface TalentCfg { enabled: boolean; min_age: number; consent_version: string; publish_min: number; skills: string[]; premium: { enabled: boolean; remind_days: number; packages: Package[]; bank: Bank; qr_file_id: number | null } }
const pRefresh = () => queryClient.invalidateQueries({ queryKey: ['platform', 'talent'] })
export const useTalentAdmin = (status: string, q: string) => useQuery({ queryKey: ['platform', 'talent', status, q], placeholderData: p => p,
  queryFn: () => api<{ data: TalentAdmin }>(`/platform/talent?status=${status}&q=${encodeURIComponent(q)}`).then(r => r.data) })
export const usePremiumDecide = () => useMutation({ mutationFn: (v: { id: number; decision: 'paid' | 'rejected'; paid_amount?: number; reference?: string; paid_on?: string; days?: number; note?: string }) =>
  api(`/platform/talent/premium/${v.id}`, { json: v }), onSuccess: pRefresh })
export const usePremiumRevoke = () => useMutation({ mutationFn: (v: { id: number; reason: string }) => api(`/platform/talent/profiles/${v.id}/revoke`, { json: { reason: v.reason } }), onSuccess: pRefresh })
export const useTalentCfg = () => useQuery({ queryKey: ['platform', 'talent', 'settings'], queryFn: () => api<{ data: TalentCfg; defaults: TalentCfg; ready: boolean }>('/platform/talent/settings') })
export const useSaveTalentCfg = () => useMutation({ mutationFn: (v: TalentCfg) => api('/platform/talent/settings', { method: 'PUT', json: v }), onSuccess: pRefresh })
export const useTalentQr = () => useMutation({ mutationFn: (f: File | null) => { const b = new FormData(); if (f) b.append('qr', f); return api('/platform/talent/settings/qr', { method: 'POST', body: b }) }, onSuccess: pRefresh })
