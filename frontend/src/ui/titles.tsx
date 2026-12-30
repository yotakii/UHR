import { useEffect, useRef } from 'react'
import { useL } from '../lib/store'
import type { ApiError } from '../lib/api'

/** تأكيد المسمى الوظيفي عند اختلاف العربية عن الإنكليزية (تقرير العميل 1.4): يظهر بعد تنبيه الخادم فقط */
export function TitleConfirm({ err, on, set }: { err: ApiError | null; on: boolean; set: (v: boolean) => void }) {
  const L = useL(); const box = useRef<HTMLLabelElement>(null); const hit = err?.code === 'title_mismatch'
  // التنبيه قد يقع تحت الجزء الظاهر من النموذج — ننزل إليه مع كل رفض
  useEffect(() => { if (hit) box.current?.scrollIntoView({ block: 'center', behavior: 'smooth' }) }, [err, hit])
  if (!hit && !on) return null
  return <label ref={box} className="sm:col-span-2 flex items-center gap-2 text-[13px] rounded-lg bg-warn-soft px-3 py-2">
    <input type="checkbox" className="accent-[var(--brand)]" checked={on} onChange={v => set(v.target.checked)} />
    {L('راجعت المسمى بالعربية والإنكليزية، وهو صحيح كما هو', 'I checked both titles; they are correct as written')}</label>
}
