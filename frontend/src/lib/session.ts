import { QueryClient, useMutation, useQuery } from '@tanstack/react-query'
import { api } from './api'
import { navigate } from './router'
import type { Bi } from './types'
import { onPrefsChange, setLang, setTheme } from './store'

export type Portal = 'platform' | 'hr' | 'employee' | 'candidate' | 'external'
export interface CompanyCard { slug: string; name: Bi; short: Bi; brand_latin: string | null; logo: string | null; brand_color?: string | null; plan?: 'full' | 'talent' | 'institute' }
export interface SessionUser {
  id: number; email: string; name: Bi; roles: string[]; portal: Portal; must_change_password: boolean; password_policy?: { min: number; upper: boolean; symbol: boolean }
  avatar?: number | null; prefs?: { locale: 'ar' | 'en'; theme: 'slate' | 'dark' | 'light' }
  employee: { code: string; title: Bi; dept: Bi; gender: 'M' | 'F' } | null
  company: CompanyCard | null
  /** صلاحيات الوحدات (SRS §10.2) — للإخفاء في الواجهة فقط، والخادم يتحقق في كل طلب */
  perms?: Record<string, { actions: PermAction[]; scope: 'own' | 'team' | 'all' }>
}
export type PermAction = 'view' | 'create' | 'edit' | 'decide' | 'export' | 'print' | 'archive'
export const can = (u: SessionUser | null | undefined, module: string, action: PermAction = 'view') => !!u?.perms?.[module]?.actions.includes(action)

export const queryClient = new QueryClient({ defaultOptions: { queries: { retry: 1, refetchOnWindowFocus: false, staleTime: 30_000 } } })

export function useMe() {
  // يُحدَّث عند العودة للنافذة وكل دقيقتين: تعديل الصلاحيات أو تعليق الحساب يصل بدون إعادة دخول
  return useQuery({ queryKey: ['me'], queryFn: () => api<{ user: SessionUser | null }>('/auth/me').then(r => r.user), staleTime: 60_000, refetchOnWindowFocus: true, refetchInterval: 120_000 })
}

// تبديل المستخدم: نُسقط كل بيانات المستخدم السابق، ونحدّث ['me'] في مكانه (لا clear حتى لا ينفصل مراقب useMe)
export const setMe = (r: { user: SessionUser | null }) => { queryClient.removeQueries({ predicate: q => !(q.queryKey[0] === 'me' && q.queryKey.length === 1) && q.queryKey[0] !== 'public' }); queryClient.setQueryData(['me'], r.user) }

/** اللغة والمظهر محفوظان في الحساب (67): يُطبَّقان عند الدخول، وكل تغيير من أزرار الرأس يُحفظ في الحساب */
const applyPrefs = (u: SessionUser | null) => { if (!u?.prefs) return; syncing = false; setLang(u.prefs.locale); setTheme(u.prefs.theme); syncing = true }
let syncing = true
onPrefsChange(p => {
  if (!syncing || !queryClient.getQueryData(['me'])) return
  api('/me/account', { method: 'PUT', json: { locale: p.lang, theme: p.theme } }).catch(() => { /* يكفي المحلي */ })
})
export function useLogin() {
  // الموظف الداخل من البوابة العامة وشركته لها عنوان بوابة مستقل يُنقل إليه برابط تسليم لمرة واحدة
  return useMutation({ mutationFn: (v: { email: string; password: string; company?: string; remember?: boolean; handoff?: boolean }) => api<{ user: SessionUser; redirect?: string }>('/auth/login', { json: v }),
    onSuccess: r => { if (r.redirect) { window.location.assign(r.redirect); return } setMe(r); applyPrefs(r.user) } })
}
/** يفتح الجلسة على عنوان بوابة الشركة من رابط التسليم */
export function useHandoff() {
  return useMutation({ mutationFn: (token: string) => api<{ user: SessionUser }>('/auth/handoff', { json: { token } }), onSuccess: r => { setMe(r); applyPrefs(r.user) } })
}
/** رابط تفعيل الحساب / تعيين كلمة المرور (11e): يختار كلمة المرور ثم يدخل مباشرة */
export function useActivate(token: string) {
  return useMutation({ mutationFn: (v: { password: string; password_confirmation: string }) => api<{ user: SessionUser }>(`/auth/activate/${encodeURIComponent(token)}`, { json: v }), onSuccess: setMe })
}
export function useLogout() {
  return useMutation({ mutationFn: () => api<{ user: null }>('/auth/logout', { json: {} }), onSettled: () => { setMe({ user: null }); navigate('/') } })
}
export function useChangePassword() {
  return useMutation({ mutationFn: (v: { current_password: string; password: string; password_confirmation: string }) => api<{ user: SessionUser }>('/auth/password', { json: v }), onSuccess: r => queryClient.setQueryData(['me'], r.user) })
}
