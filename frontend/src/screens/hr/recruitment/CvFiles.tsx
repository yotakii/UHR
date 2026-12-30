import { useEffect, useRef, useState } from 'react'
import { Archive, ArchiveRestore, Briefcase, FileText, Loader2, Pencil, Search, Trash2, Upload } from 'lucide-react'
import { useL, useLang, bi, fmtDate } from '../../../lib/store'
import { navigate } from '../../../lib/router'
import { fileUrl } from '../../../lib/console'
import { ApiError } from '../../../lib/api'
import { refetchUploads, uploadCv, useArchiveCvUpload, useCvToJob, useCvUploads, useDeleteCvUpload, useSaveCvUpload, type CvFilters, type CvToJob, type CvUpload, type CvUploadInput, type CvUploadsPage } from '../../../lib/tests'
import { DecisionDialog } from '../../../ui/decision'
import { Avatar, Badge, Btn, Empty, Field, Modal, PageHead, Panel, Seg, toast } from '../../../ui/kit'

/**
 * سير ذاتية من ملفات الشركة (تقرير العميل 1.14): رفع عدة ملفات معاً، مراجعة ما استُخرج منها، بحث في نصها،
 * ثم إضافة السيرة المناسبة إلى شاغر.
 */
export function CvFiles() {
  const L = useL(); const lang = useLang()
  const [f, setF] = useState<CvFilters>({ status: 'active' }); const [q, setQ] = useState('')
  useEffect(() => { const t = setTimeout(() => setF(x => (x.q ?? '') === q.trim() ? x : { ...x, q: q.trim() || undefined, page: undefined }), 350); return () => clearTimeout(t) }, [q])
  const { data, isLoading, isFetching } = useCvUploads(f)
  const archive = useArchiveCvUpload(); const del = useDeleteCvUpload()
  const [up, setUp] = useState(false); const [edit, setEdit] = useState<CvUpload | null>(null); const [job, setJob] = useState<CvUpload | null>(null); const [rm, setRm] = useState<CvUpload | null>(null)
  const set = (p: Partial<CvFilters>) => setF(x => ({ ...x, ...p, page: undefined }))
  const canEdit = !!data?.can.edit

  return <div className="space-y-5">
    <PageHead title={L('سير من ملفات الشركة', 'Company CV files')} sub={L('ارفع السير الموجودة لديكم خارج النظام، ثم ابحث فيها وأضف المناسب منها إلى شاغر.', 'Upload CVs you hold outside the system, search them, and add the right ones to a job.')}
      actions={canEdit && <Btn kind="primary" icon={<Upload size={16} />} onClick={() => setUp(true)}>{L('رفع سير ذاتية', 'Upload CVs')}</Btn>} />
    <Panel>
      <div className="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(180px,1fr))]">
        <label className="relative col-span-full sm:col-span-2"><Search size={16} className="absolute top-1/2 -translate-y-1/2 start-3 text-ink-3" />
          <input className="field !ps-9" value={q} onChange={e => setQ(e.target.value)} placeholder={L('اسم، اختصاص، مهارة، أي كلمة في السيرة…', 'Name, major, skill, any word in the CV…')} aria-label={L('بحث', 'Search')} /></label>
        <select className="field" value={f.degree ?? ''} onChange={e => set({ degree: e.target.value || undefined })} aria-label={L('المؤهل', 'Degree')}>
          <option value="">{L('كل المؤهلات', 'Any degree')}</option>{data?.degrees.map((d, i) => <option key={i} value={i}>{L('على الأقل', 'At least')} {bi(d, lang)}</option>)}</select>
        <select className="field" value={f.years ?? ''} onChange={e => set({ years: e.target.value || undefined })} aria-label={L('الخبرة', 'Experience')}>
          <option value="">{L('أي خبرة', 'Any experience')}</option>{[1, 2, 3, 5, 8, 10].map(y => <option key={y} value={y}>{L(`${y}+ سنوات`, `${y}+ years`)}</option>)}</select>
        <div><Seg value={f.status ?? 'active'} onChange={v => set({ status: v })} options={[{ v: 'active', label: L('نشطة', 'Active') }, { v: 'archived', label: L('مؤرشفة', 'Archived') }]} /></div>
      </div>
    </Panel>
    <Panel title={<span className="flex items-center gap-2">{L('النتائج', 'Results')} {data && <span className="text-[13px] text-ink-3 font-normal num">{data.meta.total}</span>}{isFetching && <Loader2 size={14} className="animate-spin text-brand" />}</span>} pad={false}>
      {isLoading || !data ? <div className="grid place-items-center py-16"><Loader2 className="animate-spin text-brand" /></div>
        : !data.data.length ? <Empty title={f.q || f.degree || f.years ? L('لا نتائج', 'No results') : L('لا سير هنا بعد', 'No CVs here yet')}>{canEdit ? L('ارفع ملفات PDF أو Word أو صوراً، عدة ملفات معاً.', 'Upload PDF, Word or image files, several at once.') : ''}</Empty>
        : <ul className="divide-y divide-line-2">{data.data.map(r => <li key={r.id} className="px-4 py-3 flex flex-wrap items-center gap-x-4 gap-y-2">
          <div className="flex items-center gap-3 min-w-0 flex-1 basis-[240px]"><Avatar size={34} /><div className="min-w-0"><div className="font-semibold truncate">{r.name}</div>
            <div className="text-[12.5px] text-ink-2 truncate">{[r.last_position, r.major, r.city].filter(Boolean).join(' · ') || <span className="text-ink-3">{L('أكمل بيانات السيرة', 'Complete the details')}</span>}</div></div></div>
          <div className="text-[12.5px] text-ink-2 basis-[200px] flex-1 min-w-0">
            <div className="truncate">{[r.degree !== null ? bi(data.degrees[r.degree], lang) : null, r.years !== null ? L(`${r.years} سنوات خبرة`, `${r.years} yrs experience`) : null].filter(Boolean).join(' · ') || '—'}</div>
            <div className="text-ink-3 truncate ltr text-start">{[r.email, r.mobile].filter(Boolean).join(' · ')}</div>
            <div className="text-ink-3 num">{L('رُفعت', 'Uploaded')} {fmtDate(r.at, lang)}{r.by && <> · {bi(r.by, lang)}</>}</div></div>
          <div className="flex flex-wrap items-center gap-1.5">
            {!r.searchable && <Badge tone="warn">{L('لا يُبحث في نصها', 'Text not searchable')}</Badge>}
            {r.candidate && <a href={`/hr/candidates/${r.candidate.id}`}><Badge tone="brand">{L('أُضيفت إلى', 'Added to')} {bi(r.candidate.job, lang)}</Badge></a>}
            {r.file && <a href={fileUrl(r.file.id)} className="inline-flex items-center gap-1 h-8 px-2.5 rounded-lg border border-line text-[12.5px] hover:bg-sub" title={r.file.name}><FileText size={14} />{L('السيرة', 'CV')}</a>}
            {canEdit && <>
              {r.status === 'active' && <Btn size="sm" icon={<Briefcase size={14} />} onClick={() => setJob(r)}>{L('إضافة إلى شاغر', 'Add to a job')}</Btn>}
              <Btn size="sm" kind="ghost" icon={<Pencil size={14} />} onClick={() => setEdit(r)}>{L('تعديل', 'Edit')}</Btn>
              <Btn size="sm" kind="ghost" disabled={archive.isPending} icon={r.status === 'active' ? <Archive size={14} /> : <ArchiveRestore size={14} />} onClick={() => archive.mutate({ id: r.id, restore: r.status === 'archived' }, { onSuccess: () => toast(r.status === 'active' ? L('أُرشفت السيرة', 'CV archived') : L('أُعيد تنشيط السيرة', 'CV restored')), onError: x => toast((x as Error).message) })}>{r.status === 'active' ? L('أرشفة', 'Archive') : L('تنشيط', 'Restore')}</Btn>
              <button type="button" className="p-2 rounded hover:bg-sub text-ink-3 hover:text-danger" onClick={() => setRm(r)} aria-label={L('حذف نهائي', 'Delete permanently')}><Trash2 size={15} /></button></>}
          </div></li>)}</ul>}
      {data && data.meta.pages > 1 && <div className="flex items-center justify-center gap-2 py-3 border-t border-line-2">
        <Btn size="sm" disabled={data.meta.page <= 1} onClick={() => setF(x => ({ ...x, page: String(data.meta.page - 1) }))}>{L('السابق', 'Previous')}</Btn><span className="text-[13px] num">{data.meta.page} / {data.meta.pages}</span>
        <Btn size="sm" disabled={data.meta.page >= data.meta.pages} onClick={() => setF(x => ({ ...x, page: String(data.meta.page + 1) }))}>{L('التالي', 'Next')}</Btn></div>}
    </Panel>
    {up && data && <UploadModal page={data} onClose={() => setUp(false)} />}
    {edit && data && <EditModal r={edit} degrees={data.degrees} onClose={() => setEdit(null)} />}
    {job && data && <JobModal r={job} page={data} onClose={() => setJob(null)} />}
    <DecisionDialog open={!!rm} onClose={() => setRm(null)} tone="danger" title={L('حذف السيرة نهائياً', 'Delete this CV permanently')} subject={<><b>{rm?.name}</b><br />{L('تُحذف البيانات والملف ولا يمكن استعادتهما.', 'The details and the file are deleted and cannot be restored.')}</>}
      confirmLabel={L('حذف نهائي', 'Delete')} onConfirm={() => del.mutateAsync(rm!.id).then(() => toast(L('حُذفت السيرة', 'CV deleted')))} />
  </div>
}

type Item = { file: File; state: 'wait' | 'busy' | 'ok' | 'bad'; msg?: string }
/** رفع متتابع: ملف في كل طلب، فلا يوقف ملف مرفوض بقية الملفات */
function UploadModal({ page, onClose }: { page: CvUploadsPage; onClose: () => void }) {
  const L = useL()
  const [items, setItems] = useState<Item[]>([]); const [ok, setOk] = useState(false); const [busy, setBusy] = useState(false); const [drag, setDrag] = useState(false)
  const input = useRef<HTMLInputElement>(null)
  const add = (l: FileList | null) => { const fs = [...(l ?? [])]; setItems(x => [...x, ...fs.filter(n => !x.some(o => o.file.name === n.name && o.file.size === n.size)).map(file => {
    const ext = file.name.split('.').pop()?.toLowerCase() ?? ''
    return !page.extensions.includes(ext) ? { file, state: 'bad' as const, msg: L('صيغة غير مقبولة', 'Format not accepted') } : file.size > page.max_mb * 1048576 ? { file, state: 'bad' as const, msg: L(`أكبر من ${page.max_mb} ميغابايت`, `Larger than ${page.max_mb} MB`) } : { file, state: 'wait' as const }
  })]) }
  const run = async () => {
    setBusy(true)
    for (const it of items.filter(i => i.state === 'wait')) {
      const put = (p: Partial<Item>) => setItems(x => x.map(o => o.file === it.file ? { ...o, ...p } : o))
      put({ state: 'busy' })
      try { const r = await uploadCv(it.file); put({ state: 'ok', msg: r.name }) } catch (x) { put({ state: 'bad', msg: x instanceof ApiError ? x.field('file') ?? x.field('consent') ?? x.message : L('تعذّر الرفع', 'Upload failed') }) }
    }
    setBusy(false); refetchUploads()
  }
  const wait = items.filter(i => i.state === 'wait').length; const done = items.filter(i => i.state === 'ok').length
  return <Modal open onClose={() => !busy && onClose()} title={L('رفع سير ذاتية', 'Upload CVs')} width={600}
    footer={<><Btn onClick={onClose} disabled={busy}>{done && !wait ? L('إغلاق', 'Close') : L('إلغاء', 'Cancel')}</Btn>{(wait > 0 || busy) && <Btn kind="primary" disabled={!ok || busy} icon={busy ? <Loader2 size={15} className="animate-spin" /> : <Upload size={15} />} onClick={run}>{busy ? L('جارٍ الرفع…', 'Uploading…') : L(`رفع ${wait} ملفات`, `Upload ${wait} files`)}</Btn>}</>}>
    <div className="space-y-4">
      <button type="button" disabled={busy} onClick={() => input.current?.click()} onDragOver={e => { e.preventDefault(); setDrag(true) }} onDragLeave={() => setDrag(false)} onDrop={e => { e.preventDefault(); setDrag(false); if (!busy) add(e.dataTransfer.files) }}
        className={`w-full rounded-xl border-2 border-dashed px-4 py-8 text-center ${drag ? 'border-brand bg-brand-soft' : 'border-line hover:bg-sub'}`}><Upload size={22} className="mx-auto text-brand" />
        <span className="block mt-2 font-semibold text-[14px]">{L('اختر الملفات أو اسحبها إلى هنا', 'Choose files or drop them here')}</span>
        <span className="block text-[12.5px] text-ink-3">{L(`PDF أو Word أو صور، حتى ${page.max_mb} ميغابايت للملف`, `PDF, Word or images, up to ${page.max_mb} MB each`)}</span></button>
      <input ref={input} type="file" multiple className="hidden" accept={page.extensions.map(x => '.' + x).join(',')} onChange={e => { add(e.target.files); e.target.value = '' }} />
      {items.length > 0 && <ul className="max-h-60 overflow-y-auto rounded-lg border border-line-2 divide-y divide-line-2">{items.map((i, n) => <li key={n} className="flex items-center gap-2 px-3 py-2 text-[13px]"><span className="flex-1 min-w-0"><bdi className="block truncate">{i.file.name}</bdi>
        {i.msg && <span className={`block text-[12px] ${i.state === 'bad' ? 'text-danger' : 'text-ink-3'}`}>{i.msg}</span>}</span>
        {i.state === 'busy' ? <Loader2 size={15} className="animate-spin text-brand" /> : i.state === 'ok' ? <Badge tone="brand">{L('رُفع', 'Uploaded')}</Badge> : i.state === 'bad' ? <Badge tone="danger">{L('لم يُرفع', 'Not uploaded')}</Badge>
          : !busy && <button type="button" className="p-1 text-ink-3 hover:text-danger" onClick={() => setItems(x => x.filter(o => o !== i))} aria-label={L('إزالة', 'Remove')}><Trash2 size={14} /></button>}</li>)}</ul>}
      <label className="flex items-start gap-2 text-[13.5px]"><input type="checkbox" className="mt-1 accent-[var(--brand)]" checked={ok} disabled={busy} onChange={e => setOk(e.target.checked)} />{L('أؤكد أن للشركة حق الاحتفاظ بهذه السير واستخدامها في التوظيف.', 'I confirm the company may keep these CVs and use them for hiring.')}</label>
      <p className="text-[12.5px] text-ink-3">{L('يقرأ النظام الاسم ووسائل التواصل والخبرة من الملف ما أمكن؛ راجعها بعد الرفع. السير المصوّرة تُكمل بياناتها يدوياً.', 'The system reads the name, contacts and experience where it can; review them after uploading. Scanned CVs are completed by hand.')}</p>
    </div>
  </Modal>
}

function EditModal({ r, degrees, onClose }: { r: CvUpload; degrees: CvUploadsPage['degrees']; onClose: () => void }) {
  const L = useL(); const lang = useLang(); const save = useSaveCvUpload()
  const [d, setD] = useState<CvUploadInput>({ name: r.name, email: r.email, mobile: r.mobile, city: r.city, major: r.major, last_position: r.last_position, degree_level: r.degree, years_exp: r.years, note: r.note })
  const err = save.error instanceof ApiError ? save.error : null
  const t = (k: 'name' | 'email' | 'mobile' | 'city' | 'major' | 'last_position' | 'note', label: string, ltr = false) => <Field label={label} req={k === 'name'} error={err?.field(k)}><input className={`field ${ltr ? 'ltr text-start' : ''}`} value={d[k] ?? ''} onChange={e => { setD({ ...d, [k]: k === 'name' ? e.target.value : e.target.value || null }); save.reset() }} /></Field>
  return <Modal open onClose={onClose} title={L('بيانات السيرة', 'CV details')} width={620} footer={<><Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn><Btn kind="primary" disabled={!d.name.trim() || save.isPending} onClick={() => save.mutate({ id: r.id, ...d }, { onSuccess: () => { toast(L('حُفظت البيانات', 'Saved')); onClose() }, onError: x => { if (!(x instanceof ApiError)) toast((x as Error).message) } })}>{L('حفظ', 'Save')}</Btn></>}>
    <div className="grid sm:grid-cols-2 gap-3">{t('name', L('الاسم', 'Name'))}{t('last_position', L('آخر مسمى وظيفي', 'Latest job title'))}{t('email', L('البريد', 'Email'), true)}{t('mobile', L('الجوال', 'Mobile'), true)}{t('major', L('الاختصاص', 'Major'))}{t('city', L('المدينة', 'City'))}
      <Field label={L('المؤهل', 'Degree')}><select className="field" value={d.degree_level ?? ''} onChange={e => setD({ ...d, degree_level: e.target.value === '' ? null : Number(e.target.value) })}><option value="">—</option>{degrees.map((x, i) => <option key={i} value={i}>{bi(x, lang)}</option>)}</select></Field>
      <Field label={L('سنوات الخبرة', 'Years of experience')} error={err?.field('years_exp')}><input type="number" min={0} max={60} className="field num" value={d.years_exp ?? ''} onChange={e => setD({ ...d, years_exp: e.target.value === '' ? null : Number(e.target.value) })} /></Field>
      <div className="sm:col-span-2">{t('note', L('ملاحظة', 'Note'))}</div></div>
  </Modal>
}

function JobModal({ r, page, onClose }: { r: CvUpload; page: CvUploadsPage; onClose: () => void }) {
  const L = useL(); const lang = useLang(); const go = useCvToJob()
  const [d, setD] = useState<CvToJob>({ job_id: '', name: r.name, gender: '', email: r.email ?? '', mobile: r.mobile ?? '', degree_level: r.degree ?? '', years_exp: r.years ?? '' }); const [sure, setSure] = useState(false)
  const err = go.error instanceof ApiError ? go.error : null
  const set = (p: Partial<CvToJob>) => { setD(x => ({ ...x, ...p })); setSure(false); if (err) go.reset() }
  const ready = d.job_id !== '' && d.name.trim() && d.gender && /^\S+@\S+\.\S+$/.test(d.email) && d.mobile.trim() && d.degree_level !== '' && d.years_exp !== ''
  return <Modal open onClose={() => !go.isPending && onClose()} title={L('إضافة إلى شاغر', 'Add to a job')} width={620}
    footer={<>{sure ? <Btn onClick={() => setSure(false)} disabled={go.isPending}>{L('رجوع', 'Back')}</Btn> : <Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn>}
      <Btn kind="primary" disabled={!ready || go.isPending} icon={go.isPending ? <Loader2 size={15} className="animate-spin" /> : undefined} onClick={() => sure ? go.mutate({ id: r.id, ...d }, { onSuccess: c => { toast(L('أُضيفت السيرة إلى المتقدمين', 'Added to the applicants')); navigate(`/hr/candidates/${c.candidate_id}`) }, onError: () => setSure(false) }) : setSure(true)}>{sure ? L('تأكيد الإضافة', 'Confirm') : L('متابعة', 'Continue')}</Btn></>}>
    <div className="space-y-4">
      {sure && <div className="rounded-lg bg-warn-soft px-3 py-2 text-[13.5px]">{L('ستُضاف السيرة إلى المتقدمين في مرحلة «الفرز»، وتصل رسالة إلى ', 'The CV joins the applicants at “Screening”, and a message goes to ')}<b className="ltr inline-block">{d.email}</b>{L(' لمتابعة الطلب أو حذف بياناته.', ' to follow the application or erase their data.')}</div>}
      <div className="grid sm:grid-cols-2 gap-3">
        <Field label={L('الشاغر', 'Job')} req error={err?.field('job_id')} className="sm:col-span-2" hint={page.jobs.length ? undefined : L('لا توجد شواغر مفتوحة.', 'There are no open jobs.')}><select className="field" value={d.job_id} onChange={e => set({ job_id: e.target.value ? Number(e.target.value) : '' })}><option value="">{L('اختر…', 'Choose…')}</option>{page.jobs.map(j => <option key={j.id} value={j.id}>{lang === 'ar' ? j.ar : j.en} — {j.code}</option>)}</select></Field>
        <Field label={L('الاسم', 'Name')} req error={err?.field('name')}><input className="field" value={d.name} onChange={e => set({ name: e.target.value })} /></Field>
        <Field label={L('الجنس', 'Gender')} div req error={err?.field('gender')}><Seg value={d.gender} onChange={v => set({ gender: v })} options={[{ v: 'M', label: L('ذكر', 'Male') }, { v: 'F', label: L('أنثى', 'Female') }]} /></Field>
        <Field label={L('البريد', 'Email')} req error={err?.field('email')}><input type="email" className="field ltr text-start" value={d.email} onChange={e => set({ email: e.target.value })} /></Field>
        <Field label={L('الجوال', 'Mobile')} req error={err?.field('mobile')}><input className="field ltr text-start" value={d.mobile} onChange={e => set({ mobile: e.target.value })} /></Field>
        <Field label={L('المؤهل', 'Degree')} req error={err?.field('degree_level')}><select className="field" value={d.degree_level} onChange={e => set({ degree_level: e.target.value === '' ? '' : Number(e.target.value) })}><option value="">—</option>{page.degrees.map((x, i) => <option key={i} value={i}>{bi(x, lang)}</option>)}</select></Field>
        <Field label={L('سنوات الخبرة', 'Years of experience')} req error={err?.field('years_exp')}><input type="number" min={0} max={60} className="field num" value={d.years_exp} onChange={e => set({ years_exp: e.target.value === '' ? '' : Number(e.target.value) })} /></Field></div>
      {err && !Object.keys(err.errors).length && <p role="alert" className="text-[13px] text-danger">{err.message}</p>}
    </div>
  </Modal>
}
