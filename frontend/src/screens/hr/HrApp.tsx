import { PcAgentsPage } from './PcAgents'
import { TrainingApp } from '../training/Training'
import { MyTraining } from '../training/MyTraining'
import { TdPrintPage } from '../training/TdMore'
import { TrainingSettings } from './TrainingSettings'
import { useEffect, type ReactNode } from 'react'
import { Handshake, GraduationCap, Laptop, Sparkles, ListChecks, LayoutGrid, Briefcase, Users, UserPlus, Clock, CalendarCheck, Package, Kanban, DoorOpen, Settings2, Network, Target, BarChart3, Trophy, ShieldCheck, FileText, Hammer, Stamp, FileSignature, FileSearch, Scale, FolderCog, Nfc, CalendarPlus, Fingerprint, Wallet, ClipboardList, Receipt, ShieldAlert, Gavel, BookOpen, LogOut, DoorClosed, Megaphone, Gift, ClipboardCheck, SlidersHorizontal, Sprout, KeyRound, Building, UserCog, GitBranch, BellRing, Library, History, DatabaseBackup, ScanText, MessagesSquare, ArrowRight, ArrowLeft, X, CalendarDays, CalendarClock, MapPin, UserRound, Binary, Plane, HandHeart } from 'lucide-react'
import { useL, useLang, bi } from '../../lib/store'
import { navigate, useRoute } from '../../lib/router'
import { can, type SessionUser } from '../../lib/session'
import { useDashboard } from '../../lib/console'
import { useInbox } from '../../lib/requests'
import { hrLink } from '../../lib/hr'
import { Empty, PageHead } from '../../ui/kit'
import { Shell, type NavItem } from '../console/Shell'
import { Dashboard } from './Dashboard'
import { Branches, Schedules } from './attendance/Schedules'
import { MyHolidays } from '../employee/MyHolidays'
import { Jobs } from './Jobs'
import { Permissions } from './Permissions'
import { Forms } from './Forms'
import { RecruitmentSettings } from './RecruitmentSettings'
import { Board } from './recruitment/Board'
import { CandidateFile } from './recruitment/CandidateFile'
import { MyApprovals } from './recruitment/Approvals'
import { useMyApprovals } from '../../lib/candidates'
import { JobTest } from './recruitment/JobTest'
import { CvDatabase } from './recruitment/CvDatabase'
import { CvScreening } from './recruitment/CvScreening'
import { TalentDiscover } from './talent/TalentDiscover'
import { Institute } from './talent/Institute'
import { SpaceApp } from '../space/Space'
import { SpaceSettings } from './SpaceSettings'
import { TaskPolicySettings } from './TaskPolicySettings'
import { AssistantSettings } from './AssistantSettings'
import { OnboardingList } from './onboarding/OnboardingList'
import { OnboardPage } from './onboarding/OnboardPage'
import { MyDocuments } from '../employee/MyDocuments'
import { Employees } from './employees/Employees'
import { EmployeeFile } from './employees/EmployeeFile'
import { OrgChart } from './employees/OrgChart'
import { DocumentSettings } from './DocumentSettings'
import { VaultSettings } from './VaultSettings'
import { Attendance } from './attendance/Attendance'
import { PolicySettings } from './PolicySettings'
import { Devices } from './Devices'
import { Leaves } from './leaves/Leaves'
import { MyRequests } from '../requests/MyRequests'
import { MyAttendance } from '../requests/MyAttendance'
import { TeamApprovals } from '../requests/TeamApprovals'
import { Payroll } from './payroll/Payroll'
import { Custody } from './custody/Custody'
import { MyServices } from '../requests/MyServices'
import { MyPayslip } from '../requests/MyPayslip'
import { CertificatePage } from '../requests/Certificate'
import { Discipline } from './discipline/Discipline'
import { ViolationSettings } from './ViolationSettings'
import { MyDiscipline } from '../discipline/MyDiscipline'
import { Offboarding } from './offboarding/Offboarding'
import { ExitSettings } from './ExitSettings'
import { MyResignation } from '../exit/MyResignation'
import { ReferralsHR } from '../rewards/ReferralsHR'
import { Performance } from './performance/Performance'
import { Analytics } from './performance/Analytics'
import { PerformanceSettings } from './PerformanceSettings'
import { MyReviews } from '../performance/MyReviews'
import { Development } from '../development/Development'
import { MyRewards } from '../rewards/MyRewards'
import { AnnouncementsHR, MyAnnouncements } from '../rewards/Announcements'
import { CompanySettings } from './admin/CompanySettings'
import { Codebook } from './admin/Codebook'
import { ContractsHR } from '../contracts/Contracts'
import { MyContracts } from '../contracts/MyContracts'
import { ContractPrint } from '../contracts/ContractPrint'
import { ContractSettings } from './ContractSettings'
import { MissionsApp } from '../missions/Missions'
import { MissionPrint } from '../missions/MissionPrint'
import { MissionSettings } from './MissionSettings'
import { NfcSettings } from './NfcSettings'
import { ExternalSettings } from './ExternalSettings'
import { ExternalsApp } from '../externals/Externals'
import { CertPrint } from '../externals/CertPrint'
import { CodebookPrint } from './admin/CodebookPrint'
import { Departments } from './admin/Departments'
import { Chains } from './admin/Chains'
import { Users as AdminUsers } from './admin/Users'
import { Channels } from './admin/Channels'
import { SettingsHub } from './admin/SettingsHub'
import { AuditLog } from './admin/AuditLog'
import { Backups } from './admin/Backups'
import { OrgPrint } from './employees/OrgPrint'
import { PolicyLibrary } from '../policies/PolicyLibrary'
import { MyAccount } from '../account/MyAccount'
import { Work } from '../work/Work'

type Page = { item: NavItem; module: string | ((u: SessionUser) => boolean); view?: () => ReactNode; task?: string; section?: 'org' | 'rules' | 'system' }

/**
 * نظام الشركة (M15): السايدبار بمجموعات الديمو وعداداته، كل عنصر يظهر حسب صلاحية «عرض» وحدته (SRS §10.2).
 * الوحدات التي لم تُبنَ بعد تفتح صفحة «قيد البناء» برقم مهمتها.
 */
export function HrApp({ user }: { user: SessionUser }) {
  const L = useL(); const lang = useLang()
  const route = useRoute()
  const dash = useDashboard().data
  const inbox = useInbox().data
  const hiring = useMyApprovals().data   // العدّاد من مصدر الصفحة نفسه (1.8)
  const count = (...kinds: string[]) => dash?.tasks.filter(t => kinds.includes(t.kind)).length
  const g1 = L('التوظيف والتعيين', 'Hiring'), g2 = L('شؤون الموظفين', 'People'), g3 = L('الرؤى', 'Insights'), g4 = L('الإعدادات', 'Settings')

  // صفحات الإعدادات تُعرض في «الإعدادات» (لوحة M16) بدل السايدبار حتى لا يطول
  const settingsPages = (u: SessionUser) => pages.filter(p => p.section && (typeof p.module === 'function' ? p.module(u) : can(u, p.module)))
  const pages: Page[] = [
    { item: { to: '/hr', icon: <LayoutGrid size={18} />, label: L('لوحة المتابعة', 'Overview') }, module: () => true, view: () => <Dashboard user={user} /> },
    { item: { to: '/hr/jobs', icon: <Briefcase size={18} />, label: L('الوظائف الشاغرة', 'Job openings'), group: g1 }, module: 'jobs',
      view: () => route.parts[2] && /^\d+$/.test(route.parts[2]) && route.parts[3] === 'test' ? <JobTest id={Number(route.parts[2])} /> : <Jobs /> },
    { item: { to: '/hr/candidates', icon: <Kanban size={18} />, label: L('المتقدمون', 'Applicants'), count: dash?.funnel?.find(f => f.stage === 'new')?.count, group: g1 }, module: 'candidates',
      view: () => route.parts[2] && /^\d+$/.test(route.parts[2]) ? <CandidateFile id={Number(route.parts[2])} /> : <Board /> },
    { item: { to: '/hr/cv-screening', icon: <ScanText size={18} />, label: L('فرز السير', 'CV screening'), group: g1 }, module: 'candidates', view: () => <CvScreening /> },
    { item: { to: '/hr/institute', icon: <GraduationCap size={18} />, label: L('الدفعات وتوثيق الخريجين', 'Cohorts & verification'), group: g1 }, module: 'institute', view: () => <Institute /> },
    { item: { to: '/hr/talent', icon: <Handshake size={18} />, label: L('اكتشاف المواهب', 'Talent discovery'), group: g1 }, module: 'talent', view: () => <TalentDiscover /> },
    { item: { to: '/hr/cv', icon: <FileSearch size={18} />, label: L('قاعدة السير الذاتية', 'CV database'), group: g1 }, module: 'candidates', view: () => <CvDatabase /> },
    // «اعتماداتي» لكل حساب في الشركة: طلبات المسار الموحد (إجازات، تبريرات، إضافي) وقرارات التعيين F-31 حين تصل لمستواه
    { item: { to: '/hr/approvals', icon: <Stamp size={18} />, label: L('اعتماداتي', 'My approvals'), count: (inbox?.data.length ?? 0) + (hiring?.length ?? 0) || undefined, group: g1 },
      module: () => user.company?.plan !== 'institute', view: () => <div className="space-y-6"><TeamApprovals /><MyApprovals embedded /></div> },
    { item: { to: '/hr/onboarding', icon: <UserPlus size={18} />, label: L('التعيين والمباشرة', 'Appointment & onboarding'), count: count('appointment', 'onboarding'), group: g1 }, module: 'employees',
      view: () => route.parts[2] && /^\d+$/.test(route.parts[2]) ? <OnboardPage id={Number(route.parts[2])} /> : <OnboardingList user={user} /> },
    { item: { to: '/hr/referrals', icon: <Trophy size={17} />, label: L('الإحالات والمكافآت', 'Referrals & rewards'), count: count('redemption'), group: g1 }, module: 'referrals', view: () => <ReferralsHR /> },
    { item: { to: '/hr/employees', icon: <Users size={18} />, label: L('الموظفون', 'Employees'), group: g2 }, module: 'employees',
      view: () => route.parts[2] && /^\d+$/.test(route.parts[2]) ? <EmployeeFile id={Number(route.parts[2])} /> : <Employees /> },
    { item: { to: '/hr/org', icon: <Network size={17} />, label: L('الهيكل التنظيمي', 'Org chart'), group: g2 }, module: 'org', view: () => route.parts[2] === 'print' ? <OrgPrint /> : <OrgChart /> },
    { item: { to: '/hr/policies', icon: <Library size={17} />, label: L('مكتبة السياسات', 'Policy library'), group: g2 }, module: 'policies', view: () => <PolicyLibrary /> },
    { item: { to: '/hr/attendance', icon: <Clock size={18} />, label: L('الحضور والدوام', 'Attendance'), group: g2 }, module: 'attendance', view: () => <Attendance /> },
    { item: { to: '/hr/leaves', icon: <CalendarCheck size={18} />, label: L('الإجازات والتبريرات', 'Leave & justifications'), count: count('leave', 'service'), group: g2 }, module: 'leaves',
      view: () => route.parts[2] === 'cert' && /^\d+$/.test(route.parts[3] ?? '') ? <CertificatePage id={Number(route.parts[3])} hr back="/hr/leaves?tab=services" /> : <Leaves /> },
    { item: { to: '/hr/payroll', icon: <Wallet size={18} />, label: L('الكشف الشهري', 'Monthly sheet'), group: g2 }, module: 'payroll', view: () => <Payroll /> },
    { item: { to: '/hr/contracts', icon: <FileSignature size={18} />, label: L('العقود والتجديد', 'Contracts & renewals'), group: g2 }, module: 'contracts',
      view: () => route.parts[2] === 'print' && route.parts[3] && /^\d+$/.test(route.parts[4] ?? '') ? <ContractPrint me={false} kind={route.parts[3]} id={Number(route.parts[4])} /> : <ContractsHR /> },
    { item: { to: '/hr/missions', icon: <Plane size={18} />, label: L('المهمات والسفر', 'Missions & travel'), group: g2 }, module: u => can(u, 'missions') || !!u.employee,
      view: () => route.parts[2] === 'print' && /^\d+$/.test(route.parts[3] ?? '') ? <MissionPrint id={Number(route.parts[3])} /> : <MissionsApp base="/hr/missions" /> },
    { item: { to: '/hr/externals', icon: <HandHeart size={18} />, label: L('غير الموظفين والخبراء', 'Non-employees & experts'), group: g2 }, module: 'externals',
      view: () => route.parts[2] === 'cert' && /^\d+$/.test(route.parts[3] ?? '') ? <CertPrint id={Number(route.parts[3])} /> : <ExternalsApp /> },
    { item: { to: '/hr/custody', icon: <Package size={18} />, label: L('العهد', 'Custody'), group: g2 }, module: 'assets', view: () => <Custody /> },
    { item: { to: '/hr/discipline', icon: <Gavel size={18} />, label: L('المخالفات والجزاءات', 'Violations & penalties'), count: count('discipline'), group: g2 }, module: 'discipline', view: () => <Discipline /> },
    { item: { to: '/hr/offboarding', icon: <DoorOpen size={18} />, label: L('الاستقالات وإنهاء الخدمة', 'Resignations & exits'), count: count('resignation'), group: g2 }, module: 'employees', view: () => <Offboarding /> },
    { item: { to: '/hr/space', icon: <MessagesSquare size={17} />, label: L('الساحة', 'Space'), group: g2 }, module: 'space', view: () => <SpaceApp base="/hr/space" /> },
    { item: { to: '/hr/announcements', icon: <Megaphone size={17} />, label: L('الإعلانات', 'Announcements'), group: g2 }, module: 'announcements', view: () => <AnnouncementsHR /> },
    // موظفو الشركة أصحاب الحسابات الإدارية: إجازاتهم وحضورهم كأي موظف (M14)
    { item: { to: '/hr/my-requests', icon: <CalendarPlus size={17} />, label: L('إجازاتي وطلباتي', 'My leave & requests'), group: g2 }, module: u => !!u.employee, view: () => <MyRequests /> },
    { item: { to: '/hr/my-attendance', icon: <Fingerprint size={17} />, label: L('حضوري', 'My attendance'), group: g2 }, module: u => !!u.employee, view: () => <MyAttendance /> },
    { item: { to: '/hr/my-services', icon: <ClipboardList size={17} />, label: L('خدماتي', 'My services'), group: g2 }, module: u => !!u.employee,
      view: () => route.parts[2] && /^\d+$/.test(route.parts[2]) ? <CertificatePage id={Number(route.parts[2])} hr={false} back="/hr/my-services" /> : <MyServices base="/hr/my-services" /> },
    { item: { to: '/hr/my-payslip', icon: <Receipt size={17} />, label: L('كشفي الشهري', 'My monthly sheet'), group: g2 }, module: u => !!u.employee, view: () => <MyPayslip /> },
    { item: { to: '/hr/my-contracts', icon: <FileSignature size={17} />, label: L('عقدي', 'My contract'), group: g2 }, module: u => !!u.employee,
      view: () => route.parts[2] === 'print' && route.parts[3] && /^\d+$/.test(route.parts[4] ?? '') ? <ContractPrint me kind={route.parts[3]} id={Number(route.parts[4])} /> : <MyContracts base="/hr/my-contracts" /> },
    { item: { to: '/hr/my-discipline', icon: <ShieldAlert size={17} />, label: L('إنذاراتي وشكاواي', 'Warnings & complaints'), group: g2 }, module: u => !!u.employee, view: () => <MyDiscipline /> },
    { item: { to: '/hr/my-resignation', icon: <LogOut size={17} />, label: L('الاستقالة', 'Resignation'), group: g2 }, module: u => !!u.employee, view: () => <MyResignation base="/hr/my-resignation" /> },
    { item: { to: '/hr/my-reviews', icon: <ClipboardCheck size={17} />, label: L('تقييماتي', 'My reviews'), group: g2 }, module: u => !!u.employee, view: () => <MyReviews /> },
    { item: { to: '/hr/my-holidays', icon: <CalendarDays size={17} />, label: L('العطل الرسمية', 'Public holidays'), group: g2 }, module: () => !user.company?.plan || user.company.plan === 'full', view: () => <MyHolidays /> },
    { item: { to: '/hr/my-rewards', icon: <Gift size={17} />, label: L('مكافآتي', 'My rewards'), group: g2 }, module: u => !!u.employee, view: () => <MyRewards /> },
    { item: { to: '/hr/my-news', icon: <Megaphone size={17} />, label: L('إعلانات الشركة', 'Company news'), group: g2 }, module: u => !!u.employee && !can(u, 'announcements'), view: () => <MyAnnouncements /> },
    { item: { to: '/hr/my-documents', icon: <FileSignature size={17} />, label: L('وثائقي للتوقيع', 'My documents'), group: g2 }, module: u => !!u.employee, view: () => <MyDocuments /> },
    { item: { to: '/hr/performance', icon: <Target size={17} />, label: L('الأداء وتقييم 360', 'Performance & 360'), group: g3 }, module: 'performance', view: () => <Performance /> },
    { item: { to: '/hr/training', icon: <GraduationCap size={17} />, label: L('التأهيل والتدريب والتطوير', 'Training & development'), group: g3 }, module: 'training', view: () => route.parts[2] === 'print' && route.parts[3] && /^\d+$/.test(route.parts[4] ?? '') ? <TdPrintPage code={route.parts[3]} id={Number(route.parts[4])} /> : <TrainingApp /> },
    { item: { to: '/hr/my-training', icon: <GraduationCap size={17} />, label: L('تدريبي', 'My training'), group: g2 }, module: u => !!u.employee, view: () => route.parts[2] === 'print' && route.parts[3] && /^\d+$/.test(route.parts[4] ?? '') ? <TdPrintPage me code={route.parts[3]} id={Number(route.parts[4])} /> : <MyTraining /> },
    { item: { to: '/hr/development', icon: <Sprout size={17} />, label: L('التعاقب وخطط التطوير', 'Succession & development'), group: g3 }, module: 'succession', view: () => <Development /> },
    { item: { to: '/hr/tasks', icon: <ListChecks size={17} />, label: L('المهام ومؤشرات الأداء', 'Tasks & KPIs'), group: g3 }, module: 'tasks', view: () => <Work /> },
    { item: { to: '/hr/analytics', icon: <BarChart3 size={17} />, label: L('التحليلات', 'Analytics'), group: g3 }, module: u => can(u, 'employees', 'export'), view: () => <Analytics /> },
    { item: { to: '/hr/settings', icon: <Settings2 size={18} />, label: L('الإعدادات', 'Settings'), group: g4 }, module: u => settingsPages(u).length > 0, view: () => <SettingsHub pages={settingsPages(user)} /> },
    { item: { to: '/hr/account', icon: <UserRound size={18} />, label: L('حسابي', 'My account'), group: g2, hidden: true }, module: () => true, view: () => <MyAccount servicesBase="/hr/my-services" /> },
    { item: { to: '/hr/settings/company', icon: <Building size={18} />, label: L('بيانات الشركة', 'Company data'), group: g4, hidden: true }, section: 'org', module: 'settings', view: () => <CompanySettings /> },
    { item: { to: '/hr/settings/departments', icon: <Network size={18} />, label: L('الإدارات', 'Departments'), group: g4, hidden: true }, section: 'org', module: 'org', view: () => <Departments /> },
    { item: { to: '/hr/settings/users', icon: <UserCog size={18} />, label: L('المستخدمون والأدوار', 'Users & roles'), group: g4, hidden: true }, section: 'org', module: 'users', view: () => <AdminUsers /> },
    { item: { to: '/hr/settings/chains', icon: <GitBranch size={18} />, label: L('سلاسل الاعتماد', 'Approval chains'), group: g4, hidden: true }, section: 'org', module: 'settings', view: () => <Chains /> },
    { item: { to: '/hr/settings/channels', icon: <BellRing size={18} />, label: L('قنوات الإشعار والقوالب', 'Notification channels'), group: g4, hidden: true }, section: 'system', module: 'settings', view: () => <Channels /> },
    { item: { to: '/hr/settings/policies', icon: <Settings2 size={18} />, label: L('سياسات الدوام والإجازات', 'Work & leave policies'), group: g4, hidden: true }, section: 'rules', module: 'policies', view: () => <PolicySettings /> },
    { item: { to: '/hr/settings/tasks', icon: <SlidersHorizontal size={17} />, label: L('سياسة المهام ومؤشرات الأداء', 'Tasks & KPIs policy'), group: g4, hidden: true }, section: 'rules', module: u => can(u, 'settings', 'edit'), view: () => <TaskPolicySettings /> },
    { item: { to: '/hr/settings/performance', icon: <SlidersHorizontal size={17} />, label: L('إعدادات الأداء والتقييم', 'Performance settings'), group: g4, hidden: true }, section: 'rules', module: u => can(u, 'settings', 'edit') && can(u, 'performance'), view: () => <PerformanceSettings /> },
    { item: { to: '/hr/settings/schedules', icon: <CalendarClock size={18} />, label: L('جداول الدوام والورديات', 'Work schedules & shifts'), group: g4, hidden: true }, section: 'rules', module: 'attendance', view: () => <Schedules /> },
    { item: { to: '/hr/settings/branches', icon: <MapPin size={18} />, label: L('الفروع والمناطق الزمنية', 'Branches & time zones'), group: g4, hidden: true }, section: 'org', module: 'attendance', view: () => <Branches /> },
    { item: { to: '/hr/settings/devices', icon: <Nfc size={18} />, label: L('أجهزة الحضور', 'Attendance devices'), group: g4, hidden: true }, section: 'system', module: u => can(u, 'attendance', 'edit'), view: () => <Devices /> },
    { item: { to: '/hr/settings/training', icon: <GraduationCap size={18} />, label: L('إعدادات التدريب والتطوير', 'Training settings'), group: g4, hidden: true }, section: 'rules', module: u => can(u, 'training'), view: () => <TrainingSettings /> },
    { item: { to: '/hr/settings/externals', icon: <HandHeart size={18} />, label: L('إعدادات غير الموظفين والخبراء', 'Non-employee & expert settings'), group: g4, hidden: true }, section: 'rules', module: u => can(u, 'externals'), view: () => <ExternalSettings /> },
    { item: { to: '/hr/settings/pc-agents', icon: <Laptop size={18} />, label: L('وكلاء أجهزة الموظفين', 'Employee computer agents'), group: g4, hidden: true }, section: 'system', module: u => can(u, 'attendance'), view: () => <PcAgentsPage /> },
    { item: { to: '/hr/settings/nfc', icon: <Nfc size={18} />, label: L('إعدادات بوابة الحضور', 'Attendance gate settings'), group: g4, hidden: true }, section: 'system', module: u => can(u, 'attendance'), view: () => <NfcSettings /> },
    { item: { to: '/hr/settings/assistant', icon: <Sparkles size={18} />, label: L('إعدادات المساعد', 'Assistant settings'), group: g4, hidden: true }, section: 'system', module: u => can(u, 'settings'), view: () => <AssistantSettings /> },
    { item: { to: '/hr/settings/space', icon: <MessagesSquare size={18} />, label: L('إعدادات الساحة', 'Space settings'), group: g4, hidden: true }, section: 'system', module: u => can(u, 'settings', 'edit'), view: () => <SpaceSettings /> },
    { item: { to: '/hr/settings/recruitment', icon: <Scale size={18} />, label: L('قواعد التوظيف والمطابقة', 'Recruitment & matching rules'), group: g4, hidden: true }, section: 'rules', module: u => can(u, 'settings') || can(u, 'candidates'), view: () => <RecruitmentSettings /> },
    { item: { to: '/hr/settings/security', icon: <KeyRound size={18} />, label: L('حماية الرواتب', 'Salary protection'), group: g4, hidden: true }, section: 'org', module: u => can(u, 'settings'), view: () => <VaultSettings /> },
    { item: { to: '/hr/settings/documents', icon: <FolderCog size={18} />, label: L('الملفات الإضافية للموظفين', 'Employee documents'), group: g4, hidden: true }, section: 'rules', module: u => can(u, 'settings') && can(u, 'employees'), view: () => <DocumentSettings /> },
    { item: { to: '/hr/settings/violations', icon: <BookOpen size={18} />, label: L('دليل المخالفات', 'Violations catalogue'), group: g4, hidden: true }, section: 'rules', module: 'discipline', view: () => <ViolationSettings /> },
    { item: { to: '/hr/settings/exit', icon: <DoorClosed size={18} />, label: L('إعدادات الخروج', 'Exit settings'), group: g4, hidden: true }, section: 'rules', module: u => can(u, 'settings', 'edit'), view: () => <ExitSettings /> },
    { item: { to: '/hr/settings/permissions', icon: <ShieldCheck size={18} />, label: L('الصلاحيات', 'Permissions'), group: g4, hidden: true }, section: 'org', module: 'users', view: () => <Permissions user={user} /> },
    { item: { to: '/hr/settings/audit', icon: <History size={18} />, label: L('سجل التدقيق', 'Audit log'), group: g4, hidden: true }, section: 'system', module: 'audit', view: () => <AuditLog /> },
    { item: { to: '/hr/settings/backups', icon: <DatabaseBackup size={18} />, label: L('النسخ الاحتياطي', 'Backups'), group: g4, hidden: true }, section: 'system', module: 'settings', view: () => <Backups /> },
    { item: { to: '/hr/settings/codes', icon: <Binary size={18} />, label: L('دليل الترميز', 'Codebook'), group: g4, hidden: true }, section: 'org', module: 'codes',
      view: () => route.parts[3] === 'print' ? <CodebookPrint /> : <Codebook /> },
    { item: { to: '/hr/settings/contracts', icon: <FileSignature size={18} />, label: L('إعدادات العقود والتجديد', 'Contracts settings'), group: g4, hidden: true }, section: 'rules', module: u => can(u, 'settings', 'edit') && can(u, 'contracts'), view: () => <ContractSettings /> },
    { item: { to: '/hr/settings/missions', icon: <Plane size={18} />, label: L('إعدادات المهمات والسفر والمكافآت', 'Missions & bonus settings'), group: g4, hidden: true }, section: 'rules', module: u => can(u, 'settings', 'edit') && can(u, 'missions'), view: () => <MissionSettings /> },
    { item: { to: '/hr/settings/forms', icon: <FileText size={18} />, label: L('النماذج وقالب الطباعة', 'Forms & print template'), group: g4, hidden: true }, section: 'system', module: 'settings', view: () => <Forms /> },
  ]
  const allowed = pages.filter(p => typeof p.module === 'function' ? p.module(user) : can(user, p.module))
  // الصفحة الرئيسية لحساب الشركة = لوحة المتابعة
  const path = route.parts[0] === 'hr' ? '/' + route.parts.join('/') : '/hr'
  const page = [...allowed].sort((a, b) => b.item.to.length - a.item.to.length).find(p => path === p.item.to || path.startsWith(p.item.to + '/'))

  return <Shell items={allowed.map(p => p.item)} user={user} org={user.company ? bi(user.company.short, lang) : ''} sub={L('مركز عمليات الموارد البشرية', 'People Operations Center')}
    linkOf={hrLink} search={{ employee: id => `/hr/employees/${id}`, candidate: id => `/hr/candidates/${id}`, job: () => '/hr/jobs' }}>
    {page?.section && <SettingsBar title={page.item.label} />}
    {page?.view ? page.view() : page ? <Soon title={page.item.label} task={page.task!} /> : <NotAllowed />}
  </Shell>
}

/** ملاحظة الاختبار 43: كل صفحة إعدادات لها شريط «الإعدادات ‹ الصفحة» وزر إغلاق يعيد إلى مركز الإعدادات (Esc أيضاً إن لم تكن نافذة مفتوحة) */
function SettingsBar({ title }: { title: string }) {
  const L = useL(); const lang = useLang()
  useEffect(() => {
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape' && !document.querySelector('[role="dialog"]') && !(e.target as HTMLElement)?.closest?.('input,textarea,select')) navigate('/hr/settings') }
    window.addEventListener('keydown', k); return () => window.removeEventListener('keydown', k)
  }, [])
  return <div className="max-w-[1200px] mx-auto mb-3 flex items-center gap-2 text-[13px]" data-noprint>
    <a href="/hr/settings" className="text-ink-3 hover:text-brand inline-flex items-center gap-1">{lang === 'ar' ? <ArrowRight size={14} /> : <ArrowLeft size={14} />}{L('الإعدادات', 'Settings')}</a>
    <span className="text-ink-3">/</span><span className="font-semibold truncate">{title}</span>
    <a href="/hr/settings" className="ms-auto inline-flex items-center gap-1 rounded-lg border border-line px-2.5 py-1 text-ink-2 hover:bg-sub" aria-label={L('إغلاق الإعدادات', 'Close settings')}><X size={14} />{L('إغلاق', 'Close')}</a>
  </div>
}

function Soon({ title, task }: { title: string; task: string }) {
  const L = useL()
  return <div className="max-w-[1200px] mx-auto space-y-5">
    <PageHead title={title} />
    <div className="bg-surface border border-line rounded-2xl"><Empty title={<span className="flex items-center gap-2 justify-center"><Hammer size={18} className="text-brass" />{L('هذه الوحدة قيد البناء', 'This module is being built')}</span>}>
      {L(`تُسلَّم ضمن المهمة ${task} من خطة العمل. البيانات موجودة وتظهر في لوحة المتابعة.`, `It ships with task ${task} of the plan. Its data already feeds the overview.`)}</Empty></div>
  </div>
}

function NotAllowed() {
  const L = useL()
  return <div className="max-w-[1200px] mx-auto"><div className="bg-surface border border-line rounded-2xl">
    <Empty title={L('هذه الصفحة غير متاحة لك', 'This page is not available to you')} action={<a className="text-brand font-semibold text-[14px]" href="/hr">{L('العودة للوحة المتابعة', 'Back to the overview')}</a>}>
      {L('صلاحيات دورك لا تشمل هذه الوحدة. راجع مدير النظام إذا احتجت إليها.', 'Your role does not include this module. Ask your system administrator if you need it.')}</Empty>
  </div></div>
}
