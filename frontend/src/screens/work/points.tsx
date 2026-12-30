import { useMemo, useState } from 'react'
import { Search } from 'lucide-react'
import { useL, useLang, bi } from '../../lib/store'
import { latePoints, usePointsSettings, type Person, type PointsCfg, type Priority } from '../../lib/work'
import { Badge, Btn, Field, Modal } from '../../ui/kit'

export const PRI: Record<Priority, [string, string, 'neutral' | 'info' | 'warn' | 'danger']> = { low: ['منخفضة', 'Low', 'neutral'], normal: ['عادية', 'Normal', 'info'], high: ['عالية', 'High', 'warn'], urgent: ['عاجلة', 'Urgent', 'danger'] }
export const PRIORITIES = Object.keys(PRI) as Priority[]

/** مصدر كل حركة في سجل النقاط (3.4) */
export const POINT_SOURCES: Record<string, [string, string, 'neutral' | 'info' | 'warn' | 'danger' | 'brand' | 'brass']> = {
  task: ['مهمة', 'Task', 'info'], referral: ['ترشيح لوظيفة', 'Job referral', 'brand'], kpi: ['مؤشر أداء', 'KPI', 'info'], review: ['تقييم الأداء', 'Performance review', 'brass'],
  award: ['مكافأة التقييم', 'Review reward', 'brass'], praise: ['شكر من زميل', 'Praise', 'warn'], store: ['متجر المكافآت', 'Rewards store', 'neutral'], other: ['مصدر آخر', 'Other', 'neutral'],
}

/** نص السياسة للقراءة: لماذا لكل أولوية نقاطها، وما يُحتسب عند التأخر، وبقية المصادر */
export function PolicyText({ c }: { c: PointsCfg }) {
  const L = useL(); const lang = useLang(); const pct = Math.round(c.late_factor * 100)
  if (!c.enabled) return <p className="text-[14px]">{L('احتساب النقاط من المهام ومؤشرات الأداء والتقييم متوقف حالياً في شركتك.', 'Points from tasks, KPIs and reviews are currently off in your company.')}</p>
  return <div className="space-y-5 text-[13.5px]">
    <section><h4 className="font-bold text-[14px] mb-2">{L('نقاط المهمة حسب أولويتها', 'Task points by priority')}</h4>
      <p className="text-ink-2 mb-2">{L('كلما زاد أثر المهمة والجهد المطلوب لها زادت نقاطها. يحدد الأولوية من يكلّف بالمهمة.', 'The greater the impact and effort, the more points. The person who assigns the task sets its priority.')}</p>
      <ul className="divide-y divide-line-2 border border-line rounded-xl">{PRIORITIES.map(p => <li key={p} className="p-3 flex flex-wrap items-start gap-x-3 gap-y-1">
        <Badge tone={PRI[p][2]}>{L(PRI[p][0], PRI[p][1])}</Badge><p className="flex-1 min-w-[180px]">{bi({ ar: c.about[p].ar, en: c.about[p].en || c.about[p].ar }, lang)}</p>
        <div className="text-end"><div className="font-bold text-brand num">+{c.task[p]}</div>{pct < 100 && <div className="text-[12px] text-ink-3">{L('عند التأخر', 'If late')} <span className="num">{latePoints(c, p)}</span></div>}</div></li>)}</ul></section>
    <section><h4 className="font-bold text-[14px] mb-1">{L('التسليم بعد الموعد', 'Late delivery')}</h4>
      <p className="text-ink-2">{pct >= 100 ? L('لا تنقص النقاط عند التأخر.', 'Late delivery does not reduce the points.')
        : pct === 0 ? L('المهمة المسلَّمة بعد موعدها لا تمنح نقاطاً.', 'A task delivered late earns no points.')
          : L(`يُحتسب ${pct}% من نقاط المهمة إذا سلّمها الموظف بعد موعدها، ويُحذف الكسر. العبرة بيوم التسليم لا بيوم الاعتماد.`, `${pct}% of the points count if the task is delivered after its due date, rounded down. The delivery day counts, not the approval day.`)}</p></section>
    <section><h4 className="font-bold text-[14px] mb-1">{L('مؤشرات الأداء والتقييم', 'KPIs and reviews')}</h4>
      <ul className="list-disc ps-5 space-y-1 text-ink-2">
        <li>{L(`تحقيق هدف المؤشر الفردي كاملاً: ${c.kpi_met} نقطة، وبلوغ ${c.exceed_pct}% منه فأكثر: ${c.kpi_exceed} نقطة، مرة واحدة لكل فترة.`, `Individual KPI target reached: ${c.kpi_met} points; ${c.exceed_pct}% or more: ${c.kpi_exceed} points, once per period.`)}</li>
        <li>{L(`نتيجة التقييم المعتمد: أداء عالٍ ${c.review.high}، متوسط ${c.review.mid}، منخفض ${c.review.low}.`, `Approved review result: high ${c.review.high}, medium ${c.review.mid}, low ${c.review.low}.`)}</li></ul></section>
    <p className="text-ink-3">{L('تُضاف كذلك نقاط ترشيح الأشخاص للوظائف وشكر الزملاء، ويظهر مصدر كل حركة في «سجل النقاط» ضمن صفحة المكافآت.', 'Job referrals and praise also add points. The source of every movement is shown in the points log on the rewards page.')}</p>
  </div>
}

export function PolicyModal({ onClose }: { onClose: () => void }) {
  const L = useL(); const { data } = usePointsSettings(true)
  return <Modal open onClose={onClose} width={640} title={L('كيف تُحسب النقاط؟', 'How are points calculated?')} footer={<Btn onClick={onClose}>{L('إغلاق', 'Close')}</Btn>}>{data ? <PolicyText c={data.data} /> : null}</Modal>
}

/** اختيار موظف أو أكثر (3.6) */
export function Assignees({ people, me, value, onChange, error }: { people: Person[]; me: number | null; value: number[]; onChange: (v: number[]) => void; error?: string }) {
  const L = useL(); const lang = useLang(); const [q, setQ] = useState('')
  const rows = useMemo(() => { const s = q.trim().toLowerCase(); return s ? people.filter(p => `${p.ar} ${p.en} ${p.code}`.toLowerCase().includes(s)) : people }, [people, q])
  const ids = rows.map(p => p.id); const all = ids.length > 0 && ids.every(i => value.includes(i))
  const flip = (id: number) => onChange(value.includes(id) ? value.filter(x => x !== id) : [...value, id])
  const box = (id: number, label: string, code?: string) => <label key={id} className="flex items-center gap-2 px-3 py-2 text-[13.5px] hover:bg-sub cursor-pointer">
    <input type="checkbox" className="size-4 accent-[var(--primary)]" checked={value.includes(id)} onChange={() => flip(id)} /><span className="flex-1 min-w-0 truncate">{label}</span>{code && <span className="text-[12px] text-ink-3 num">{code}</span>}</label>
  return <Field label={L('المكلَّفون', 'Assignees')} req div className="sm:col-span-2" error={error}
    hint={value.length > 1 ? L(`عدد المختارين: ${value.length}. لكل موظف نسخته من المهمة، ويُعتمد إنجازه ونقاطه على حدة.`, `Selected: ${value.length}. Each employee gets their own copy, approved and rewarded separately.`) : undefined}>
    <div className="rounded-xl border border-line overflow-hidden">
      {people.length > 0 && <div className="flex items-center gap-2 p-2 border-b border-line-2"><label className="relative flex-1"><Search size={14} className="absolute top-1/2 -translate-y-1/2 start-3 text-ink-3" />
        <input className="field !ps-9" value={q} onChange={e => setQ(e.target.value)} placeholder={L('بحث بالاسم أو الرقم', 'Search by name or number')} /></label>
        {rows.length > 1 && <Btn size="sm" onClick={() => onChange(all ? value.filter(x => !ids.includes(x)) : [...new Set([...value, ...ids])])}>{all ? L('إلغاء الكل', 'Clear all') : L('اختيار الكل', 'Select all')}</Btn>}</div>}
      <div className="max-h-48 overflow-y-auto">{me && !q && box(me, L('أنا (مهمة خاصة)', 'Me (own task)'))}{rows.map(p => box(p.id, lang === 'ar' ? p.ar : p.en, p.code))}
        {!rows.length && (q || !me) && <p className="p-3 text-[13px] text-ink-3">{L('لا نتائج', 'No results')}</p>}</div>
    </div></Field>
}
