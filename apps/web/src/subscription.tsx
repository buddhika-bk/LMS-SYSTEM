import { useEffect, useState, type FormEvent } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { api, ApiError } from './api'
import { whatsappLink, TEACHER_PHONE_DISPLAY } from './contact'
import { useLanguage, type Locale, type Translate } from './language'
import { Button, Empty, Field, Icon, Notice, PageTitle, SectionTitle, dateLabel, type IconName } from './ui'
import { Tabs } from './hub/common'
import './hub/hub.css'
import './subscription.css'

/**
 * Subscriptions: the Subscription tab on student and parent profiles, the bank-transfer checkout page, and the
 * payment approval page for teachers and administrators (API: routes/subscriptions.php).
 */
type Billing = 'monthly' | 'annual'
type PlanId = 'senior'
type SubscriptionStatus = 'trial' | 'active' | 'expiring' | 'expired'
type Plan = { id: PlanId; grades: number[]; name: [string, string]; monthly: number; annual: number }
type Payment = {
  id: number; plan: PlanId; billing: Billing; amount: number; method: string; reference: string | null; paidOn: string
  status: 'pending' | 'approved' | 'rejected'; note: string | null; submittedAt: string; reviewedAt: string | null
  periodStart: string | null; periodEnd: string | null; slipUrl: string | null
}
type StudentSubscription = {
  student: { id: number; name: string; grade: number | null }; plan: PlanId; billing: Billing | null; status: SubscriptionStatus
  trialEndsAt: string; paidUntil: string | null; expiresAt: string; daysLeft: number; pending: Payment | null; payments: Payment[]
}
type Bank = { bank_name: string | null; branch: string | null; account_name: string | null; account_number: string }
type Overview = { plans: Plan[]; trialDays: number; bank: Bank | null; students: StudentSubscription[] }
type StaffPayment = Payment & {
  student: { id: number; name: string; grade: number | null }; payer: { name: string; role: string; phone: string | null }
  reviewer: string | null; currentExpiry: string | null
}

const rupeeText = (locale: Locale, value: number) => `${locale === 'en' ? 'Rs.' : 'රු.'} ${value.toLocaleString('en')}`

function statusInfo(t: Translate, status: SubscriptionStatus): { label: string; icon: IconName } {
  const info: Record<SubscriptionStatus, { label: string; icon: IconName }> = {
    trial: { label: t('නොමිලේ අත්හදා බැලීම', 'Free trial'), icon: 'gift' },
    active: { label: t('සක්‍රියයි', 'Active'), icon: 'check' },
    expiring: { label: t('ඉක්මනින් කල් ඉකුත් වේ', 'Ending soon'), icon: 'clock' },
    expired: { label: t('කල් ඉකුත් වී ඇත', 'Expired'), icon: 'alert' },
  }
  return info[status]
}

function paymentLabel(t: Translate, status: Payment['status']) {
  return { pending: t('අනුමැතිය බලාපොරොත්තුවෙන්', 'Waiting for approval'), approved: t('අනුමතයි', 'Approved'), rejected: t('ප්‍රතික්ෂේපිතයි', 'Not approved') }[status]
}

function billingLabel(t: Translate, billing: Billing) {
  return billing === 'monthly' ? t('මාසික', 'Monthly') : t('වාර්ෂික', 'Annual')
}

function useOverview() {
  const [data, setData] = useState<Overview>()
  const [error, setError] = useState('')
  const load = () => api<Overview>('/subscription').then(result => { setData(result); setError('') }).catch(reason => setError((reason as Error).message))
  useEffect(() => { void load() }, [])
  return { data, error, reload: load }
}

/** The Subscription tab on the profile page (students and parents). */
export function SubscriptionTab() {
  const { t } = useLanguage()
  const { data, error } = useOverview()
  if (error) return <Notice>{error}</Notice>
  if (!data) return <p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p>
  if (!data.students.length) return <Empty icon="people" title={t('සම්බන්ධ කළ සිසුන් නැත', 'No linked students yet')}>{t('ඔබේ දරුවාගේ ගිණුම සම්බන්ධ කිරීමට ගුරුවරයා අමතන්න.', 'Ask the teacher to link your child’s account.')}</Empty>
  return <div className="sub-stack">
    {data.students.map(item => <SubscriptionCard key={item.student.id} item={item} plans={data.plans} trialDays={data.trialDays} showName />)}
    <HowToPay bank={data.bank} />
  </div>
}

function SubscriptionCard({ item, plans, trialDays, showName }: { item: StudentSubscription; plans: Plan[]; trialDays: number; showName: boolean }) {
  const { t, locale } = useLanguage()
  const plan = plans.find(entry => entry.id === item.plan)!
  const info = statusInfo(t, item.status)
  const total = item.paidUntil ? (item.billing === 'annual' ? 365 : 31) : trialDays
  const left = Math.min(100, Math.max(0, item.daysLeft / total * 100))
  const renewLabel = item.status === 'trial' ? t('දැන් දායක වන්න', 'Subscribe now') : item.status === 'expired' ? t('නැවත සක්‍රිය කරන්න', 'Reactivate') : t('අලුත් කරන්න', 'Renew')
  return <section className={`panel sub-card status-${item.status}`}>
    <div className="sub-hero">
      <div className="sub-plan">
        <span className="sub-plan-icon"><Icon name="trophy" size={26} filled /></span>
        <div>
          {showName && <small>{item.student.name}{item.student.grade ? t(` · ${item.student.grade} ශ්‍රේණිය`, ` · Grade ${item.student.grade}`) : ''}</small>}
          <h2>{t(`${plan.name[0]} සැලසුම`, `${plan.name[1]} plan`)} <span>{t(`${plan.grades[0]}–${plan.grades[plan.grades.length - 1]} ශ්‍රේණි`, `Grade ${plan.grades[0]}–${plan.grades[plan.grades.length - 1]}`)}</span></h2>
          <span className={`sub-status ${item.status}`}><Icon name={info.icon} size={14} filled />{info.label}{item.billing && item.paidUntil ? ` · ${billingLabel(t, item.billing)}` : ''}</span>
        </div>
      </div>
      <div className="sub-days" style={{ ['--left' as string]: `${left}%` }} role="img" aria-label={t(`දින ${item.daysLeft}ක් ඉතිරියි`, `${item.daysLeft} days left`)}>
        <strong>{item.daysLeft}</strong><span>{t('දින ඉතිරියි', item.daysLeft === 1 ? 'day left' : 'days left')}</span>
      </div>
    </div>
    <dl className="sub-facts">
      <div><dt>{item.status === 'trial' || (!item.paidUntil && item.status !== 'expired') ? t('අත්හදා බැලීම අවසන් වන්නේ', 'Trial ends') : t('කල් ඉකුත් වන දිනය', 'Expires on')}</dt><dd>{dateLabel(item.expiresAt, locale)}</dd></div>
      <div><dt>{t('මාසික මිල', 'Monthly')}</dt><dd>{rupeeText(locale, plan.monthly)}</dd></div>
      <div><dt>{t('වාර්ෂික මිල', 'Annual')}</dt><dd>{rupeeText(locale, plan.annual)} <em>{t(`${rupeeText(locale, plan.monthly * 12 - plan.annual)} ඉතිරියි`, `save ${rupeeText(locale, plan.monthly * 12 - plan.annual)}`)}</em></dd></div>
    </dl>
    {item.status === 'expired' && <Notice>{t('දායකත්වය කල් ඉකුත් වී ඇත. දිගටම ඉගෙන ගැනීමට අලුත් කරන්න.', 'This subscription has expired. Renew it to keep learning without a break.')}</Notice>}
    {item.status === 'expiring' && <Notice tone="info">{t(`දායකත්වය දින ${item.daysLeft}කින් අවසන් වේ. කලින් අලුත් කළත් ඉතිරි දින අහිමි නොවේ.`, `It ends in ${item.daysLeft} days. Renewing early never loses days — the new period starts when this one ends.`)}</Notice>}
    {item.pending
      ? <div className="sub-pending"><Icon name="clock" size={20} filled /><div><strong>{t('ගෙවීම අනුමැතිය බලාපොරොත්තුවෙන්', 'Payment waiting for approval')}</strong>
        <p>{rupeeText(locale, item.pending.amount)} · {billingLabel(t, item.pending.billing)} · {t('යවූ දිනය', 'sent')} {dateLabel(item.pending.submittedAt, locale)}. {t('ගුරුවරයා හෝ පරිපාලක අනුමත කළ විට ඔබට දැනුම් දෙනු ලැබේ.', 'You will be notified when the teacher or an administrator approves it.')}</p></div></div>
      : <div className="sub-actions">
        <Link to={`/checkout?student=${item.student.id}&billing=monthly`} className="button gold"><Icon name="rocket" size={18} />{renewLabel}</Link>
        <Link to={`/checkout?student=${item.student.id}&billing=annual`} className="button outline">{t(`වාර්ෂිකව ගෙවන්න · ${rupeeText(locale, plan.annual)}`, `Pay yearly · ${rupeeText(locale, plan.annual)}`)}</Link>
      </div>}
    {item.payments.length > 0 && <details className="sub-history">
      <summary><Icon name="list" size={16} />{t(`ගෙවීම් ඉතිහාසය (${item.payments.length})`, `Payment history (${item.payments.length})`)}</summary>
      <ul>{item.payments.map(payment => <li key={payment.id}>
        <span className={`pay-dot ${payment.status}`} aria-hidden="true" />
        <div><strong>{rupeeText(locale, payment.amount)} · {billingLabel(t, payment.billing)}</strong>
          <small>{t('ගෙවූ දිනය', 'Paid')} {dateLabel(payment.paidOn, locale)}{payment.reference ? ` · ${payment.reference}` : ''}
            {payment.periodEnd ? ` · ${t('දක්වා', 'until')} ${dateLabel(payment.periodEnd, locale)}` : ''}</small>
          {payment.status === 'rejected' && payment.note && <small className="pay-note">{payment.note}</small>}</div>
        <span className={`pay-status ${payment.status}`}>{paymentLabel(t, payment.status)}</span>
        {payment.slipUrl && <a className="text-link" href={payment.slipUrl} target="_blank" rel="noopener noreferrer">{t('රිසිට්පත', 'Slip')}</a>}
      </li>)}</ul>
    </details>}
  </section>
}

function HowToPay({ bank }: { bank: Bank | null }) {
  const { t } = useLanguage()
  const steps: [IconName, string, string][] = [
    ['coins', t('සැලසුම තෝරන්න', 'Choose monthly or yearly'), t('“අලුත් කරන්න” ඔබා ගෙවීමේ පිටුවට යන්න.', 'Press “Renew” to open the checkout page.')],
    ['home', t('බැංකු මාරුව', 'Transfer the amount'), t('පහත බැංකු ගිණුමට මුදල් බැර කරන්න හෝ ඔන්ලයින් මාරු කරන්න.', 'Deposit or transfer it to the bank account shown at checkout.')],
    ['camera', t('රිසිට්පත යවන්න', 'Send the slip'), t('යොමු අංකය ඇතුළත් කර රිසිට්පතේ ඡායාරූපය උඩුගත කරන්න.', 'Enter the reference and upload a photo or PDF of the slip.')],
    ['check', t('අනුමැතිය', 'Approval'), t('ගුරුවරයා හෝ පරිපාලක පරීක්ෂා කර දායකත්වය දීර්ඝ කරයි.', 'The teacher or an administrator checks it and extends the subscription.')],
  ]
  return <section className="panel sub-how">
    <SectionTitle title={t('ගෙවන්නේ කෙසේද', 'How to pay')} />
    <ol>{steps.map(([icon, title, text], index) => <li key={title}><span className="how-num">{index + 1}</span><Icon name={icon} size={20} filled /><div><strong>{title}</strong><p>{text}</p></div></li>)}</ol>
    {!bank && <p className="meta">{t('බැංකු ගිණුම් විස්තර සඳහා', 'For the bank account details, message')} <a className="text-link" href={whatsappLink('Hello Sir, please send the bank details for the mathsfirst.lk subscription.')} target="_blank" rel="noopener noreferrer">WhatsApp {TEACHER_PHONE_DISPLAY}</a>.</p>}
  </section>
}

function CopyValue({ value, label }: { value: string; label: string }) {
  const { t } = useLanguage()
  const [copied, setCopied] = useState(false)
  return <button type="button" className="copy-value" aria-label={t(`${label} පිටපත් කරන්න`, `Copy ${label}`)} onClick={() => {
    void navigator.clipboard?.writeText(value).then(() => { setCopied(true); window.setTimeout(() => setCopied(false), 1600) })
  }}><span>{value}</span><small>{copied ? t('පිටපත් විය', 'Copied') : t('පිටපත්', 'Copy')}</small></button>
}

/** Checkout: choose monthly or yearly, transfer to the bank account, then send the reference and slip. */
export function Checkout() {
  const { t, locale } = useLanguage()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const { data, error } = useOverview()
  const [billing, setBilling] = useState<Billing>(params.get('billing') === 'annual' ? 'annual' : 'monthly')
  const [reference, setReference] = useState('')
  const [paidOn, setPaidOn] = useState(() => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Colombo' }))
  const [file, setFile] = useState<File | null>(null)
  const [busy, setBusy] = useState(false)
  const [problem, setProblem] = useState('')
  const [done, setDone] = useState(false)
  if (error) return <Notice>{error}</Notice>
  if (!data) return <p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p>
  const item = data.students.find(entry => entry.student.id === Number(params.get('student'))) ?? data.students[0]
  if (!item) return <Empty icon="people" title={t('සම්බන්ධ කළ සිසුන් නැත', 'No linked students yet')} />
  const plan = data.plans.find(entry => entry.id === item.plan)!
  const amount = billing === 'monthly' ? plan.monthly : plan.annual
  const expires = new Date(item.expiresAt)
  const start = expires > new Date() ? expires : new Date()
  const end = new Date(start)
  if (billing === 'annual') end.setFullYear(end.getFullYear() + 1); else end.setMonth(end.getMonth() + 1)

  async function submit(event: FormEvent) {
    event.preventDefault()
    if (!reference.trim() && !file) { setProblem(t('යොමු අංකය ඇතුළත් කරන්න හෝ රිසිට්පත අමුණන්න.', 'Enter the transfer reference or attach the bank slip.')); return }
    setBusy(true); setProblem('')
    const form = new FormData()
    form.set('studentId', String(item.student.id))
    form.set('billing', billing)
    form.set('paidOn', paidOn)
    if (reference.trim()) form.set('reference', reference.trim())
    if (file) form.set('file', file)
    try { await api('/subscription/payments', 'POST', form); setDone(true) }
    catch (reason) {
      const issue = reason as ApiError
      setProblem(Object.keys(issue.fields ?? {}).length ? Object.values(issue.fields).flat().join(' ') : issue.message)
    } finally { setBusy(false) }
  }

  if (done) return <div className="checkout-done panel">
    <span className="done-mark"><Icon name="check" size={44} filled /></span>
    <h1>{t('ගෙවීම යවා ඇත!', 'Payment sent!')}</h1>
    <p>{t(`${rupeeText(locale, amount)} ගෙවීම ගුරුවරයාට යවා ඇත. අනුමත කළ විට ${item.student.name} ගේ දායකත්වය ${dateLabel(end.toISOString(), locale)} දක්වා දීර්ඝ වේ.`,
      `Your ${rupeeText(locale, amount)} payment has gone to the teacher. Once approved, ${item.student.name}’s subscription runs until ${dateLabel(end.toISOString(), locale)}.`)}</p>
    <Button onClick={() => navigate('/profile?tab=subscription')}><Icon name="back" size={17} />{t('දායකත්වයට ආපසු', 'Back to subscription')}</Button>
  </div>

  return <>
    <Link className="text-link back-link" to="/profile?tab=subscription"><Icon name="back" size={18} />{t(' දායකත්වය', ' Subscription')}</Link>
    <PageTitle title={t('ගෙවීම', 'Checkout')} description={t(`${item.student.name} · ${plan.name[0]} සැලසුම`, `${item.student.name} · ${plan.name[1]} plan`)} />
    {item.pending && <Notice tone="info">{t('මෙම සිසුවාට ගෙවීමක් දැනටමත් අනුමැතිය බලාපොරොත්තුවෙන් ඇත.', 'A payment for this student is already waiting for approval.')}</Notice>}
    <form className="checkout" onSubmit={submit}>
      <div className="checkout-main">
        <section className="panel checkout-step">
          <h2><span>1</span>{t('කාලය තෝරන්න', 'Choose your billing')}</h2>
          <div className="billing-options" role="radiogroup" aria-label={t('ගෙවීමේ කාලය', 'Billing period')}>
            {(['monthly', 'annual'] as Billing[]).map(option => <label key={option} className={`billing-option ${billing === option ? 'on' : ''}`}>
              <input type="radio" name="billing" value={option} checked={billing === option} onChange={() => setBilling(option)} />
              <span className="radio-dot" aria-hidden="true" />
              <span className="option-copy"><strong>{billingLabel(t, option)}</strong><small>{option === 'monthly' ? t('මාසයකට', 'Billed every month') : t(`මසකට ${rupeeText(locale, Math.round(plan.annual / 12))} පමණ`, `About ${rupeeText(locale, Math.round(plan.annual / 12))} a month`)}</small></span>
              <span className="option-price">{rupeeText(locale, option === 'monthly' ? plan.monthly : plan.annual)}</span>
              {option === 'annual' && <em className="option-save">{t(`${rupeeText(locale, plan.monthly * 12 - plan.annual)} ඉතිරියි`, `Save ${rupeeText(locale, plan.monthly * 12 - plan.annual)}`)}</em>}
            </label>)}
          </div>
        </section>
        <section className="panel checkout-step">
          <h2><span>2</span>{t('බැංකු මාරුව කරන්න', 'Make the bank transfer')}</h2>
          <div className="pay-method"><span className="method-icon"><Icon name="home" size={22} filled /></span><div><strong>{t('බැංකු මාරුව / තැන්පතුව', 'Bank transfer or deposit')}</strong><small>{t('ඔන්ලයින් බැංකුකරණය, මුදල් තැන්පතු යන්ත්‍රය හෝ බැංකු කවුන්ටරය', 'Online banking, CDM or at the bank counter')}</small></div><Icon name="check" size={20} filled /></div>
          {data.bank ? <dl className="bank-card">
            {data.bank.bank_name && <div><dt>{t('බැංකුව', 'Bank')}</dt><dd>{data.bank.bank_name}{data.bank.branch ? ` · ${data.bank.branch}` : ''}</dd></div>}
            {data.bank.account_name && <div><dt>{t('ගිණුමේ නම', 'Account name')}</dt><dd>{data.bank.account_name}</dd></div>}
            <div><dt>{t('ගිණුම් අංකය', 'Account number')}</dt><dd><CopyValue value={data.bank.account_number} label={t('ගිණුම් අංකය', 'account number')} /></dd></div>
            <div><dt>{t('මුදල', 'Amount')}</dt><dd><CopyValue value={String(amount)} label={t('මුදල', 'amount')} /></dd></div>
            <div><dt>{t('විස්තරය ලෙස', 'Description')}</dt><dd><CopyValue value={`${item.student.name} G${item.student.grade ?? ''}`.trim()} label={t('විස්තරය', 'description')} /></dd></div>
          </dl> : <Notice tone="info">{t('බැංකු ගිණුම් විස්තර ලබා ගැනීමට ගුරුවරයාට වට්ස්ඇප් කරන්න: ', 'Message the teacher on WhatsApp for the bank account details: ')}
            <a className="text-link" href={whatsappLink(`Hello Sir, please send the bank details to pay ${rupeeText(locale, amount)} for ${item.student.name}.`)} target="_blank" rel="noopener noreferrer">{TEACHER_PHONE_DISPLAY}</a></Notice>}
          <p className="meta">{t('විස්තරය ලෙස සිසුවාගේ නම යොදන්න — එවිට ගෙවීම ඉක්මනින් හඳුනාගත හැක.', 'Use the student’s name as the description so the payment is easy to match.')}</p>
        </section>
        <section className="panel checkout-step">
          <h2><span>3</span>{t('ගෙවීමේ සාක්ෂි යවන්න', 'Send the payment proof')}</h2>
          <div className="form-grid">
            <Field label={t('යොමු / ගනුදෙනු අංකය', 'Transfer reference')}><input value={reference} onChange={event => setReference(event.target.value)} maxLength={80} placeholder={t('උදා: 778812', 'e.g. BOC-778812')} /></Field>
            <Field label={t('ගෙවූ දිනය', 'Date paid')}><input type="date" value={paidOn} onChange={event => setPaidOn(event.target.value)} required /></Field>
          </div>
          <label className={`slip-drop ${file ? 'has-file' : ''}`}>
            <input type="file" accept="image/jpeg,image/png,application/pdf" onChange={event => {
              const picked = event.target.files?.[0] ?? null
              if (picked && picked.size > 5 * 1024 * 1024) { setProblem(t('5 මෙගාබයිට් ට අඩු ගොනුවක් තෝරන්න.', 'Choose a file no larger than 5 MB.')); event.target.value = ''; return }
              setProblem(''); setFile(picked)
            }} />
            <Icon name={file ? 'check' : 'camera'} size={26} filled />
            <strong>{file ? file.name : t('රිසිට්පතේ ඡායාරූපය හෝ පීඩීඑෆ් එක', 'Photo or PDF of the bank slip')}</strong>
            <small>{file ? t('වෙනස් කිරීමට ඔබන්න', 'Tap to change') : t('ඡායාරූපයක් හෝ පීඩීඑෆ් ගොනුවක් · උපරිම 5 මෙගාබයිට්', 'JPEG, PNG or PDF · up to 5 MB')}</small>
          </label>
          {problem && <Notice>{problem}</Notice>}
        </section>
      </div>
      <aside className="panel checkout-summary">
        <h2>{t('ඇණවුම් සාරාංශය', 'Order summary')}</h2>
        <div className="summary-plan"><span className="sub-plan-icon"><Icon name="trophy" size={22} filled /></span>
          <div><strong>{t(`${plan.name[0]} සැලසුම`, `${plan.name[1]} plan`)}</strong><small>{item.student.name}</small></div></div>
        <dl>
          <div><dt>{t('කාලය', 'Billing')}</dt><dd>{billingLabel(t, billing)}</dd></div>
          <div><dt>{t('ආරම්භය', 'Starts')}</dt><dd>{dateLabel(start.toISOString(), locale)}</dd></div>
          <div><dt>{t('නව කල් ඉකුත් දිනය', 'New expiry')}</dt><dd>{dateLabel(end.toISOString(), locale)}</dd></div>
          <div><dt>{t('ගෙවීමේ ක්‍රමය', 'Payment method')}</dt><dd>{t('බැංකු මාරුව', 'Bank transfer')}</dd></div>
        </dl>
        <div className="summary-total"><span>{t('මුළු මුදල', 'Total')}</span><strong>{rupeeText(locale, amount)}</strong></div>
        <Button type="submit" variant="gold" className="full" disabled={busy || Boolean(item.pending)}>{busy ? t('යවමින්…', 'Sending…') : <><Icon name="check" size={18} />{t('ගෙවීම තහවුරු කරන්න', 'Confirm payment')}</>}</Button>
        <p className="meta"><Icon name="shield" size={14} filled /> {t('ගුරුවරයා හෝ පරිපාලක ගෙවීම පරීක්ෂා කළ පසු දායකත්වය දීර්ඝ වේ.', 'The subscription is extended once the teacher or an administrator checks the payment.')}</p>
      </aside>
    </form>
  </>
}

/** Teachers and administrators: approve or reject submitted payments. */
export function PaymentApprovals() {
  const { t, locale } = useLanguage()
  const [status, setStatus] = useState<Payment['status']>('pending')
  const [data, setData] = useState<{ counts: Record<Payment['status'], number>; payments: StaffPayment[] }>()
  const [error, setError] = useState('')
  const [rejecting, setRejecting] = useState<number>()
  const [note, setNote] = useState('')
  const [busy, setBusy] = useState<number>()
  const [message, setMessage] = useState('')
  const load = () => api<typeof data>(`/subscription/payments?status=${status}`).then(result => { setData(result); setError('') }).catch(reason => setError((reason as Error).message))
  useEffect(() => { void load() }, [status]) // eslint-disable-line react-hooks/exhaustive-deps

  async function review(payment: StaffPayment, action: 'approve' | 'reject') {
    setBusy(payment.id); setError(''); setMessage('')
    try {
      await api(`/subscription/payments/${payment.id}/${action}`, 'POST', action === 'reject' ? { note } : {})
      setMessage(action === 'approve'
        ? t(`${payment.student.name} ගේ ගෙවීම අනුමත කළා.`, `${payment.student.name}’s payment was approved and the subscription extended.`)
        : t(`${payment.student.name} ගේ ගෙවීම ප්‍රතික්ෂේප කළා.`, `${payment.student.name}’s payment was marked as not approved.`))
      setRejecting(undefined); setNote('')
      await load()
    } catch (reason) {
      const issue = reason as ApiError
      setError(Object.keys(issue.fields ?? {}).length ? Object.values(issue.fields).flat().join(' ') : issue.message)
    } finally { setBusy(undefined) }
  }

  return <>
    <PageTitle title={t('දායක ගෙවීම්', 'Subscription payments')} description={t('පවුල් යවන බැංකු මාරු පරීක්ෂා කර අනුමත කරන්න.', 'Check the bank transfers families send, then approve them to extend the subscription.')} />
    <Tabs label={t('ගෙවීම් තත්ත්වය', 'Payment status')} value={status} onChange={setStatus} options={[
      ['pending', t('බලාපොරොත්තුවෙන්', 'Waiting'), data?.counts.pending], ['approved', t('අනුමතයි', 'Approved'), data?.counts.approved], ['rejected', t('ප්‍රතික්ෂේපිතයි', 'Not approved'), data?.counts.rejected],
    ]} />
    {message && <Notice tone="success">{message}</Notice>}
    {error && <Notice>{error}</Notice>}
    {!data ? <p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p> : !data.payments.length
      ? <Empty icon="coins" title={status === 'pending' ? t('අනුමත කිරීමට ගෙවීම් නැත', 'No payments waiting') : t('ගෙවීම් නැත', 'No payments here')}>
        {status === 'pending' ? t('පවුලක් ගෙවීමක් යැවූ විට එය මෙහි සහ දැනුම්දීම්වල දිස් වේ.', 'When a family sends a payment it appears here and in your notifications.') : null}</Empty>
      : <ul className="pay-list">{data.payments.map(payment => <li key={payment.id} className={`panel pay-row ${payment.status}`}>
        <div className="pay-who">
          <span className="sub-plan-icon small"><Icon name="trophy" size={18} filled /></span>
          <div><strong>{payment.student.name}</strong><small>{payment.student.grade ? t(`${payment.student.grade} ශ්‍රේණිය · `, `Grade ${payment.student.grade} · `) : ''}{t('යැව්වේ', 'sent by')} {payment.payer.name} ({payment.payer.role === 'parent' ? t('දෙමාපිය', 'parent') : t('සිසු', 'student')}){payment.payer.phone ? ` · ${payment.payer.phone}` : ''}</small></div>
        </div>
        <div className="pay-amount"><strong>{rupeeText(locale, payment.amount)}</strong><small>{billingLabel(t, payment.billing)}</small></div>
        <dl className="pay-meta">
          <div><dt>{t('ගෙවූ දිනය', 'Paid on')}</dt><dd>{dateLabel(payment.paidOn, locale)}</dd></div>
          <div><dt>{t('යොමුව', 'Reference')}</dt><dd>{payment.reference ?? '—'}</dd></div>
          <div><dt>{payment.status === 'approved' ? t('දක්වා', 'Extended to') : t('වත්මන් කල් ඉකුත්', 'Current expiry')}</dt><dd>{dateLabel(payment.status === 'approved' ? payment.periodEnd : payment.currentExpiry, locale)}</dd></div>
        </dl>
        <div className="pay-tools">
          {payment.slipUrl && <a className="button outline" href={payment.slipUrl} target="_blank" rel="noopener noreferrer"><Icon name="file" size={17} />{t('රිසිට්පත බලන්න', 'View slip')}</a>}
          {payment.status === 'pending' && <>
            <Button variant="gold" disabled={busy === payment.id} onClick={() => void review(payment, 'approve')}><Icon name="check" size={17} />{t('අනුමත කරන්න', 'Approve')}</Button>
            <Button variant="outline" disabled={busy === payment.id} onClick={() => { setRejecting(rejecting === payment.id ? undefined : payment.id); setNote('') }}>{t('ප්‍රතික්ෂේප කරන්න', 'Reject')}</Button>
          </>}
          {payment.status !== 'pending' && <span className={`pay-status ${payment.status}`}>{paymentLabel(t, payment.status)}{payment.reviewer ? ` · ${payment.reviewer}` : ''}</span>}
        </div>
        {payment.note && payment.status !== 'pending' && <p className="pay-note">{payment.note}</p>}
        {rejecting === payment.id && <div className="reject-box">
          <Field label={t('හේතුව (පවුලට පෙන්වයි)', 'Reason (shown to the family)')}><input value={note} onChange={event => setNote(event.target.value)} maxLength={300} placeholder={t('උදා: මෙම යොමු අංකයෙන් ගෙවීමක් නැත', 'e.g. No transfer found with this reference')} autoFocus /></Field>
          <Button variant="primary" disabled={busy === payment.id || note.trim().length < 3} onClick={() => void review(payment, 'reject')}>{t('ප්‍රතික්ෂේප කිරීම තහවුරු කරන්න', 'Confirm rejection')}</Button>
        </div>}
      </li>)}</ul>}
  </>
}
