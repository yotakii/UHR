import { useMutation, useQuery } from '@tanstack/react-query'
import { api } from './api'
import { queryClient } from './session'
import type { Bi } from './types'
import type { CandFile } from './candidates'
import type { Stage } from './recruitment'

/** الاختبار الأولي (D-34) وقاعدة السير (D-02) — 06c */
export type QType = 'mcq' | 'short' | 'scenario'
export interface Question { id: string; type: QType; text: string; options: string[]; answer: number; points: number; rubric: string }
export interface TestSettings { enabled: boolean; audience: 'all' | 'passed'; minutes: number; attempts: number; valid_days: number }
export interface JobTestData {
  job: { id: number; code: string; title: Bi; status: string }
  settings: TestSettings
  test: { status: 'draft' | 'approved'; questions: Question[]; approved_at: string | null } | null
  sent: number
}
export type TestStatus = 'sent' | 'started' | 'completed' | 'reviewed' | 'expired'
export interface CandTestDetail {
  enabled: boolean; approved: boolean; attempts: number
  current: { id: number; attempt: number; status: TestStatus; minutes: number; sent_at: string; expires_at: string; started_at: string | null; submitted_at: string | null; reviewed_at: string | null
    review_note: string | null; auto_pct: number | null; pct: number | null; questions: Question[]; answers: Record<string, number | string | null>; scores: Record<string, number> } | null
}

export const useJobTest = (id: number) => useQuery({ queryKey: ['hr', 'job-test', id], queryFn: () => api<{ data: JobTestData }>(`/hr/jobs/${id}/test`).then(r => r.data) })
const setJobTest = (d: JobTestData) => { queryClient.setQueryData(['hr', 'job-test', d.job.id], d); queryClient.invalidateQueries({ queryKey: ['hr', 'jobs'] }) }
export const useSaveJobTest = (id: number) => useMutation({
  mutationFn: (v: TestSettings & { questions: Question[]; approve: boolean }) => api<{ data: JobTestData }>(`/hr/jobs/${id}/test`, { method: 'PUT', json: v }).then(r => r.data), onSuccess: setJobTest,
})

const settleCand = (c: CandFile) => { queryClient.setQueryData(['hr', 'candidate', c.id], c); queryClient.invalidateQueries({ queryKey: ['hr', 'candidates'] }) }
export const useSendTest = (id: number) => useMutation({ mutationFn: () => api<{ data: CandFile }>(`/hr/candidates/${id}/test`, { method: 'POST', json: {} }).then(r => r.data), onSuccess: settleCand })
export const useReviewTest = (id: number) => useMutation({
  mutationFn: (v: { scores: Record<string, number>; note: string }) => api<{ data: CandFile }>(`/hr/candidates/${id}/test/review`, { method: 'POST', json: v }).then(r => r.data), onSuccess: settleCand,
})

/* ---------- قاعدة السير ---------- */
export interface CvRow {
  id: number; ref: string; name: Bi; gender: 'M' | 'F'; stage: Stage; match: number; degree: number; phase: string | null; major: string | null; institute: string | null; years_exp: number
  last: { position: string; company: string } | null; address: string | null; job: { id: number; code: string; title: Bi; city: Bi }; cv: { id: number; name: string } | null
  cv_status: 'active' | 'archived'; applied_at: string; archived_at: string | null
}
export interface CvFilters { q?: string; degree?: string; years?: string; city?: string; status?: 'active' | 'archived'; page?: string }
const qs = (f: CvFilters) => new URLSearchParams(Object.entries(f).filter(([, v]) => v !== undefined && v !== '') as [string, string][]).toString()
export const useCvDb = (f: CvFilters) => useQuery({
  queryKey: ['hr', 'cv', f], placeholderData: prev => prev,
  queryFn: () => api<{ data: CvRow[]; meta: { total: number; page: number; pages: number }; cities: { code: string; ar: string; en: string }[]; degrees: Bi[] }>(`/hr/cv?${qs(f)}`),
})
export const cvExportUrl = (f: CvFilters) => `/api/hr/cv/export?${qs({ ...f, page: undefined })}`
export const useArchiveCv = () => useMutation({
  mutationFn: (v: { id: number; restore: boolean }) => api<{ data: CvRow }>(`/hr/cv/${v.id}/archive`, { method: 'POST', json: { restore: v.restore } }),
  onSuccess: () => queryClient.invalidateQueries({ queryKey: ['hr', 'cv'] }),
})

/* ---------- صفحة المتقدم للاختبار ---------- */
export interface PublicTest {
  status: TestStatus; minutes: number; count: number; expires_at: string; deadline_at: string | null; now: string; submitted_at: string | null
  job: Bi; company: Bi & { slug: string; logo: string | null }; name: string
  questions: Pick<Question, 'id' | 'type' | 'text' | 'options' | 'points'>[]
}
export const usePublicTest = (token: string) => useQuery({ queryKey: ['public-test', token], queryFn: () => api<{ data: PublicTest }>(`/public/tests/${token}`).then(r => r.data), retry: false })
const setPublic = (token: string) => (d: PublicTest) => queryClient.setQueryData(['public-test', token], d)
export const useStartTest = (token: string) => useMutation({ mutationFn: () => api<{ data: PublicTest }>(`/public/tests/${token}/start`, { method: 'POST', json: {} }).then(r => r.data), onSuccess: setPublic(token) })
export const useSubmitTest = (token: string) => useMutation({
  mutationFn: (answers: Record<string, number | string | null>) => api<{ data: PublicTest }>(`/public/tests/${token}/submit`, { method: 'POST', json: { answers } }).then(r => r.data), onSuccess: setPublic(token),
})

/** «احذف بياناتي» من بوابة المتقدم */
export const useEraseApplication = () => useMutation({
  mutationFn: (v: { id: number; password: string }) => api<{ ok: boolean }>(`/me/applications/${v.id}/erase`, { method: 'POST', json: { password: v.password } }),
  onSuccess: () => queryClient.invalidateQueries({ queryKey: ['me'] }),
})

/* ---------- 1.14: سير ذاتية من ملفات الشركة ---------- */
export interface CvUpload {
  id: number; name: string; email: string | null; mobile: string | null; city: string | null; major: string | null; last_position: string | null; degree: number | null; years: number | null; note: string | null
  status: 'active' | 'archived'; searchable: boolean; file: { id: number; name: string } | null; candidate: { id: number; job: Bi } | null; by: Bi | null; at: string
}
export interface CvUploadsPage { data: CvUpload[]; meta: { total: number; page: number; pages: number }; degrees: Bi[]; extensions: string[]; max_mb: number; jobs: { id: number; code: string; ar: string; en: string }[]; can: { edit: boolean } }
const refetchUploads = () => queryClient.invalidateQueries({ queryKey: ['hr', 'cv-uploads'] })
export const useCvUploads = (f: CvFilters) => useQuery({ queryKey: ['hr', 'cv-uploads', f], placeholderData: prev => prev, queryFn: () => api<CvUploadsPage>(`/hr/cv-uploads?${qs(f)}`) })
export const uploadCv = (file: File) => { const fd = new FormData(); fd.append('file', file); fd.append('consent', '1'); return api<{ data: CvUpload }>('/hr/cv-uploads', { method: 'POST', body: fd }).then(r => r.data) }
export { refetchUploads }
export interface CvUploadInput { name: string; email: string | null; mobile: string | null; city: string | null; major: string | null; last_position: string | null; degree_level: number | null; years_exp: number | null; note: string | null }
export const useSaveCvUpload = () => useMutation({ mutationFn: ({ id, ...v }: CvUploadInput & { id: number }) => api(`/hr/cv-uploads/${id}`, { method: 'PUT', json: v }), onSuccess: refetchUploads })
export const useArchiveCvUpload = () => useMutation({ mutationFn: (v: { id: number; restore: boolean }) => api(`/hr/cv-uploads/${v.id}/archive`, { method: 'POST', json: { restore: v.restore } }), onSuccess: refetchUploads })
export const useDeleteCvUpload = () => useMutation({ mutationFn: (id: number) => api(`/hr/cv-uploads/${id}`, { method: 'DELETE' }), onSuccess: refetchUploads })
export interface CvToJob { job_id: number | ''; name: string; gender: 'M' | 'F' | ''; email: string; mobile: string; degree_level: number | ''; years_exp: number | '' }
export const useCvToJob = () => useMutation({
  mutationFn: ({ id, ...v }: CvToJob & { id: number }) => api<{ data: { candidate_id: number } }>(`/hr/cv-uploads/${id}/job`, { method: 'POST', json: v }).then(r => r.data),
  onSuccess: () => { refetchUploads(); queryClient.invalidateQueries({ queryKey: ['hr', 'candidates'] }) },
})
