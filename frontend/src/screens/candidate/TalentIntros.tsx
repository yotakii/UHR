import { useEffect, useRef, useState } from 'react'
import { Ban, Briefcase, Check, Handshake, MapPin, Wallet, X } from 'lucide-react'
import { useL, useLang, bi, fmtDate } from '../../lib/store'
import { useRoute } from '../../lib/router'
import { ApiError } from '../../lib/api'
import { CONTRACTS, INTRO_STATUS, useAcceptIntro, useBlockCompany, useDeclineIntro, useInboxIntros, type IntroRow } from '../../lib/talent'
import { Badge, Btn, Field, Modal, Panel, Seg, toast } from '../../ui/kit'
import { CompanyLogo } from '../public/parts'

/** «طلبات التعارف» لصاحب الملف (29b): القبول يكشف هويتك لتلك الجهة وحدها ويضيف طلباً في «طلباتي»، الاعتذار برمز سبب، وحظر جهة */
export function TalentIntros({ phone }: { phone: string | null }) {
  const L = useL(); const lang = useLang()
  const route = useRoute()
  const { data } = useInboxIntros()
  const [acc, setAcc] = useState<IntroRow | null>(null); const [dec, setDec] = useState<IntroRow | null>(null)
  const block = useBlockCompany()
  const ref = useRef<HTMLElement>(null)
  useEffect(() => { if (route.query.tab === 'intros' && data) ref.current?.scrollIntoView({ block: 'start', behavior: 'smooth' }) }, [route.query.tab, data])
  const open = data?.intros.filter(i => ['sent', 'viewed'].includes(i.status)) ?? []
  const done = data?.intros.filter(i => !['sent', 'viewed'].includes(i.status)) ?? []
  const fail = (e: unknown) => toast(e instanceof ApiError ? e.message : L('تعذّر التنفيذ', 'Could not complete'))
  return <section ref={ref} id="intros">
    <Panel title={<span className="inline-flex items-center gap-2"><Handshake size={17} className="text-brand" />{L('طلبات التعارف', 'Introduction requests')}{open.length > 0 && <Badge tone="brass">{open.length}</Badge>}</span>}
      sub={L('جهات توظيف اطّلعت على ملفك دون هويتك وتريد التعارف. لا تنكشف هويتك إلا لجهة تقبل طلبها.', 'Employers who saw your profile anonymously and want to meet. Your identity is revealed only to an employer you accept.')}>
      {!data ? null : data.intros.length === 0 ? <p className="text-[14px] text-ink-3">{L('لا طلبات بعد. ملف منشور ومكتمل يزيد فرص وصولها.', 'No requests yet. A complete, published profile improves your chances.')}</p> :
      <div className="space-y-3">
        {[...open, ...done].map(i => <article key={i.id} className={`rounded-xl border p-4 ${['sent', 'viewed'].includes(i.status) ? 'border-brand/40' : 'border-line opacity-90'}`}>
          <div className="flex flex-wrap items-start gap-3">
            {i.company && <CompanyLogo c={i.company} size={44} />}
            <div className="flex-1 min-w-[200px]">
              <div className="flex flex-wrap items-center gap-2"><b>{i.company ? bi(i.company.name, lang) : '—'}</b><Badge tone={INTRO_STATUS[i.status][1]}>{i.status === 'viewed' ? L('بانتظار ردك', 'Awaiting your reply') : bi(INTRO_STATUS[i.status][0], lang)}</Badge></div>
              <div className="text-[13px] text-ink-2 flex flex-wrap gap-x-3 gap-y-0.5 mt-0.5">
                <span className="inline-flex items-center gap-1"><Briefcase size={13} />{i.job ? bi(i.job.title, lang) : ''} · {bi(CONTRACTS[i.contract], lang)}</span>
                <span className="inline-flex items-center gap-1"><Wallet size={13} /><span className="num ltr">{i.salary_min.toLocaleString('en')}–{i.salary_max.toLocaleString('en')} {i.currency}</span> {L('شهرياً', 'monthly')}</span>
                {i.governorate && <span className="inline-flex items-center gap-1"><MapPin size={13} />{bi(i.governorate, lang)}</span>}
                {i.start_on && <span>{L('البدء', 'Start')} {fmtDate(i.start_on, lang)}</span>}
              </div>
              <p className="text-[14px] mt-2 whitespace-pre-line">{i.message}</p>
              {['sent', 'viewed'].includes(i.status) && <p className="text-[12px] text-ink-3 mt-1">{L('الرد قبل', 'Reply by')} {fmtDate(i.expires_at, lang)}</p>}
              {i.status === 'accepted' && <p className="text-[12px] text-brand mt-1">{L('قبلت — أصبح طلبك لدى الجهة في «طلباتي»، وستتواصل معك.', 'Accepted — your application with this employer is in «My applications», and they will contact you.')} <a href="/my" className="underline">{L('طلباتي', 'My applications')}</a></p>}
            </div>
          </div>
          {['sent', 'viewed'].includes(i.status) && <div className="flex flex-wrap gap-2 mt-3 justify-end">
            <Btn size="sm" kind="ghost" icon={<Ban size={14} />} onClick={() => i.company && block.mutateAsync({ company_id: i.company.id, block: true }).then(() => toast(L('حُظرت الجهة ولن ترى ملفك', 'The employer is blocked and can no longer see your profile'))).catch(fail)}>{L('حظر هذه الجهة', 'Block this employer')}</Btn>
            <Btn size="sm" icon={<X size={14} />} onClick={() => setDec(i)}>{L('اعتذار', 'Decline')}</Btn>
            <Btn size="sm" kind="primary" icon={<Check size={14} />} onClick={() => setAcc(i)}>{L('قبول التعارف', 'Accept')}</Btn></div>}
        </article>)}
        {data.blocked.length > 0 && <div className="text-[13px] text-ink-2"><b>{L('جهات محظورة:', 'Blocked employers:')}</b> {data.blocked.map(b => <span key={b.id} className="inline-flex items-center gap-1 me-3">{bi(b.name, lang)}
          <button className="text-brand underline" onClick={() => block.mutateAsync({ company_id: b.id, block: false }).catch(fail)}>{L('إلغاء الحظر', 'Unblock')}</button></span>)}</div>}
      </div>}
    </Panel>
    {acc && <AcceptModal i={acc} phone={phone} onClose={() => setAcc(null)} />}
    {dec && data && <DeclineModal i={dec} codes={data.decline_codes} onClose={() => setDec(null)} />}
  </section>
}

function AcceptModal({ i, phone, onClose }: { i: IntroRow; phone: string | null; onClose: () => void }) {
  const L = useL(); const lang = useLang()
  const acc = useAcceptIntro()
  const [gender, setGender] = useState<'M' | 'F' | ''>(''); const [ph, setPh] = useState(phone ?? ''); const [sure, setSure] = useState(false)
  const err = acc.error instanceof ApiError ? acc.error : null
  return <Modal open onClose={onClose} width={520} title={L('قبول طلب التعارف', 'Accept the introduction')} footer={<>
    <Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn>
    {!sure ? <Btn kind="primary" disabled={!gender || ph.trim().length < 7} onClick={() => setSure(true)}>{L('متابعة', 'Continue')}</Btn>
      : <Btn kind="primary" disabled={acc.isPending} onClick={() => acc.mutateAsync({ id: i.id, gender: gender as 'M' | 'F', phone: ph.trim() }).then(() => { toast(L('قُبل التعارف — أُرسل ملفك للجهة', 'Accepted — your profile was shared with the employer')); onClose() }).catch(() => setSure(false))}>{L('تأكيد القبول', 'Confirm')}</Btn>}</>}>
    <div className="space-y-3 text-[14px]">
      <p>{L('عند القبول تحصل', 'On acceptance')} <b>{i.company ? bi(i.company.name, lang) : ''}</b> {L('وحدها على اسمك وجوالك وبريدك وسيرتك، ويُفتح لك طلب على وظيفة', 'alone receives your name, phone, email and CV, and an application opens for')} «{i.job ? bi(i.job.title, lang) : ''}» {L('تتابعه من «طلباتي».', 'which you follow from «My applications».')}</p>
      <Field div req label={L('الجنس', 'Gender')} hint={L('يُستخدم في نماذج الجهة الرسمية فقط، ولا يدخل في أي ترتيب.', 'Used only in the employer’s official forms, never in ranking.')} error={err?.field('gender')}>
        <Seg value={gender || ('' as 'M')} onChange={v => { setGender(v); setSure(false) }} options={[{ v: 'M', label: L('ذكر', 'Male') }, { v: 'F', label: L('أنثى', 'Female') }]} /></Field>
      <Field req label={L('رقم الجوال للتواصل', 'Mobile for contact')} error={err?.field('phone')}><input className="field ltr text-start" value={ph} maxLength={30} onChange={e => { setPh(e.target.value); setSure(false) }} /></Field>
      {sure && <div className="rounded-lg bg-brand-soft/50 border border-brand/30 px-3 py-2 text-[13px]">{L('تأكيد أخير: ستنكشف هويتك لهذه الجهة.', 'Final check: your identity will be revealed to this employer.')}</div>}
      {err && !err.field('gender') && !err.field('phone') && <div role="alert" className="text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.message}</div>}
    </div>
  </Modal>
}

function DeclineModal({ i, codes, onClose }: { i: IntroRow; codes: { key: string; ar: string; en: string }[]; onClose: () => void }) {
  const L = useL(); const lang = useLang()
  const dec = useDeclineIntro()
  const [code, setCode] = useState(''); const [note, setNote] = useState('')
  const err = dec.error instanceof ApiError ? dec.error : null
  return <Modal open onClose={onClose} width={480} title={L('الاعتذار عن طلب التعارف', 'Decline the introduction')} footer={<>
    <Btn onClick={onClose}>{L('إلغاء', 'Cancel')}</Btn>
    <Btn kind="danger" disabled={!code || (code === 'other' && !note.trim()) || dec.isPending} onClick={() => dec.mutateAsync({ id: i.id, code, note: note.trim() || undefined }).then(() => { toast(L('أُرسل اعتذارك', 'Your decline was sent')); onClose() }).catch(() => null)}>{L('تأكيد الاعتذار', 'Confirm decline')}</Btn></>}>
    <div className="space-y-3 text-[14px]">
      <p className="text-ink-2">{L('يصل للجهة سبب عام فقط، وهويتك تبقى مخفية.', 'The employer receives a general reason only; your identity stays hidden.')} {i.company ? bi(i.company.name, lang) : ''}</p>
      <div className="grid gap-1.5">{codes.map(c => <label key={c.key} className="flex items-center gap-2"><input type="radio" name="code" checked={code === c.key} onChange={() => setCode(c.key)} />{bi(c, lang)}</label>)}</div>
      {code === 'other' && <Field req label={L('السبب', 'Reason')} error={err?.field('note')}><input className="field" maxLength={500} value={note} onChange={e => setNote(e.target.value)} /></Field>}
      {err && !err.field('note') && <div role="alert" className="text-[13px] text-danger bg-danger-soft rounded px-3 py-2">{err.message}</div>}
    </div>
  </Modal>
}
