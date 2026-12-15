import { useMemo, useState, type FormEvent, type ReactNode } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { ApiError, api } from './api'
import { MathBackdrop } from './backdrop'
import { useLanguage } from './language'
import { whatsappLink, TEACHER_PHONE_DISPLAY } from './contact'
import { Brand, Button, Icon, Notice, SiteFooter, type IconName } from './ui'
import './auth.css'

type Who = 'student' | 'parent'
type Interest = 'group' | 'individual' | 'both'
const emptyStudent = { name: '', email: '', password: '', password_confirmation: '', grade: '', school: '', phone: '' }
const emptyParent = { name: '', relationship: 'mother', email: '', phone: '', password: '', password_confirmation: '' }

function Input({ label, error, hint, children }: { label: string; error?: string; hint?: string; children: ReactNode }) {
  return <label className={`auth-field ${error ? 'has-error' : ''}`}><span>{label}</span>{children}
    {error ? <small className="field-error" role="alert">{error}</small> : hint ? <small>{hint}</small> : null}</label>
}

/**
 * Sign-up for a student together with a parent or guardian (both accounts are created at once and linked).
 * Three steps; a parent who starts here ("?as=parent") fills in their own details first and is signed in as the parent.
 */
export function Register({ onRegistered }: { onRegistered: () => Promise<void> }) {
  const { t, locale } = useLanguage()
  const [params] = useSearchParams()
  const [who, setWho] = useState<Who>(params.get('as') === 'parent' ? 'parent' : 'student')
  const [step, setStep] = useState(0)
  const [student, setStudent] = useState(emptyStudent)
  const [parent, setParent] = useState(emptyParent)
  const [interest, setInterest] = useState<Interest>('group')
  const [consent, setConsent] = useState(false)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const [problem, setProblem] = useState('')

  const order: ('student' | 'parent' | 'confirm')[] = who === 'parent' ? ['parent', 'student', 'confirm'] : ['student', 'parent', 'confirm']
  const current = order[step]
  const steps: Record<string, [string, IconName]> = {
    student: [t('සිසුවාගේ විස්තර', 'Student details'), 'school'],
    parent: [t('දෙමාපියන්ගේ විස්තර', 'Parent details'), 'people'],
    confirm: [t('පන්ති සහ තහවුරු කිරීම', 'Classes & confirm'), 'shield'],
  }
  const phoneOk = (value: string) => /^(?:\+94|0094|94|0)7\d{8}$/.test(value.replace(/[\s-]/g, ''))
  const passwordOk = (value: string) => value.length >= 8 && /[A-Za-z]/.test(value) && /\d/.test(value)

  function check(section: 'student' | 'parent' | 'confirm') {
    const found: Record<string, string> = {}
    const need = t('මෙය අවශ්‍යයි.', 'This is required.')
    if (section === 'student') {
      if (student.name.trim().length < 3) found['student.name'] = need
      if (!/^\S+@\S+\.\S+$/.test(student.email)) found['student.email'] = t('වලංගු ඊමේල් ලිපිනයක් දෙන්න.', 'Enter a valid email address.')
      if (!student.grade) found['student.grade'] = t('ශ්‍රේණිය තෝරන්න.', 'Choose a grade.')
      if (!passwordOk(student.password)) found['student.password'] = t('අවම අකුරු 8ක්, අකුරු සහ ඉලක්කම් දෙකම.', 'At least 8 characters with letters and numbers.')
      else if (student.password !== student.password_confirmation) found['student.password_confirmation'] = t('මුරපද නොගැළපේ.', 'The passwords do not match.')
      if (student.phone && !phoneOk(student.phone)) found['student.phone'] = t('උදා: 077 123 4567', 'For example 077 123 4567')
    }
    if (section === 'parent') {
      if (parent.name.trim().length < 3) found['parent.name'] = need
      if (!/^\S+@\S+\.\S+$/.test(parent.email)) found['parent.email'] = t('වලංගු ඊමේල් ලිපිනයක් දෙන්න.', 'Enter a valid email address.')
      else if (parent.email.trim().toLowerCase() === student.email.trim().toLowerCase()) found['parent.email'] = t('සිසුවාට සහ දෙමාපියන්ට වෙනස් ඊමේල් අවශ්‍යයි.', 'The student and the parent need different email addresses.')
      if (!phoneOk(parent.phone)) found['parent.phone'] = t('ශ්‍රී ලංකා ජංගම අංකයක්, උදා: 077 123 4567', 'A Sri Lankan mobile number, e.g. 077 123 4567')
      if (!passwordOk(parent.password)) found['parent.password'] = t('අවම අකුරු 8ක්, අකුරු සහ ඉලක්කම් දෙකම.', 'At least 8 characters with letters and numbers.')
      else if (parent.password !== parent.password_confirmation) found['parent.password_confirmation'] = t('මුරපද නොගැළපේ.', 'The passwords do not match.')
    }
    if (section === 'confirm' && !consent) found.consent = t('ඉදිරියට යාමට දෙමාපියන්ගේ එකඟතාව අවශ්‍යයි.', 'The parent or guardian must agree to continue.')
    setErrors(found)
    return Object.keys(found).length === 0
  }

  function next(event: FormEvent) {
    event.preventDefault()
    setProblem('')
    if (!check(current)) return
    if (current !== 'confirm') { setStep(step + 1); window.scrollTo({ top: 0, behavior: 'smooth' }); return }
    void submit()
  }

  async function submit() {
    setBusy(true)
    try {
      await api('/auth/register', 'POST', {
        signInAs: who, locale, classInterest: interest, consent,
        student: { ...student, grade: Number(student.grade), phone: student.phone || null, school: student.school || null },
        parent,
      })
      await onRegistered()
    } catch (reason) {
      const error = reason as ApiError
      const fields = Object.fromEntries(Object.entries(error.fields ?? {}).map(([key, messages]) => [key, messages[0]]))
      setErrors(fields)
      setProblem(error.message)
      // Go back to the first step that has a problem.
      const firstBad = order.findIndex(section => Object.keys(fields).some(key => key.startsWith(section === 'confirm' ? 'consent' : section)))
      if (firstBad >= 0 && firstBad !== step) setStep(firstBad)
    } finally { setBusy(false) }
  }

  const grades = useMemo(() => [6, 7, 8, 9, 10, 11], [])
  const field = (key: string) => errors[key]

  return <><MathBackdrop /><main className="auth-layout register-layout" id="main-content">
    <aside className="auth-visual">
      <Link to="/" className="auth-brand" aria-label={t('මුල් පිටුවට', 'Back to home')}><Brand /></Link>
      <div className="auth-visual-copy">
        <span className="eyebrow"><Icon name="personAdd" size={15} filled />{t('නව ගිණුමක්', 'New account')}</span>
        <h1>{t('සිසු සහ දෙමාපිය ගිණුම්, එකවර.', 'Student and parent accounts, together.')}</h1>
        <p>{t('සෑම සිසු ගිණුමක්ම දෙමාපිය ගිණුමක් සමඟ සම්බන්ධ වේ — ඔබේ දරුවාගේ ප්‍රගතිය මුල සිටම බලාගන්න.', 'Every student account is linked to a parent account — follow your child’s progress from day one.')}</p>
        <ol className="auth-steps">{order.map((section, index) => <li key={section} className={index === step ? 'current' : index < step ? 'done' : ''}>
          <span>{index < step ? <Icon name="tick" size={16} /> : index + 1}</span>{steps[section][0]}</li>)}</ol>
      </div>
      <div className="auth-portrait">
        <img src="/sarath-c-pathirana.webp" alt="" width="1254" height="1254" />
        <div><strong>Sarath C. Pathirana</strong><span>{t('ගණිත ගුරුවරයා', 'Mathematics teacher')}</span></div>
      </div>
    </aside>

    <section className="auth-main">
      <div className="auth-card wide">
        <div className="auth-card-head">
          <Link to="/" className="text-link"><Icon name="back" size={16} />{t('මුල් පිටුව', 'Home')}</Link>
          <span className="auth-step-label">{t(`පියවර ${step + 1} / 3`, `Step ${step + 1} of 3`)}</span>
        </div>
        <h2>{t('ලියාපදිංචි වන්න', 'Create your accounts')}</h2>
        <div className="who-switch" role="radiogroup" aria-label={t('ඔබ කවුද?', 'Who is signing up?')}>
          {([['student', 'school', t('මම සිසුවෙක්', 'I’m a student')], ['parent', 'people', t('මම දෙමාපියෙක්', 'I’m a parent')]] as [Who, IconName, string][]).map(([value, icon, label]) =>
            <button key={value} type="button" role="radio" aria-checked={who === value} className={who === value ? 'active' : ''}
              onClick={() => { if (who !== value) { setWho(value); setStep(0); setErrors({}) } }}><Icon name={icon} size={18} filled={who === value} />{label}</button>)}
        </div>
        <div className="step-progress" aria-hidden="true"><span style={{ width: `${(step + 1) / 3 * 100}%` }} /></div>
        {problem && <Notice>{problem}</Notice>}

        <form className="auth-form" onSubmit={next} noValidate>
          <h3 className="step-title"><span className="step-icon"><Icon name={steps[current][1]} size={18} filled /></span>{steps[current][0]}</h3>
          {current === 'student' && <div className="form-grid" key="student">
            <Input label={t('සිසුවාගේ සම්පූර්ණ නම', 'Student’s full name')} error={field('student.name')}>
              <input autoComplete={who === 'student' ? 'name' : 'off'} value={student.name} onChange={e => setStudent({ ...student, name: e.target.value })} /></Input>
            <Input label={t('ශ්‍රේණිය', 'Grade')} error={field('student.grade')}>
              <select value={student.grade} onChange={e => setStudent({ ...student, grade: e.target.value })}>
                <option value="">{t('තෝරන්න', 'Choose')}</option>{grades.map(g => <option key={g} value={g}>{t(`${g} ශ්‍රේණිය`, `Grade ${g}`)}</option>)}</select></Input>
            <Input label={t('සිසුවාගේ ඊමේල්', 'Student’s email')} error={field('student.email')} hint={t('පිවිසීමට මෙය භාවිත වේ.', 'Used to log in.')}>
              <input type="email" autoComplete={who === 'student' ? 'email' : 'off'} value={student.email} onChange={e => setStudent({ ...student, email: e.target.value })} /></Input>
            <Input label={t('පාසල (විකල්ප)', 'School (optional)')} error={field('student.school')}>
              <input value={student.school} onChange={e => setStudent({ ...student, school: e.target.value })} /></Input>
            <Input label={t('සිසුවාගේ දුරකථනය (විකල්ප)', 'Student’s mobile (optional)')} error={field('student.phone')}>
              <input type="tel" inputMode="tel" placeholder="077 123 4567" value={student.phone} onChange={e => setStudent({ ...student, phone: e.target.value })} /></Input>
            <div />
            <Input label={t('සිසුවාගේ මුරපදය', 'Student’s password')} error={field('student.password')} hint={t('අවම අකුරු 8ක්, අකුරු සහ ඉලක්කම්.', 'At least 8 characters, letters and numbers.')}>
              <input type="password" autoComplete="new-password" value={student.password} onChange={e => setStudent({ ...student, password: e.target.value })} /></Input>
            <Input label={t('මුරපදය නැවත', 'Confirm password')} error={field('student.password_confirmation')}>
              <input type="password" autoComplete="new-password" value={student.password_confirmation} onChange={e => setStudent({ ...student, password_confirmation: e.target.value })} /></Input>
          </div>}

          {current === 'parent' && <div className="form-grid" key="parent">
            <p className="form-note full"><Icon name="shield" size={16} filled />{t('දෙමාපිය හෝ භාරකරුගේ විස්තර අනිවාර්යයි. ඔවුන්ගේ ගිණුමද එකවර සෑදේ.', 'A parent or guardian is required. Their account is created at the same time.')}</p>
            <Input label={t('දෙමාපියන්ගේ සම්පූර්ණ නම', 'Parent’s full name')} error={field('parent.name')}>
              <input autoComplete={who === 'parent' ? 'name' : 'off'} value={parent.name} onChange={e => setParent({ ...parent, name: e.target.value })} /></Input>
            <Input label={t('සම්බන්ධතාව', 'Relationship')} error={field('parent.relationship')}>
              <select value={parent.relationship} onChange={e => setParent({ ...parent, relationship: e.target.value })}>
                <option value="mother">{t('මව', 'Mother')}</option><option value="father">{t('පියා', 'Father')}</option><option value="guardian">{t('භාරකරු', 'Guardian')}</option></select></Input>
            <Input label={t('දෙමාපියන්ගේ ජංගම අංකය', 'Parent’s mobile number')} error={field('parent.phone')} hint={t('WhatsApp සහ දැනුම්දීම් සඳහා.', 'For WhatsApp and updates.')}>
              <input type="tel" inputMode="tel" placeholder="077 123 4567" value={parent.phone} onChange={e => setParent({ ...parent, phone: e.target.value })} /></Input>
            <Input label={t('දෙමාපියන්ගේ ඊමේල්', 'Parent’s email')} error={field('parent.email')} hint={t('දෙමාපිය ගිණුමට පිවිසීමට.', 'Used to log in to the parent account.')}>
              <input type="email" autoComplete={who === 'parent' ? 'email' : 'off'} value={parent.email} onChange={e => setParent({ ...parent, email: e.target.value })} /></Input>
            <Input label={t('දෙමාපිය මුරපදය', 'Parent’s password')} error={field('parent.password')} hint={t('දැනටමත් දෙමාපිය ගිණුමක් ඇත්නම් එහි මුරපදය දෙන්න.', 'Already have a parent account? Enter its password to add this child.')}>
              <input type="password" autoComplete="new-password" value={parent.password} onChange={e => setParent({ ...parent, password: e.target.value })} /></Input>
            <Input label={t('මුරපදය නැවත', 'Confirm password')} error={field('parent.password_confirmation')}>
              <input type="password" autoComplete="new-password" value={parent.password_confirmation} onChange={e => setParent({ ...parent, password_confirmation: e.target.value })} /></Input>
          </div>}

          {current === 'confirm' && <div className="confirm-step" key="confirm">
            <fieldset className="interest-picker"><legend>{t('ඔබ කැමති පන්ති වර්ගය', 'Which classes are you interested in?')}</legend>
              {([['group', 'people', t('කණ්ඩායම් පන්ති', 'Group classes')], ['individual', 'person', t('පුද්ගලික පන්ති', 'Individual classes')], ['both', 'layers', t('දෙකම', 'Both')]] as [Interest, IconName, string][]).map(([value, icon, label]) =>
                <label key={value} className={interest === value ? 'active' : ''}><input type="radio" name="interest" value={value} checked={interest === value} onChange={() => setInterest(value)} />
                  <Icon name={icon} size={22} filled={interest === value} /><span>{label}</span></label>)}
            </fieldset>
            <dl className="review">
              <div><dt>{t('සිසුවා', 'Student')}</dt><dd>{student.name} · {t(`${student.grade} ශ්‍රේණිය`, `Grade ${student.grade}`)}<small>{student.email}</small></dd></div>
              <div><dt>{t('දෙමාපියා', 'Parent')}</dt><dd>{parent.name}<small>{parent.phone} · {parent.email}</small></dd></div>
            </dl>
            <label className={`consent ${errors.consent ? 'has-error' : ''}`}><input type="checkbox" checked={consent} onChange={e => setConsent(e.target.checked)} />
              <span>{t('මම මෙම සිසුවාගේ දෙමාපියා/භාරකරු ලෙස ගිණුම් දෙක සෑදීමට සහ ඉගෙනීම් ප්‍රගතිය බැලීමට එකඟ වෙමි.', 'As the student’s parent or guardian, I agree to create both accounts and to follow the student’s learning progress.')}
                {' '}<Link to="/privacy" target="_blank">{t('පෞද්ගලිකත්වය', 'Privacy')}</Link></span></label>
            {errors.consent && <small className="field-error" role="alert">{errors.consent}</small>}
          </div>}

          <div className="auth-actions">
            {step > 0 && <Button variant="outline" onClick={() => { setErrors({}); setStep(step - 1) }}><Icon name="back" size={18} />{t('ආපසු', 'Back')}</Button>}
            <Button type="submit" variant={current === 'confirm' ? 'gold' : 'primary'} disabled={busy} className="grow">
              {busy ? t('ගිණුම් සාදමින්…', 'Creating accounts…') : current === 'confirm' ? <><Icon name="tick" size={18} />{t('ගිණුම් සාදන්න', 'Create accounts')}</> : <>{t('ඉදිරියට', 'Continue')}<Icon name="right" size={18} /></>}
            </Button>
          </div>
        </form>
        <p className="auth-switch">{t('දැනටමත් ගිණුමක් තිබේද?', 'Already have an account?')} <Link to="/login">{t('පිවිසෙන්න', 'Log in')}</Link></p>
        <a className="auth-help" href={whatsappLink(t('ආයුබෝවන් සර්, ලියාපදිංචි වීමට උදව් අවශ්‍යයි.', 'Hello Sir, I need help registering.'))} target="_blank" rel="noopener noreferrer">
          <Icon name="whatsapp" size={17} />{t(`උදව් අවශ්‍යද? WhatsApp ${TEACHER_PHONE_DISPLAY}`, `Need help? WhatsApp ${TEACHER_PHONE_DISPLAY}`)}</a>
      </div>
      <SiteFooter />
    </section>
  </main></>
}
