import { useState } from 'react'
import { BadgeCheck, CalendarRange, Pencil, Plus, Send, XCircle } from 'lucide-react'
import { useL, useLang, bi, fmtDate } from '../../../lib/store'
import { ApiError } from '../../../lib/api'
import { SECTORS, WINDOW_PHASE, useAssess, useAssessments, useInstWindows, useOutcomes, useRevokeAssessment, useSaveWindow, useWindowStatus, type TWindow } from '../../../lib/talent'
import { Badge, Btn, Empty, Field, Modal, Panel, toast } from '../../../ui/kit'
import { DecisionDialog } from '../../../ui/decision'

/** نوافذ التوظيف (29e): حملة لدفعات المؤسسة بتواريخ وقطاعات، ووصول مبكر معلن لجهات شريكة */
export function WindowsTab({ canEdit, canDecide }: { canEdit: boolean; canDecide: boolean }) {
  const L = useL(); const lang = useLang()
  const { data } = useInstWindows()
  const st = useWindowStatus()
  const [form, setForm] = useState<TWindow | 'new' | null>(null)
  const [close, setClose] = useState<TWindow | null>(null)
  if (!data) return <div className="h-32 rounded-2xl border border-line bg-surface animate-pulse" />
  return <div className="space-y-3">
    <div className="flex flex-wrap items-center gap-2"><p className="text-[13px] text-ink-2 flex-1 min-w-[240px]">{L('عند الافتتاح يصل إشعار لكل جهات التوظيف، ويظهر خريجو الدفعات المنشورة ملفاتهم في «اكتشاف المواهب» ضمن النافذة. الجهات الشريكة ترى النافذة قبل البداية بعدد أيام الوصول المبكر، والقاعدة معلنة في صفحة المواهب.', 'At opening every employer is notified and the cohorts’ published graduates appear in «Talent discovery» under the window. Partner employers see it early by the early-access days; the rule is published on the Talent page.')}</p>
      {canEdit && <Btn kind="primary" icon={<Plus size={15} />} onClick={() => setForm('new')}>{L('نافذة جديدة', 'New window')}</Btn>}</div>
    {data.data.length === 0 ? <Panel><Empty title={L('لا نوافذ بعد', 'No windows yet')} /></Panel> :
    <div className="grid gap-3">{data.data.map(w => <article key={w.id} className="rounded-2xl border border-line bg-surface p-4 text-[13px] space-y-1">
      <div className="flex flex-wrap items-center gap-2"><CalendarRange size={16} className="text-brand" /><b className="text-[15px]">{w.title}</b><Badge tone={WINDOW_PHASE[w.phase][1]}>{bi(WINDOW_PHASE[w.phase][0], lang)}</Badge>
        <span className="text-ink-3">{fmtDate(w.starts_on, lang)} — {fmtDate(w.ends_on, lang)}</span><span className="text-ink-3 num">{w.graduates} {L('خريجاً بملفات', 'graduates with profiles')}</span></div>
      {w.description && <p className="text-ink-2">{w.description}</p>}
      <div className="text-ink-3">{w.sectors.map(s => bi(SECTORS[s], lang)).join('، ') || L('كل القطاعات', 'All sectors')}{w.early_days > 0 && <> · {L(`وصول مبكر ${w.early_days} أيام لـ`, `${w.early_days}-day early access for`)} {w.partners.map(p => lang === 'en' ? p.en : p.ar).join('، ')}</>}</div>
      <div className="flex flex-wrap gap-2 pt-1">
        {canEdit && w.status !== 'closed' && <Btn size="sm" icon={<Pencil size={13} />} onClick={() => setForm(w)}>{L('تعديل', 'Edit')}</Btn>}
        {canDecide && w.status === 'draft' && <Btn size="sm" kind="primary" icon={<Send size={13} />} disabled={st.isPending} onClick={() => st.mutateAsync({ id: w.id, status: 'published' }).then(() => toast(L('نُشرت النافذة', 'Window published'))).catch(e => toast(e instanceof ApiError ? e.message : ''))}>{L('نشر', 'Publish')}</Btn>}
        {canDecide && w.status === 'published' && <Btn size="sm" kind="ghost" onClick={() => setClose(w)}>{L('إغلاق النافذة', 'Close window')}</Btn>}
      </div>
    </article>)}</div>}
    {form && <WindowForm w={form === 'new' ? null : form} cohorts={data.cohorts} partners={data.partners} sectors={data.sectors} onClose={() => setForm(null)} />}
    <DecisionDialog open={!!close} onClose={() => setClose(null)} tone="danger" title={L('إغلاق النافذة', 'Close the window')} subject={close?.title} confirmLabel={L('تأكيد', 'Confirm')}
      onConfirm={() => st.mutateAsync({ id: close!.id, status: 'closed' }).then(() => toast(L('أُغلقت النافذة', 'Window closed')))} />
  </div>
}

function WindowForm({ w, cohorts, partners, sectors, onClose }: { w: TWindow | null; cohorts: { id: number; name: string; year: number }[]; partners: { id: number; ar: string; en: string }[]; sectors: string[]; onClose: () => void }) {
  const L = useL(); const lang = useLang()
  const save = useSaveWindow()
  const [v, setV] = useState({ title: w?.title ?? '', description: w?.description ?? '', starts_on: w?.starts_on ?? '', ends_on: w?.ends_on ?? '', cohort_ids: w?.cohort_ids ?? [], sectors: w?.sectors ?? [], early_days: String(w?.early_days ?? 0), partner_ids: w?.partner_ids ?? [] })
  const err = save.error instanceof ApiError ? save.error : null
  const tog = (k: 'cohort_ids' | 'partner_ids', id: number) => setV({ ...v, [k]: v[k].includes(id) ? v[k].filter(x => x !== id) : [...v[k], id] })
  return <Modal open onClose={onClose} width={640} title={w ? L('تعديل النافذة', 'Edit window') : L('نافذة توظيف جديدة', 'New hiring window')} footer={<><Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn>
    <Btn kind="primary" disabled={save.isPending} onClick={() => save.mutateAsync({ id: w?.id, ...v, description: v.description.trim() || undefined, early_days: Number(v.early_days) }).then(() => { toast(L('حُفظت النافذة', 'Window saved')); onClose() }).catch(() => null)}>{L('حفظ', 'Save')}</Btn></>}>
    <div className="space-y-3">
      <Field req label={L('العنوان', 'Title')} error={err?.field('title')}><input className="field" maxLength={160} value={v.title} onChange={e => setV({ ...v, title: e.target.value })} /></Field>
      <Field label={L('وصف للجهات', 'Description for employers')}><textarea className="field" rows={2} maxLength={2000} value={v.description} onChange={e => setV({ ...v, description: e.target.value })} /></Field>
      <div className="grid grid-cols-2 gap-3"><Field req label={L('من', 'From')} error={err?.field('starts_on')}><input type="date" className="field" value={v.starts_on} onChange={e => setV({ ...v, starts_on: e.target.value })} /></Field>
        <Field req label={L('إلى', 'To')} error={err?.field('ends_on')}><input type="date" className="field" value={v.ends_on} onChange={e => setV({ ...v, ends_on: e.target.value })} /></Field></div>
      <Field div req label={L('الدفعات', 'Cohorts')} error={err?.field('cohort_ids')}><div className="flex flex-wrap gap-1.5">{cohorts.map(c => <Chip key={c.id} on={v.cohort_ids.includes(c.id)} onClick={() => tog('cohort_ids', c.id)}>{c.name}</Chip>)}</div></Field>
      <Field div label={L('القطاعات المستهدفة', 'Target sectors')}><div className="flex flex-wrap gap-1.5">{sectors.map(s => <Chip key={s} on={v.sectors.includes(s)} onClick={() => setV({ ...v, sectors: v.sectors.includes(s) ? v.sectors.filter(x => x !== s) : [...v.sectors, s] })}>{bi(SECTORS[s], lang)}</Chip>)}</div></Field>
      <Field label={L('أيام الوصول المبكر للشركاء (0 = بلا)', 'Early-access days for partners (0 = none)')}><input type="number" min={0} max={30} className="field num !w-32" value={v.early_days} onChange={e => setV({ ...v, early_days: e.target.value })} /></Field>
      {Number(v.early_days) > 0 && <Field div req label={L('الجهات الشريكة (تُعلن مع النافذة)', 'Partner employers (published with the window)')} error={err?.field('partner_ids')}><div className="flex flex-wrap gap-1.5 max-h-40 overflow-y-auto">{partners.map(p => <Chip key={p.id} on={v.partner_ids.includes(p.id)} onClick={() => tog('partner_ids', p.id)}>{lang === 'en' ? p.en : p.ar}</Chip>)}</div></Field>}
    </div>
  </Modal>
}

function Chip({ on, onClick, children }: { on: boolean; onClick: () => void; children: React.ReactNode }) {
  return <button type="button" onClick={onClick} aria-pressed={on} className={`h-8 px-3 rounded-full text-[12px] font-semibold border ${on ? 'bg-brand text-on-brand border-brand' : 'bg-surface border-line text-ink-2 hover:bg-sub'}`}>{children}</button>
}

/** لوحة النتائج: لكل دفعة من القائمة حتى الاستمرار 90 يوماً (أرقام مجمّعة) */
export function OutcomesTab() {
  const L = useL()
  const { data } = useOutcomes()
  if (!data) return <div className="h-32 rounded-2xl border border-line bg-surface animate-pulse" />
  if (!data.length) return <Panel><Empty title={L('لا دفعات بعد', 'No cohorts yet')} /></Panel>
  const steps: [keyof typeof data[0], string][] = [['members', L('في القائمة', 'Listed')], ['claimed', L('أنشؤوا ملفات', 'Profiles')], ['verified', L('موثّقون', 'Verified')], ['published', L('منشورة', 'Published')],
    ['intros', L('طلبات تعارف', 'Introductions')], ['accepted', L('تعارفات مقبولة', 'Accepted')], ['hired', L('توظيفات', 'Hired')], ['retained_90', L('استمروا 90 يوماً', 'Retained 90 days')]]
  return <div className="grid gap-3">{data.map(c => { const max = Math.max(1, c.members, c.intros)
    return <Panel key={c.id} title={<span>{c.name} <span className="num text-ink-3 font-normal">{c.year}</span></span>}>
      <ul className="space-y-1.5">{steps.map(([k, t]) => { const n = c[k] as number
        return <li key={k} className="grid grid-cols-[130px_1fr_40px] items-center gap-2 text-[13px]"><span className="text-ink-2">{t}</span>
          <span className="h-2.5 rounded-full bg-sub overflow-hidden"><span className="block h-full rounded-full bg-brand" style={{ width: `${Math.min(100, (100 * n) / max)}%` }} /></span><b className="num text-end">{n}</b></li> })}</ul>
    </Panel> })}</div>
}

/** تقييمات الكفاءة V3: مهارة + درجة + نجاح لخريج موثّق — تظهر شارة «اجتاز تقييم» لجهات التوظيف */
export function AssessmentsTab({ canDecide }: { canDecide: boolean }) {
  const L = useL(); const lang = useLang()
  const { data } = useAssessments()
  const assess = useAssess(); const revoke = useRevokeAssessment()
  const [v, setV] = useState({ profile_id: '', skill: '', score: '', passed: true, assessed_on: new Date().toISOString().slice(0, 10), note: '' })
  const err = assess.error instanceof ApiError ? assess.error : null
  const ok = v.profile_id && v.skill.trim().length >= 2 && v.score !== '' && Number(v.score) >= 0 && Number(v.score) <= 100
  return <div className="space-y-3">
    {canDecide && <Panel title={L('تسجيل تقييم كفاءة', 'Record an assessment')} sub={L('للخريجين الذين وثّقتم مؤهلاتهم. الشارة تظهر عند النجاح فقط.', 'For graduates whose qualification you verified. The badge shows on a pass only.')}>
      <div className="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(170px,1fr))] items-end">
        <Field req label={L('الخريج', 'Graduate')} error={err?.field('profile_id')}><select className="field" value={v.profile_id} onChange={e => setV({ ...v, profile_id: e.target.value })}><option value="">—</option>{data?.graduates.map(g => <option key={g.id} value={g.id}>{g.name}{g.major ? ` — ${g.major}` : ''}</option>)}</select></Field>
        <Field req label={L('المهارة', 'Skill')}><input className="field" maxLength={80} value={v.skill} onChange={e => setV({ ...v, skill: e.target.value })} /></Field>
        <Field req label={L('الدرجة (0–100)', 'Score (0–100)')}><input type="number" min={0} max={100} className="field num" value={v.score} onChange={e => setV({ ...v, score: e.target.value })} /></Field>
        <Field req label={L('التاريخ', 'Date')}><input type="date" className="field" value={v.assessed_on} onChange={e => setV({ ...v, assessed_on: e.target.value })} /></Field>
        <label className="flex items-center gap-2 text-[13px] h-9"><input type="checkbox" checked={v.passed} onChange={e => setV({ ...v, passed: e.target.checked })} />{L('ناجح', 'Passed')}</label>
        <Btn kind="primary" icon={<BadgeCheck size={15} />} disabled={!ok || assess.isPending} onClick={() => assess.mutateAsync({ profile_id: Number(v.profile_id), skill: v.skill.trim(), score: Number(v.score), passed: v.passed, assessed_on: v.assessed_on, note: v.note.trim() || undefined })
          .then(() => { toast(L('سُجّل التقييم', 'Assessment recorded')); setV({ ...v, skill: '', score: '' }) }).catch(() => null)}>{L('تسجيل', 'Record')}</Btn>
      </div>
      {err && !err.field('profile_id') && <div role="alert" className="mt-2 text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.message}</div>}
    </Panel>}
    {data && (data.data.length === 0 ? <Panel><Empty title={L('لا تقييمات بعد', 'No assessments yet')} /></Panel> :
    <Panel pad={false}><table className="tbl w-full"><thead><tr><th>{L('الخريج', 'Graduate')}</th><th>{L('المهارة', 'Skill')}</th><th>{L('الدرجة', 'Score')}</th><th className="hidden sm:table-cell">{L('التاريخ', 'Date')}</th><th /></tr></thead>
      <tbody>{data.data.map(a => <tr key={a.id} className={a.status === 'revoked' ? 'opacity-50' : ''}><td>{a.name}</td><td>{a.skill}</td><td><span className="num">{a.score}</span> {a.passed ? <Badge tone="brand">{L('ناجح', 'Pass')}</Badge> : <Badge tone="neutral">{L('لم ينجح', 'Fail')}</Badge>}</td>
        <td className="hidden sm:table-cell num text-[12px]">{fmtDate(a.assessed_on, lang)}</td>
        <td>{canDecide && a.status === 'valid' ? <button className="text-[12px] text-danger inline-flex items-center gap-1" onClick={() => revoke.mutate(a.id)}><XCircle size={13} />{L('سحب', 'Revoke')}</button> : a.status === 'revoked' ? <span className="text-[12px] text-ink-3">{L('مسحوب', 'Revoked')}</span> : null}</td></tr>)}</tbody></table></Panel>)}
  </div>
}
