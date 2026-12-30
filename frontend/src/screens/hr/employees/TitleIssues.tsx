import { useState } from 'react'
import { AlertTriangle, Loader2 } from 'lucide-react'
import { useL } from '../../../lib/store'
import { ApiError } from '../../../lib/api'
import { useConfirmTitle, useFixTitle, useTitleIssues, type TitleIssue } from '../../../lib/employees'
import { Btn, Modal, toast } from '../../../ui/kit'

/** المسميات الوظيفية غير المتطابقة بين العربية والإنكليزية (تقرير العميل 1.4): تنبيه فوق القائمة، والتصحيح من النافذة نفسها */
export function TitleIssues() {
  const L = useL()
  const { data } = useTitleIssues()
  const [open, setOpen] = useState(false)
  if (!data || (!data.data.length && !open)) return null
  const n = data.data.length
  return <>
    <button type="button" onClick={() => setOpen(true)} className="w-full mb-4 flex items-center gap-2 rounded-lg bg-warn-soft text-warn px-3 py-2.5 text-[13.5px] text-start">
      <AlertTriangle size={16} className="shrink-0" /><span className="flex-1">{L(`مسميات وظيفية لا تتطابق فيها العربية مع الإنكليزية: ${n}`, `Job titles whose Arabic and English do not match: ${n}`)}</span><b>{L('مراجعة', 'Review')}</b></button>
    {open && <Modal open onClose={() => setOpen(false)} title={L('مراجعة المسميات الوظيفية', 'Review job titles')} width={720} footer={<Btn onClick={() => setOpen(false)}>{L('إغلاق', 'Close')}</Btn>}>
      {n === 0 ? <p className="text-[14px] text-ink-2 py-6 text-center">{L('كل المسميات متطابقة.', 'All titles match.')}</p> : <ul className="divide-y divide-line-2">{data.data.map(i => <Row key={`${i.kind}-${i.id}-${i.title_en}`} i={i} edit={data.can_edit} />)}</ul>}
    </Modal>}
  </>
}

function Row({ i, edit }: { i: TitleIssue; edit: boolean }) {
  const L = useL()
  const fix = useFixTitle(); const keep = useConfirmTitle()
  // اقتراح الدليل أو الترجمة الأكثر استخداماً مسمى كامل يُملأ مباشرة؛ أما كلمة الاختصاص فتُذكر في الرسالة فقط
  const [ar, setAr] = useState(i.suggest_ar ?? i.title_ar); const [en, setEn] = useState(i.reason === 'terms' ? i.title_en : i.suggest_en)
  const err = fix.error instanceof ApiError ? fix.error : null
  const kind = { employee: L('موظف', 'Employee'), job: L('شاغر', 'Job'), code: L('دليل الترميز', 'Codebook') }[i.kind]
  return <li className="py-3 space-y-2">
    <div className="text-[14px]"><span className="text-ink-3 text-[12.5px]">{kind} · </span><b>{i.label}</b><div>{i.title_ar} <span className="text-ink-3">/</span> <span className="ltr inline-block">{i.title_en}</span></div></div>
    <p className="text-[12.5px] text-warn">{i.message}</p>
    {i.kind === 'employee' && edit ? <div className="grid sm:grid-cols-[1fr_1fr_auto] gap-2 items-start">
      <input className="field !h-9" value={ar} onChange={e => { setAr(e.target.value); fix.reset() }} aria-label={L('المسمى بالعربية', 'Arabic title')} />
      <input className="field !h-9 ltr text-start" value={en} onChange={e => { setEn(e.target.value); fix.reset() }} aria-label={L('المسمى بالإنكليزية', 'English title')} />
      <Btn size="sm" kind="primary" disabled={fix.isPending || !ar.trim() || !en.trim() || (ar.trim() === i.title_ar && en.trim() === i.title_en)} icon={fix.isPending ? <Loader2 size={14} className="animate-spin" /> : undefined}
        onClick={() => fix.mutate({ id: i.id, title_ar: ar.trim(), title_en: en.trim() }, { onSuccess: () => toast(L('صُحّح المسمى', 'Title corrected')) })}>{L('تصحيح', 'Correct')}</Btn>
      {err && <p role="alert" className="sm:col-span-3 text-[12.5px] text-danger">{err.field('title_en') ?? err.message}</p>}
    </div> : i.kind !== 'employee' && <a href={i.kind === 'job' ? '/hr/jobs' : '/hr/settings/codes?tab=lists&list=jobs'} className="text-brand text-[13px] font-semibold">{i.kind === 'job' ? L('فتح الشواغر', 'Open jobs') : L('فتح دليل الترميز', 'Open the codebook')}</a>}
    {edit && <button type="button" disabled={keep.isPending} className="block text-[12.5px] text-ink-2 underline" onClick={() => keep.mutate({ kind: i.kind, id: i.id }, { onError: x => toast((x as Error).message) })}>{L('المسمى صحيح كما هو', 'The title is correct as written')}</button>}
  </li>
}
