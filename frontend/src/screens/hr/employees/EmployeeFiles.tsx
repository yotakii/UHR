import { useState } from 'react'
import { Fingerprint, Link2, Loader2, PenLine } from 'lucide-react'
import { useL, useLang, fmtDateTime } from '../../../lib/store'
import { fileUrl } from '../../../lib/console'
import { useAskBiometrics, useLinkable, useLinkDoc, useResetBiometrics, type Biometrics } from '../../../lib/employees'
import { DecisionDialog } from '../../../ui/decision'
import { Btn, Empty, Modal, Panel, toast } from '../../../ui/kit'

/**
 * توقيع الموظف وبصمته (ملاحظة 49، وتقرير العميل 1.11): للعرض فقط — يسجّلهما الموظف من حسابه ولمرة واحدة.
 * الموارد البشرية تطلب التسجيل، وتتيح إعادته بسبب مكتوب إن سمح إعداد الشركة.
 */
export function BiometricsPanel({ emp, b, canEdit }: { emp: number; b?: Biometrics; canEdit: boolean }) {
  const L = useL(); const lang = useLang()
  const ask = useAskBiometrics(emp); const reset = useResetBiometrics(emp)
  const [undo, setUndo] = useState<'signature' | 'fingerprint' | null>(null)
  const missing = !b?.signature || !b?.fingerprint_id
  const again = (k: 'signature' | 'fingerprint') => canEdit && b?.can_reset && <button type="button" className="text-[12px] font-semibold text-brand" onClick={() => setUndo(k)}>{L('إتاحة إعادة التسجيل', 'Allow re-recording')}</button>
  return <Panel title={L('توقيع الموظف وبصمته', 'Signature & fingerprint')} sub={b?.at ? L(`سُجّلا ${fmtDateTime(b.at, 'ar')}`, `Recorded ${fmtDateTime(b.at, lang)}`) : L('يسجّلهما الموظف من حسابه، من صفحة «وثائق للتوقيع».', 'Employees record them from their own account, on “Documents to sign”.')}
    action={canEdit && missing && <Btn size="sm" icon={ask.isPending ? <Loader2 size={14} className="animate-spin" /> : <PenLine size={14} />} disabled={ask.isPending || !b?.has_account}
      onClick={() => ask.mutate(undefined, { onSuccess: () => toast(L('أُرسل الطلب إلى الموظف', 'Request sent to the employee')), onError: x => toast((x as Error).message) })}>{L('طلب التسجيل من الموظف', 'Ask the employee')}</Btn>}>
    <div className="grid grid-cols-2 gap-3">
      <div className="rounded-xl border border-line p-3 min-h-[110px] grid place-items-center gap-2 text-center">{b?.signature ? <><img src={b.signature} alt={L('التوقيع', 'Signature')} className="max-h-20 bg-white rounded p-1" />{again('signature')}</> : <span className="text-[12.5px] text-ink-3">{L('لا توقيع', 'No signature')}</span>}</div>
      <div className="rounded-xl border border-line p-3 min-h-[110px] grid place-items-center gap-2 text-center">{b?.fingerprint_id ? <><img src={fileUrl(b.fingerprint_id, true)} alt={L('البصمة', 'Fingerprint')} className="max-h-24 bg-white rounded p-1" />{again('fingerprint')}</> : <span className="text-[12.5px] text-ink-3 inline-flex items-center gap-1"><Fingerprint size={15} />{L('لا بصمة', 'No fingerprint')}</span>}</div>
    </div>
    {canEdit && missing && b && !b.has_account && <p className="text-[12.5px] text-ink-3 mt-2">{L('ليس للموظف حساب بعد؛ أنشئ حسابه من «المستخدمون والأدوار» ليسجّلهما.', 'This employee has no account yet; create it under “Users & roles” first.')}</p>}
    <DecisionDialog open={!!undo} onClose={() => setUndo(null)} tone="danger" reasonRequired title={undo === 'fingerprint' ? L('إتاحة إعادة تسجيل البصمة', 'Allow re-recording the fingerprint') : L('إتاحة إعادة تسجيل التوقيع', 'Allow re-recording the signature')}
      subject={L('يُلغى المسجَّل حالياً، ويصل الموظف إشعار ليسجّله من حسابه. يُحفظ السبب في سجل التدقيق.', 'The current one is cleared and the employee is notified to record it again. The reason is kept in the audit log.')}
      confirmLabel={L('إلغاء المسجَّل', 'Clear it')} onConfirm={reason => reset.mutateAsync({ what: undo!, reason }).then(() => toast(L('أُتيح التسجيل من جديد', 'Re-recording allowed')))} />
  </Panel>
}

/** ربط ملف موجود في النظام بملف الموظف (49): السيرة الذاتية، مستندات الإجازات، توقيعات المباشرة */
export function LinkFileModal({ emp, onClose }: { emp: number; onClose: () => void }) {
  const L = useL(); const lang = useLang()
  const { data, isLoading } = useLinkable(emp, true)
  const link = useLinkDoc(emp)
  return <Modal open onClose={onClose} title={L('ربط ملف من النظام', 'Link a file from the system')} width={560}>
    {isLoading || !data ? <div className="grid place-items-center py-8"><Loader2 className="animate-spin text-brand" /></div> : data.length === 0 ? <Empty title={L('لا ملفات للموظف في النظام', 'No system files for this employee')} /> :
      <ul className="divide-y divide-line-2">{data.map(f => <li key={f.id} className="flex items-center gap-3 py-2.5">
        <div className="flex-1 min-w-0"><div className="font-medium text-[14px]">{lang === 'ar' ? f.ar : f.en}</div><div className="text-[12px] text-ink-3 truncate">{f.name}</div></div>
        <a className="text-[13px] text-brand" href={fileUrl(f.id, true)} target="_blank" rel="noreferrer">{L('عرض', 'View')}</a>
        {f.linked ? <span className="text-[12.5px] text-ink-3">{L('مربوط', 'Linked')}</span> :
          <Btn size="sm" icon={<Link2 size={14} />} disabled={link.isPending} onClick={() => link.mutate({ file_id: f.id, title: lang === 'ar' ? f.ar : f.en }, { onSuccess: () => toast(L('رُبط الملف', 'File linked')), onError: x => toast((x as Error).message) })}>{L('ربط', 'Link')}</Btn>}
      </li>)}</ul>}
  </Modal>
}
