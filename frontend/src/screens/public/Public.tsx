import { TdApprove, TdCommit, TdSurvey, TdVerify } from '../training/TdPublic'
import { LayoutDashboard, LogIn, FileSearch } from 'lucide-react'
import { useL, useLang, bi } from '../../lib/store'
import { useRoute } from '../../lib/router'
import { useMe } from '../../lib/session'
import { Logo, LangToggle, ThemeToggle } from '../../ui/brand'
import { Apply } from '../apply/Apply'
import { TakeTest } from './TakeTest'
import { Applied } from '../apply/Applied'
import { PortalHome } from './Portal'
import { JobsBoard } from './JobsBoard'
import { CompanyPage } from './CompanyPage'
import { JobPage } from './JobPage'
import { Activate, CompanyLogin, Forgot, Handoff, Login, Reset } from './Auth'
import { usePortalContext } from '../../lib/public'
import { CompanyLogo } from './parts'
import { VolunteerSignup, ExpertSignup, VerifyCertificate } from './ExternalsPublic'
import { Track } from './Track'
import { TalentJoin, TalentLanding, TalentVerify } from './Talent'
import { TalentEmployers, TalentTrack } from './TalentEmployers'

/** صفحات الزائر: البوابة، فرص العمل، صفحة الشركة، صفحة الشاغر، التقديم، الدخول */
export const PUBLIC_PAGES = ['', 'jobs', 'c', 'apply', 'applied', 'login', 'forgot', 'reset', 'activate', 'test', 'track', 'volunteer', 'experts', 'verify', 'td-survey', 'td-verify', 'td-approve', 'td-commit', 'handoff', 'talent']

export function Public() {
  const L = useL(); const route = useRoute(); const { page, parts, query } = route
  const [slug, code] = [parts[1], parts.slice(2).join('/')]
  // بوابة الشركة (86): على عنوانها تصبح الصفحة الرئيسية صفحتها، والدخول بهويتها
  const ctx = usePortalContext().data
  return <div className="min-h-full flex flex-col app-glow">
    <PublicHeader />
    <main className="flex-1">
      {page === 'jobs' && slug && code ? <JobPage slug={slug} code={code} refCode={query.ref} />
        : page === 'jobs' ? <JobsBoard full />
        : page === 'c' && slug && parts[2] === 'login' ? <CompanyLogin slug={slug} />
        : page === 'c' && slug ? <CompanyPage slug={slug} />
        : page === 'apply' && slug && code ? <Apply slug={slug} code={code} refCode={query.ref} />
        : page === 'applied' ? <Applied />
        : page === 'login' ? <Login />
        : page === 'approve' && parts[1] ? <Login after={`/approve/${parts[1]}`} />
        : page === 'checkin' && parts[1] ? <Login after={`/checkin/${parts[1]}`} />
        : page === 'handoff' && parts[1] ? <Handoff token={parts[1]} />
        : page === 'td-checkin' && parts[1] ? <Login after={`/td-checkin/${parts[1]}`} />
        : page === 'td-survey' && parts[1] ? <TdSurvey token={parts[1]} />
        : page === 'td-verify' ? <TdVerify code={parts[1]} />
        : page === 'td-approve' && parts[1] ? <TdApprove token={parts[1]} />
        : page === 'td-commit' && parts[1] ? <TdCommit token={parts[1]} />
        : page === 'forgot' ? <Forgot />
        : page === 'track' ? <Track />
        : page === 'talent' && parts[1] === 'join' ? <TalentJoin />
        : page === 'talent' && parts[1] === 'verify' ? <TalentVerify token={parts[2] ?? ''} />
        : page === 'talent' && parts[1] === 'track' ? <TalentTrack />
        : page === 'talent' && parts[1] === 'employers' ? <TalentEmployers />
        : page === 'talent' && parts[1] === 'institutes' ? <TalentEmployers institution />
        : page === 'talent' ? <TalentLanding />
        : page === 'volunteer' && parts[1] ? <VolunteerSignup token={parts[1]} />
        : page === 'experts' && parts[1] === 'join' && parts[2] ? <ExpertSignup slug={parts[2]} />
        : page === 'verify' ? <VerifyCertificate code={parts[1]} />
        : page === 'test' && parts[1] ? <TakeTest token={parts[1]} />
        : page === 'reset' ? <Reset token={query.token ?? ''} email={query.email ?? ''} />
        : page === 'activate' ? <Activate token={route.parts[1] ?? ''} />
        : ctx ? <CompanyPage slug={ctx.slug} />
        : <PortalHome />}
    </main>
    <footer className="border-t border-line text-[12px] text-ink-3 px-5 md:px-8 py-4 flex flex-wrap justify-between gap-2">
      <span>UHR · Atmata Group</span><a href="/track" className="hover:text-ink">{L('متابعة طلب توظيف برقم المتابعة', 'Track an application by reference')}</a><span className="ltr">© {new Date().getFullYear()}</span>
    </footer>
  </div>
}

function PublicHeader() {
  const L = useL(); const lang = useLang()
  const user = useMe().data
  const ctx = usePortalContext().data
  const link = 'inline-flex items-center gap-1.5 h-9 px-3 rounded-lg text-[13px] font-semibold'
  return <header className="h-[68px] border-b border-line bg-canvas/70 backdrop-blur flex items-center justify-between gap-3 px-5 md:px-8 sticky top-0 z-20">
    <div className="flex items-center gap-4 min-w-0">
      {ctx ? <a href="/" className="flex items-center gap-2 min-w-0"><CompanyLogo c={ctx} size={34} /><span className="font-bold truncate hidden sm:inline">{bi(ctx.short, lang)}</span></a> : <a href="/" aria-label="UHR"><Logo h={30} /></a>}
      <a href="/jobs" className={`${link} hidden sm:inline-flex text-ink-2 hover:text-ink hover:bg-sub`}>{L('فرص العمل', 'Jobs')}</a>
      <a href="/talent" className={`${link} hidden sm:inline-flex text-ink-2 hover:text-ink hover:bg-sub`}>{L('المواهب', 'Talent')}</a>
      <a href="/track" className={`${link} hidden md:inline-flex text-ink-2 hover:text-ink hover:bg-sub`}>{L('متابعة طلب', 'Track application')}</a>
    </div>
    <div className="flex items-center gap-2">
      {user
        ? <a href="/" className={`${link} bg-brand-soft text-brand-2 hover:brightness-110`}>{user.portal === 'candidate' ? <FileSearch size={15} /> : <LayoutDashboard size={15} />}
            <span className="hidden sm:inline">{user.portal === 'candidate' ? L('طلباتي', 'My applications') : bi(user.name, lang)}</span></a>
        : <a href="/login" className={`${link} border border-line bg-surface hover:bg-sub`}><LogIn size={15} />{L('دخول', 'Sign in')}</a>}
      <LangToggle /><span className="hidden sm:inline-flex"><ThemeToggle /></span>
    </div>
  </header>
}
