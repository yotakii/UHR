import { useState } from 'react'
import { Download, ShieldCheck } from 'lucide-react'
import { useL, useLang, bi } from '../../lib/store'
import { download } from '../../lib/admin'
import { useTalentReport } from '../../lib/talent'
import { Btn, Empty, Panel, Seg } from '../../ui/kit'

/** التقارير المجمّعة (29e): للجهات الرسمية والمانحين — بلا بيانات فردية، والمجموعات الأصغر من k مخفية */
export function Reports() {
  const L = useL(); const lang = useLang()
  const [by, setBy] = useState<'governorate' | 'major'>('governorate')
  const { data } = useTalentReport(by)
  return <div className="space-y-3">
    <div className="flex flex-wrap items-center gap-2">
      <Seg value={by} onChange={setBy} options={[{ v: 'governorate', label: L('حسب المحافظة', 'By governorate') }, { v: 'major', label: L('حسب التخصص', 'By major') }]} />
      <Btn size="sm" icon={<Download size={14} />} onClick={() => void download(`/platform/talent/reports?by=${by}&export=1`, `uhr-talent-report-${by}.xlsx`)}>{L('تصدير Excel', 'Export Excel')}</Btn>
      {data && <span className="text-[12px] text-ink-3 inline-flex items-center gap-1"><ShieldCheck size={13} />{L(`المجموعات الأصغر من ${data.k} مخفية لحماية الخصوصية · إجمالي الملفات المنشورة ${data.total}`, `Groups under ${data.k} are hidden for privacy · ${data.total} published profiles`)}</span>}
    </div>
    {!data ? <div className="h-32 rounded-2xl border border-line bg-surface animate-pulse" /> : data.rows.length === 0 ? <Panel><Empty title={L('لا بيانات بعد', 'No data yet')} /></Panel> :
    <Panel pad={false}><table className="tbl w-full"><thead><tr><th>{by === 'governorate' ? L('المحافظة', 'Governorate') : L('التخصص', 'Major')}</th><th>{L('ملفات منشورة', 'Published')}</th>
      <th className="hidden sm:table-cell">{L('وصلها طلب', 'Got a request')}</th><th className="hidden sm:table-cell">{L('قبلت تعارفاً', 'Accepted')}</th><th>{L('توظيفات', 'Hired')}</th></tr></thead>
      <tbody>{data.rows.map((r, i) => <tr key={i}><td>{bi(r.group, lang)}</td>{r.suppressed ? <td colSpan={4} className="text-ink-3 text-[12px]">{L(`أقل من ${data.k} — مخفي`, `Fewer than ${data.k} — hidden`)}</td>
        : <><td className="num">{r.profiles}</td><td className="num hidden sm:table-cell">{r.with_intro}</td><td className="num hidden sm:table-cell">{r.accepted}</td><td className="num">{r.hired}</td></>}</tr>)}</tbody></table></Panel>}
  </div>
}
