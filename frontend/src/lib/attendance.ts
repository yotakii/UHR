import { useMutation, useQuery } from '@tanstack/react-query'
import { api, xsrf } from './api'
import { queryClient } from './session'
import type { Bi } from './types'

/** M08 — الحضور، سياسات الدوام بتاريخ نفاذ، العطل، أجهزة الحضور */
export type AttStatus = 'before_start' | 'mission' | 'training' | 'leave' | 'holiday' | 'weekend' | 'not_in' | 'absent' | 'incomplete' | 'justified' | 'late' | 'present'
export interface Person { id: number; code: string; name: Bi; title: Bi; dept: (Bi & { id: number }) | null }
export interface AttRow { date: string; in: string | null; out: string | null; on_shift: boolean; worked: number; late: number; early: number; ot: number; ot_rate: number; deduct: number; status: AttStatus; source: string | null; corrected: boolean; note: string | null }
export interface Meta { depts: (Bi & { id: number })[]; branches?: (Bi & { id: number })[]; can: { edit: boolean; export: boolean; devices: boolean; policies: boolean } }
export interface Tap { id: number; employee: { id: number; code: string; name: Bi }; type: 'in' | 'out'; time: string; device: Bi; via: string }
export interface Daily extends Meta { date: string; latest: Tap[]; rows: (AttRow & { employee: Person })[]; counts: { present: number; late: number; absent: number; leave: number; incomplete: number } }
export interface PeriodRow { employee: Person; present: number; absent: number; late: number; late_days: number; deduct: number; ot: number; incomplete: number; leave: number }
export interface Period extends Meta { from: string; to: string; rows: PeriodRow[]
  totals?: { employees: number; present: number; absent: number; incomplete: number; leave: number; late_days: number; late: number; deduct: number; ot: number; rate: number | null }
  payroll?: { month: string | null; sheet: { id: number; status: string } | null; can: boolean } }

const qs = (o: Record<string, string | number | undefined>) => new URLSearchParams(Object.entries(o).filter(([, v]) => v !== undefined && v !== '') as [string, string][]).toString()
/** سجل اليوم: يتحدث تلقائياً كل 10 ثوانٍ لليوم الحالي حتى تظهر حركات الأجهزة فوراً */
export const useDaily = (date: string, dept: string, live = false, branch = '') => useQuery({ queryKey: ['hr', 'attendance', 'day', date, dept, branch], queryFn: () => api<Daily>(`/hr/attendance?${qs({ date, dept, branch })}`), placeholderData: p => p, refetchInterval: live ? 10_000 : false })
export const usePeriod = (from: string, to: string, dept: string, enabled = true, branch = '') => useQuery({ queryKey: ['hr', 'attendance', 'period', from, to, dept, branch], queryFn: () => api<Period>(`/hr/attendance/period?${qs({ from, to, dept, branch })}`), enabled, placeholderData: p => p })
export const periodExportUrl = (from: string, to: string, dept: string, branch = '') => `/api/hr/attendance/export?${qs({ from, to, dept, branch })}`
/** اتجاه الحضور الأسبوعي (ملاحظة 31) */
export interface TrendWeek { from: string; to: string; expected: number; present: number; late: number; absent: number; rate: number | null }
export const useTrend = (dept: string, branch: string, enabled = true) => useQuery({ queryKey: ['hr', 'attendance', 'trend', dept, branch], enabled, queryFn: () => api<{ data: TrendWeek[] }>(`/hr/attendance/trend?${qs({ weeks: 8, dept, branch })}`).then(r => r.data) })

/** جداول الدوام والورديات والمناوبات والفروع (ملاحظات 24، 76، 80) */
export interface ShiftDef { key: string; ar: string; en: string; start: number; end: number; grace?: number }
export interface WorkSchedule { id: number; name_ar: string; name_en: string | null; kind: 'fixed' | 'shifts'; shifts: ShiftDef[]; work_days: number[]; season_from: string | null; season_to: string | null; color: string; active: boolean; employees?: number }
export interface Assignment { id: number; employee: { id: number; code: string; ar: string; en: string }; schedule: Bi & { id: number }; shift: ShiftDef | null; from: string; to: string | null; note: string | null }
export interface SchedulesData { data: WorkSchedule[]; assignments: Assignment[]; employees: { id: number; code: string; ar: string; en: string; department_id: number; work_schedule_id: number | null }[]; departments: (Bi & { id: number })[]; can: { edit: boolean } }
export const useSchedules = () => useQuery({ queryKey: ['hr', 'schedules'], queryFn: () => api<SchedulesData>('/hr/schedules') })
const refreshSchedules = () => { for (const k of ['schedules', 'roster', 'attendance']) queryClient.invalidateQueries({ queryKey: ['hr', k] }) }
export const useSaveSchedule = () => useMutation({ mutationFn: (v: Omit<WorkSchedule, 'id' | 'employees'> & { id?: number }) => api(v.id ? `/hr/schedules/${v.id}` : '/hr/schedules', { method: v.id ? 'PUT' : 'POST', json: v }), onSuccess: refreshSchedules })
export const useDeleteSchedule = () => useMutation({ mutationFn: (id: number) => api(`/hr/schedules/${id}`, { method: 'DELETE' }), onSuccess: refreshSchedules })
export const useAssignSchedule = () => useMutation({ mutationFn: (v: { employee_ids: number[]; work_schedule_id: number | null; mode: 'permanent' | 'period'; shift_key?: string; from?: string; to?: string; note?: string }) => api<{ count: number }>('/hr/schedules/assign', { json: v }), onSuccess: refreshSchedules })
export const useUnassign = () => useMutation({ mutationFn: (id: number) => api(`/hr/schedules/assignments/${id}`, { method: 'DELETE' }), onSuccess: refreshSchedules })
export interface RosterDay { date: string; off: 'holiday' | 'weekend' | null; start: number; end: number; source: 'assignment' | 'employee' | 'policy'; schedule: { id: number; ar: string; color: string } | null; shift: string | null; tz: string }
export const useRoster = (from: string, dept: string, enabled = true) => useQuery({ queryKey: ['hr', 'roster', from, dept], enabled, placeholderData: p => p, queryFn: () => api<{ days: string[]; data: { id: number; code: string; ar: string; en: string; days: RosterDay[] }[] }>(`/hr/schedules/roster?${qs({ from, dept, days: 7 })}`) })
export interface Branch { id: number; code: string; ar: string; en: string; timezone: string; governorate?: string | null; rest_days?: number[] | null; active: boolean; own: boolean; employees: number; lat?: number | null; lng?: number | null; radius?: number; allowed_ips?: string[]; sticker?: boolean }
export const useBranches = () => useQuery({ queryKey: ['hr', 'branches'], queryFn: () => api<{ data: Branch[]; timezones: string[]; can: { edit: boolean } }>('/hr/branches') })
export const useSaveBranch = () => useMutation({ mutationFn: (v: { id?: number; code?: string; name_ar: string; name_en: string; timezone: string; governorate?: string | null; rest_days?: number[]; active?: boolean; lat?: number | null; lng?: number | null; radius?: number; allowed_ips?: string[] }) => api<{ data: Branch[] }>(v.id ? `/hr/branches/${v.id}` : '/hr/branches', { method: v.id ? 'PUT' : 'POST', json: v }), onSuccess: d => queryClient.setQueryData(['hr', 'branches'], (o: object | undefined) => ({ ...(o ?? {}), ...d })) })
/** «HH:MM» ↔ دقائق */
export const hm = (m: number) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`
export const useCorrect = () => useMutation({
  mutationFn: (v: { employee: number; date: string; in: string; out: string; note: string }) => api<{ data: AttRow }>(`/hr/attendance/${v.employee}`, { method: 'PUT', json: { date: v.date, in: v.in || null, out: v.out || null, note: v.note } }),
  onSuccess: () => { queryClient.invalidateQueries({ queryKey: ['hr', 'attendance'] }); queryClient.invalidateQueries({ queryKey: ['hr', 'employee'] }) },
})

/* ---------- السياسات ---------- */
export interface Shift { start: number; end: number; grace: number; break: number; break_after: number; ot_threshold: number; night_from: number }
export interface Tier { from: number; to: number; factor: number }
export interface PolicyValues {
  shift: Shift; work_days: number[]; overtime_rates: { day: number; night: number; rest: number; holiday: number }
  late_deduction: { tiers: Tier[]; exempt_upto: number; exempt_per_month: number; absent_after: number }
  overtime: { weekly_hours: number; daily_max: number; requires_assignment: boolean; max_continuous_hours: number }
  terminal: { cooldown: number; incomplete_after: number; checkout_remind: boolean; checkout_remind_after: number; portal_checkin: boolean; geo_lat: number; geo_lng: number; geo_radius: number }
  annual_leave: { first_year: number; standard: number; senior: number; standard_years: number; senior_years: number; senior_age: number; prorate_first_year: boolean }
  leave_rules: {
    notice: { max_days: number; days_before: number }[]; hourly_notice_days: number; exec_after_days: number; substitute_required: boolean; conflict_note_required: boolean
    emergency_per_year: number; emergency_report_hours: number; hourly_max_per_day: number; hourly_day_hours: number; unpaid_max_per_year: number
    reject_min: number; reminder_hours: number; justify_hours: number; probation_paid: boolean
    sick_first_days: number; sick_first_paid: number; sick_second_days: number; sick_second_paid: number
    over_balance: 'note' | 'limit' | 'block'; over_balance_days: number
  }
  leave_types: LeaveTypePolicy[]
  payroll: { start_date: string | null; month_days: number; day_hours: number; absent_days: number; justified_absent_days: number; insurance_base: number; insurance_rate: number
    advance_earned_ratio: number; advance_max_ratio: number; advance_per_month: number }
  exit: { notice_days: number; decision_days: number; notice_pay_months: number; death_grant_months: number; insurance_days: number; interview_days_before: number; interview_min_answers: number; separate_signing: boolean
    inform_resignation: 'all' | 'department' | 'none'; inform_termination: 'all' | 'department' | 'none'; certificate_after_close: boolean }
  discipline: { cap_days: number; deadline_days: number; repeat_months: number; hr_max_days: number; suggest_late: number; suggest_absent: number; suggest_early: number }
}
export interface LeaveTypePolicy {
  key: string; ar: string; en: string; paid: number; balance: 'annual' | 'sick' | 'unpaid' | null; unit: 'day' | 'hour'; max_days: number | null; notice: boolean
  doc: 'none' | 'optional' | 'required'; after_months: number; confirmed: boolean; once: boolean; calendar: boolean; exec: boolean
}
export type PolicyKey = keyof PolicyValues
export interface Version { id: number; effective_from: string; value: unknown; state: 'past' | 'current' | 'future' }
export interface Policies { versions: Record<string, Version[]>; current: PolicyValues; defaults: PolicyValues; departments: (Bi & { id: number })[]; can: { edit: boolean } }
export interface PreviewSum { late_days: number; deduct: number; ot: number; absent: number; employees: number }
export const usePolicies = () => useQuery({ queryKey: ['hr', 'policies'], queryFn: () => api<Policies>('/hr/policies') })
export const useSavePolicy = () => useMutation({
  mutationFn: (v: { key: PolicyKey; department_id?: number | null; effective_from: string; value: unknown }) => api<Policies>('/hr/policies', { json: v }),
  onSuccess: d => { queryClient.setQueryData(['hr', 'policies'], d); queryClient.invalidateQueries({ queryKey: ['hr', 'attendance'] }) },
})
export const useDeletePolicy = () => useMutation({ mutationFn: (id: number) => api<Policies>(`/hr/policies/${id}`, { method: 'DELETE' }), onSuccess: d => queryClient.setQueryData(['hr', 'policies'], d) })
export const usePreviewPolicy = () => useMutation({ mutationFn: (v: { key: PolicyKey; department_id?: number | null; value: unknown }) => api<{ from: string; to: string; current: PreviewSum; proposed: PreviewSum }>('/hr/policies/preview', { json: v }) })

export interface Holiday { id: number; date: string; ar: string; en: string }
export const useHolidays = (year: number) => useQuery({ queryKey: ['hr', 'holidays', year], queryFn: () => api<{ year: number; data: Holiday[] }>(`/hr/holidays?year=${year}`) })
const setHol = (d: { year: number; data: Holiday[] }) => { queryClient.setQueryData(['hr', 'holidays', d.year], d); queryClient.invalidateQueries({ queryKey: ['hr', 'attendance'] }) }
export const useAddHoliday = () => useMutation({ mutationFn: (v: { date: string; days: number; name_ar: string; name_en: string }) => api<{ year: number; data: Holiday[] }>('/hr/holidays', { json: v }), onSuccess: setHol })
export const useFixedHolidays = () => useMutation({ mutationFn: (year: number) => api<{ year: number; data: Holiday[] }>('/hr/holidays/fixed', { json: { year } }), onSuccess: setHol })
export const useDeleteHoliday = () => useMutation({ mutationFn: (id: number) => api<{ year: number; data: Holiday[] }>(`/hr/holidays/${id}`, { method: 'DELETE' }), onSuccess: setHol })

/* ---------- الأجهزة ---------- */
export type DeviceKind = 'reader' | 'sunmi' | 'mobile' | 'bridge' | 'zk' | 'gateway' | 'sticker'
export interface ZkCfg { ip: string; port: number; comm_key: string; machine_no: number; card_order: 'normal' | 'reversed' }
export interface ZkSyncState { ok?: boolean; error?: string | null; at?: string; received?: number; new?: number; applied?: number; dup?: number; unmatched?: number; info?: { serial?: string; firmware?: string; ip?: string } | null }
export interface DeviceRow { id: number; name: Bi; name_ar: string; name_en: string; kind: DeviceKind; location_id: number | null; location: Bi | null; active: boolean; online: boolean; key_hint: string | null; last_seen_at: string | null; last_ip: string | null; zk?: ZkCfg | null; last_sync?: ZkSyncState | null; last_sync_at?: string | null
  code?: string | null; direction?: 'in' | 'out' | 'both'; site?: string | null; serial?: string | null; status?: 'pending' | 'active' | 'disabled'; require_signature?: boolean; lan_ip?: string | null; clock_drift?: number | null; gateway?: { version?: string | null; buffered?: number } | null; has_secret?: boolean; activation_until?: string | null }
export interface DeviceInput { name_ar: string; name_en: string; kind: DeviceKind; location_id: number | null; active?: boolean; zk?: ZkCfg; direction?: 'in' | 'out' | 'both'; site?: string | null; serial?: string | null; require_signature?: boolean }
// حالة «متصل» تتغير مع الوقت (آخر ظهور خلال 3 دقائق) ← تحديث كل 30 ثانية حتى دون أحداث
export const useDevices = () => useQuery({ queryKey: ['hr', 'devices'], queryFn: () => api<{ data: DeviceRow[]; locations: (Bi & { id: number })[] }>('/hr/devices'), refetchInterval: 30_000 })
const devs = () => queryClient.invalidateQueries({ queryKey: ['hr', 'devices'] })
export const useAddDevice = () => useMutation({ mutationFn: (v: DeviceInput) => api<{ data: DeviceRow; key: string }>('/hr/devices', { json: v }), onSuccess: devs })
export const useUpdateDevice = () => useMutation({ mutationFn: (v: DeviceInput & { id: number; active: boolean }) => api<{ data: DeviceRow }>(`/hr/devices/${v.id}`, { method: 'PUT', json: v }), onSuccess: devs })
export const useRotateDevice = () => useMutation({ mutationFn: (id: number) => api<{ data: DeviceRow; key: string }>(`/hr/devices/${id}/rotate`, { json: {} }), onSuccess: devs })

/** تنزيل الجسر جاهزاً (zip بعنوان النظام ومفتاح جديد للجهاز) — POST لأن المفتاح يتجدد */
export async function downloadBridge(id: number, zk = false) {
  if (!xsrf()) await fetch('/api/auth/me', { credentials: 'same-origin' })
  const res = await fetch(`/api/hr/devices/${id}/${zk ? 'zk-package' : 'package'}`, { method: 'POST', credentials: 'same-origin', headers: { 'X-XSRF-TOKEN': xsrf(), Accept: 'application/zip' } })
  if (!res.ok) throw new Error(`HTTP ${res.status}`)
  const url = URL.createObjectURL(await res.blob())
  const a = document.createElement('a'); a.href = url; a.download = zk ? 'UHR-ZK-Bridge.zip' : 'UHR-NFC-Bridge.zip'; document.body.appendChild(a); a.click(); a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 5000)
  queryClient.invalidateQueries({ queryKey: ['hr', 'devices'] })
}

/** بصّامة ZKTeco: آخر الحركات والأرقام غير المربوطة، الربط بموظف، وإعادة إرسال الموظفين */
export interface ZkPunch { pin: string; at: string; status: 'ok' | 'dup' | 'unmatched' | 'inactive'; verify: number | null; employee: { id: number; code: string; name: Bi } | null }
export interface ZkOverview { data: DeviceRow; recent: ZkPunch[]; unmatched: { pin: string; count: number; last: string }[]; today: number }
export const useZk = (id: number | null) => useQuery({ queryKey: ['hr', 'devices', 'zk', id], enabled: !!id, queryFn: () => api<ZkOverview>(`/hr/devices/${id}/zk`), refetchInterval: 20_000 })
export const useZkMap = () => useMutation({ mutationFn: (v: { pin: string; employee_id: number }) => api<{ applied: number }>('/hr/devices/zk/map', { json: v }), onSuccess: devs })
export const useZkResync = () => useMutation({ mutationFn: (id: number) => api(`/hr/devices/${id}/zk/resync`, { json: {} }), onSuccess: devs })

/** دقائق اليوم ↔ «HH:MM» */
export const hhmm = (m: number) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`
export const toMins = (s: string) => { const [h, m] = s.split(':').map(Number); return (h || 0) * 60 + (m || 0) }
