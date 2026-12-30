import { useEffect, useState } from 'react'
import { Eye, Loader2, RotateCcw } from 'lucide-react'
import { useL } from '../../lib/store'
import { ApiError } from '../../lib/api'
import { href } from '../../lib/router'
import { latePoints, usePointsSettings, useSavePoints, type PointsCfg } from '../../lib/work'
import { Badge, Btn, Field, Modal, PageHead, Panel, Seg, toast } from '../../ui/kit'
import { PolicyText, PRI, PRIORITIES } from '../work/points'

/** سياسة المهام ومؤشرات الأداء والنقاط (تقرير الاختبار V.01: 1.13، 3.1–3.5) */
export function TaskPolicySettings() {
  const L = useL(); const q = usePointsSettings(true); const save = useSavePoints()
  const [v, setV] = useState<PointsCfg | null>(null); const [view, setView] = useState(false)
  useEffect(() => { if (q.data && !v) setV(q.data.data) }, [q.data, v])
  if (!q.data || !v) return <div className="grid place-items-center py-24"><Loader2 className="animate-spin text-brand" /></div>
  const e = save.error instanceof ApiError ? save.error : null
  const set = (x: Partial<PointsCfg>) => setV({ ...v, ...x })
  const num = (label: string, val: number, fn: (n: number) => void, max = 1000, key = '', hint?: string) => <Field label={label} hint={hint} error={key ? e?.field(key) : undefined}>
    <input type="number" min={0} max={max} className="field num ltr text-start" value={val} onChange={x => fn(Number(x.target.value))} /></Field>
  const yes = (val: boolean, fn: (b: boolean) => void) => <Seg value={val ? 'on' : 'off'} onChange={x => fn(x === 'on')} options={[{ v: 'on', label: L('نعم', 'Yes') }, { v: 'off', label: L('لا', 'No') }]} />
  return <div className="max-w-[960px] mx-auto space-y-5">
    <PageHead title={L('سياسة المهام ومؤشرات الأداء', 'Tasks & KPIs policy')} sub={L('من يكلّف بالمهام، وكم نقطة تمنح ولماذا، وما أثر التأخر. تظهر هذه السياسة للموظفين في صفحة المهام.', 'Who assigns tasks, how many points they earn and why, and what a delay costs. Employees see this policy on the tasks page.')}
      actions={<><Btn icon={<Eye size={15} />} onClick={() => setView(true)}>{L('كما يراها الموظف', 'As employees see it')}</Btn><Btn icon={<RotateCcw size={15} />} onClick={() => setV(q.data!.defaults)}>{L('القيم الافتراضية', 'Defaults')}</Btn>
        <Btn kind="primary" disabled={save.isPending} onClick={() => save.mutate(v, { onSuccess: () => toast(L('حُفظت السياسة', 'Policy saved')), onError: x => toast((x as Error).message) })}>{L('حفظ', 'Save')}</Btn></>} />
    <Panel title={L('قواعد التكليف', 'Assignment rules')}><div className="grid gap-4 [grid-template-columns:repeat(auto-fill,minmax(260px,1fr))]">
      <Field label={L('من يضيف مهمة لنفسه؟', 'Who can add a task for themselves?')} div hint={L('المدراء: كل من يملك صلاحية تكليف غيره.', 'Managers: anyone allowed to assign others.')}><Seg value={v.self_tasks} onChange={x => set({ self_tasks: x })}
        options={[{ v: 'managers', label: L('المدراء', 'Managers') }, { v: 'everyone', label: L('الجميع', 'Everyone') }, { v: 'none', label: L('لا أحد', 'Nobody') }]} /></Field>
      <Field label={L('المهمة الخاصة تمنح نقاطاً؟', 'Do own tasks earn points?')} div hint={L('لا يعتمدها شخص آخر، لذلك لا تمنح نقاطاً افتراضياً.', 'Nobody else approves them, so they earn none by default.')}>{yes(v.self_points, b => set({ self_points: b }))}</Field>
      <Field label={L('الموعد النهائي إلزامي؟', 'Is a due date required?')} div hint={L('المهمة بلا موعد لا يُحسب عليها تأخر.', 'Without a due date, a task can never be late.')}>{yes(v.due_required, b => set({ due_required: b }))}</Field>
      <Field label={L('احتساب النقاط من الأداء', 'Points from performance')} div hint={L('المهام ومؤشرات الأداء ونتيجة التقييم.', 'Tasks, KPIs and review results.')}>{yes(v.enabled, b => set({ enabled: b }))}</Field>
    </div></Panel>
    <Panel title={L('نقاط الأولوية وسببها', 'Priority points and why')}><div className="space-y-4">{PRIORITIES.map(p => <div key={p} className="grid gap-3 md:grid-cols-[150px_1fr_1fr] items-start border-b border-line-2 pb-4 last:border-0 last:pb-0">
      <div className="space-y-2"><Badge tone={PRI[p][2]}>{L(PRI[p][0], PRI[p][1])}</Badge>{num(L('النقاط', 'Points'), v.task[p], n => set({ task: { ...v.task, [p]: n } }), 1000, `task.${p}`)}</div>
      {(['ar', 'en'] as const).map(l => <Field key={l} label={l === 'ar' ? L('متى تُستخدم ولماذا هذه النقاط (بالعربية)', 'When to use it and why (Arabic)') : L('بالإنكليزية', 'English')} error={e?.field(`about.${p}.${l}`)}>
        <textarea className={`field min-h-20 ${l === 'en' ? 'ltr' : ''}`} dir={l === 'ar' ? 'rtl' : 'ltr'} maxLength={300} value={v.about[p][l]} onChange={x => set({ about: { ...v.about, [p]: { ...v.about[p], [l]: x.target.value } } })} /></Field>)}</div>)}</div></Panel>
    <Panel title={L('التسليم بعد الموعد', 'Late delivery')}><div className="grid gap-4 sm:grid-cols-[240px_1fr] items-start">
      {num(L('ما يُحتسب من النقاط (%)', 'Share of points that counts (%)'), Math.round(v.late_factor * 100), n => set({ late_factor: Math.min(100, Math.max(0, n)) / 100 }), 100, 'late_factor', L('100 = بلا خصم، 0 = بلا نقاط', '100 = no reduction, 0 = no points'))}
      <div><div className="text-[12.5px] text-ink-3 mb-2">{L('النتيجة لكل أولوية (في الموعد ← بعد الموعد)', 'Result per priority (on time → late)')}</div><div className="flex flex-wrap gap-2">{PRIORITIES.map(p => <span key={p} className="rounded-xl border border-line px-3 py-2 text-[13px]">{L(PRI[p][0], PRI[p][1])}: <b className="num">{v.task[p]}</b> {L('←', '→')} <b className="num text-danger">{latePoints(v, p)}</b></span>)}</div></div></div></Panel>
    <Panel title={L('مؤشرات الأداء الفردية', 'Individual KPIs')}><div className="grid gap-4 sm:grid-cols-3">
      {num(L('نقاط تحقيق الهدف (100%)', 'Points at 100%'), v.kpi_met, n => set({ kpi_met: n }), 1000, 'kpi_met')}{num(L('نقاط تجاوز الهدف', 'Points when exceeded'), v.kpi_exceed, n => set({ kpi_exceed: n }), 1000, 'kpi_exceed')}{num(L('يُعد متجاوزاً عند (%)', 'Exceeded from (%)'), v.exceed_pct, n => set({ exceed_pct: n }), 200, 'exceed_pct')}</div></Panel>
    <Panel title={L('نتيجة التقييم المعتمد', 'Approved review result')}><div className="grid gap-4 sm:grid-cols-3">
      {num(L('أداء عالٍ', 'High'), v.review.high, n => set({ review: { ...v.review, high: n } }), 5000, 'review.high')}{num(L('متوسط', 'Medium'), v.review.mid, n => set({ review: { ...v.review, mid: n } }), 5000, 'review.mid')}{num(L('منخفض', 'Low'), v.review.low, n => set({ review: { ...v.review, low: n } }), 5000, 'review.low')}</div></Panel>
    <Panel title={L('مصادر أخرى للنقاط', 'Other point sources')}><ul className="text-[13.5px] space-y-1.5">
      <li>{L('ترشيح الأشخاص للوظائف:', 'Job referrals:')} <a className="text-brand underline" href={href('/hr/settings/recruitment')}>{L('قواعد التوظيف والمطابقة', 'Recruitment & matching rules')}</a></li>
      <li>{L('شكر الزملاء:', 'Praise:')} <a className="text-brand underline" href={href('/hr/settings/space')}>{L('إعدادات الساحة', 'Space settings')}</a></li></ul></Panel>
    {view && <Modal open onClose={() => setView(false)} width={640} title={L('كيف تُحسب النقاط؟', 'How are points calculated?')} footer={<Btn onClick={() => setView(false)}>{L('إغلاق', 'Close')}</Btn>}><PolicyText c={v} /></Modal>}
  </div>
}
