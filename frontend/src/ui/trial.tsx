import { Clock, Lock, Mail, Phone, Eye } from 'lucide-react'
import { useL, useLang, bi, fmtDate } from '../lib/store'
import { useLogout, type SessionUser } from '../lib/session'
import { Btn } from './kit'
import { Logo, LangToggle, ThemeToggle } from './brand'

export interface TrialInfo {
  status: 'trial' | 'read_only' | 'locked'; ends_at: string; read_only_until: string; days_left: number
  contact: { ar: string; en: string; email: string; phone: string }
}

export const trialOf = (u: SessionUser | null | undefined) => (u?.company as { trial?: TrialInfo | null } | null | undefined)?.trial ?? null

/** شريط أعلى الصفحة لشركة تحت التجربة: الأيام الباقية، أو «للعرض فقط» بعد النهاية */
export function TrialBanner({ user }: { user: SessionUser }) {
  const L = useL(); const lang = useLang()
  const t = trialOf(user)
  if (!t || t.status === 'locked') return null
  const ro = t.status === 'read_only'
  const urgent = ro || t.days_left <= 3
  return <div className={`px-4 py-2 text-[13px] flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-center ${urgent ? 'bg-danger-soft text-danger' : 'bg-brass-soft text-brass'}`} data-noprint role="status">
    {ro ? <Eye size={15} /> : <Clock size={15} />}
    <b>{ro ? L('انتهت الفترة التجريبية — النظام للعرض فقط', 'Trial ended — the system is view-only')
      : t.days_left === 1 ? L('نسخة تجريبية — اليوم آخر يوم', 'Trial version — today is the last day')
        : L(`نسخة تجريبية — باقٍ ${t.days_left} ${t.days_left <= 10 ? 'أيام' : 'يوماً'}`, `Trial version — ${t.days_left} days left`)}</b>
    <span className="opacity-90">{ro ? L(`يُقفل الحساب في ${fmtDate(t.read_only_until, lang)} وتبقى بياناتكم محفوظة.`, `The account locks on ${fmtDate(t.read_only_until, lang)}; your data is kept.`)
      : L(`تنتهي في ${fmtDate(t.ends_at, lang)}.`, `Ends on ${fmtDate(t.ends_at, lang)}.`)} {lang === 'ar' ? t.contact.ar : t.contact.en}</span>
    <Contact t={t} />
  </div>
}

function Contact({ t }: { t: TrialInfo }) {
  return <>
    {t.contact.email && <a className="inline-flex items-center gap-1 underline ltr" href={`mailto:${t.contact.email}`}><Mail size={13} />{t.contact.email}</a>}
    {t.contact.phone && <a className="inline-flex items-center gap-1 underline ltr" href={`tel:${t.contact.phone.replace(/\s/g, '')}`}><Phone size={13} />{t.contact.phone}</a>}
  </>
}

/** شاشة الشركة التجريبية المقفلة: البيانات محفوظة، وطريق التواصل، وتسجيل الخروج */
export function TrialLocked({ user }: { user: SessionUser }) {
  const L = useL(); const lang = useLang()
  const t = trialOf(user)!
  const logout = useLogout()
  return <div className="min-h-full app-glow flex flex-col">
    <header className="h-16 px-4 md:px-6 flex items-center gap-3 border-b border-line bg-surface/80"><Logo h={28} /><span className="ms-auto flex items-center gap-2"><LangToggle /><ThemeToggle /></span></header>
    <main className="flex-1 grid place-items-center p-4">
      <div className="w-full max-w-[520px] bg-surface border border-line rounded-2xl p-6 md:p-8 text-center space-y-4">
        <span className="mx-auto size-14 rounded-2xl grid place-items-center bg-danger-soft text-danger"><Lock size={26} /></span>
        <h1 className="text-[22px] font-black">{L('انتهت الفترة التجريبية', 'Your trial has ended')}</h1>
        <p className="text-ink-2 text-[14.5px] leading-7">{L(`أُقفل حساب ${bi(user.company!.name, 'ar')} التجريبي. كل البيانات التي أدخلتموها محفوظة ولم يُحذف منها شيء، وتعود كما هي فور تفعيل الاشتراك.`, `The ${bi(user.company!.name, 'en')} trial account is locked. Everything you entered is kept, and it all comes back as it was once the subscription is active.`)}</p>
        <p className="text-[14px] font-semibold">{lang === 'ar' ? t.contact.ar : t.contact.en}</p>
        {(t.contact.email || t.contact.phone) && <div className="flex flex-wrap justify-center gap-4 text-[14px] text-brand"><Contact t={t} /></div>}
        <Btn onClick={() => logout.mutate()} disabled={logout.isPending}>{L('تسجيل الخروج', 'Sign out')}</Btn>
      </div>
    </main>
  </div>
}
