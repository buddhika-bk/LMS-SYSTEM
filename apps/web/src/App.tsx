import { useLanguage, type Locale, type Theme } from './language'
import { lazy, Suspense, useCallback, useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react'
import { Link, NavLink, Navigate, Route, Routes, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { MathBackdrop } from './backdrop'
import { RenewalBanner, SubscriptionLocked } from './subscription-lock'
import './auth.css'
import { api, ApiError, type Role, type User, type Workspace } from './api'
import { displayWorkspace } from './demo-language'
import { Assessments, Audit, Classes, ParentHome, ParentSettings, QuestionBank, Reviews, roleLabels, StaffHome, Users } from './management'
import { TeacherLessonFiles } from './lesson-files'
import { Messages } from './messages'
import { Profile, ProfileAvatar } from './profile'
import { LearnerProgress, PracticeAttempt, PracticeList, StudentHome, TopicLesson, Topics, Tutor } from './student'
import { StudentTute, StudentTutes, TeacherTuteProgress } from './tutes'
import { notificationText } from './notification-text'
import { Brand, Button, dateLabel, Empty, Field, Icon, Notice, PageTitle, type IconName, SiteFooter, APP_NAME } from './ui'

const menu: Record<Role, { path: string; text: readonly [string, string]; icon: IconName }[]> = {
  student: [
    { path: '/dashboard', text: ["මුල් පිටුව", "Home"] as const, icon: 'home' },
    { path: '/topics', text: ["ගණිත පාඩම්", "Math lessons"] as const, icon: 'book' },
    { path: '/practice', text: ["පුහුණුව", "Practice"] as const, icon: 'calculator' },
    { path: '/tutes', text: ['මගේ ටියුට්', 'My tutes'], icon: 'file' },
    { path: '/online-classes', text: ['මාර්ගගත පන්ති', 'Online classes'], icon: 'video' },
    { path: '/tutor', text: ["ගණිත සහායක", "Math tutor"] as const, icon: 'spark' },
    { path: '/messages', text: ['පණිවිඩ', 'Messages'], icon: 'messages' },
    { path: '/progress', text: ["මගේ ප්‍රගතිය", "My progress"] as const, icon: 'bars' },
  ],
  teacher: [
    { path: '/dashboard', text: ["ගුරු වැඩබිම", "Teacher dashboard"] as const, icon: 'home' },
    { path: '/classes', text: ["පන්ති සහ සිසුන්", "Classes and students"] as const, icon: 'school' },
    { path: '/textbooks', text: ['පාඩම් ගොනු', 'Lesson files'], icon: 'book' },
    { path: '/online-classes', text: ['මාර්ගගත පන්ති', 'Online classes'], icon: 'video' },
    { path: '/questions', text: ["ප්‍රශ්න බැංකුව", "Question bank"] as const, icon: 'calculator' },
    { path: '/assessments', text: ["පුහුණු පත්‍ර", "Assignments"] as const, icon: 'file' },
    { path: '/reviews', text: ["පිළිතුරු සමාලෝචනය", "Review answers"] as const, icon: 'check' },
    { path: '/student-files', text: ['සිසුන්ගේ ලේඛන', 'Student documents'], icon: 'layers' },
    { path: '/tutor', text: ["ගණිත සහායක", "Math tutor"] as const, icon: 'spark' },
    { path: '/messages', text: ['පණිවිඩ', 'Messages'], icon: 'messages' },
    { path: '/payments', text: ['දායක ගෙවීම්', 'Subscription payments'], icon: 'coins' },
  ],
  parent: [
    { path: '/dashboard', text: ["දරුවන්ගේ ප්‍රගතිය", "Learner progress"] as const, icon: 'chart' },
    { path: '/children', text: ['යැවූ වැඩ', 'Submitted work'], icon: 'file' },
    { path: '/game-report', text: ['ක්‍රීඩා වාර්තාව', 'Game report'], icon: 'game' },
    { path: '/preferences', text: ["දැනුම්දීම් සැකසුම්", "Notification settings"] as const, icon: 'settings' },
  ],
  admin: [
    { path: '/dashboard', text: ["පරිපාලන වැඩබිම", "Admin dashboard"] as const, icon: 'home' },
    { path: '/classes', text: ["පන්ති සහ සිසුන්", "Classes and students"] as const, icon: 'school' },
    { path: '/users', text: ["ගිණුම් සහ භාරකරුවන්", "Accounts and guardians"] as const, icon: 'people' },
    { path: '/payments', text: ['දායක ගෙවීම්', 'Subscription payments'], icon: 'coins' },
    { path: '/audit', text: ["විගණන සටහන්", "Audit log"] as const, icon: 'file' },
  ],
}

const gameMenu: Partial<Record<Role, { path: string; text: readonly [string, string]; icon: IconName }>> = {
  student: { path: '/game', text: ['ක්‍රීඩා ප්‍රකාරය', 'Game Mode'], icon: 'game' },
  teacher: { path: '/game/manage', text: ['ක්‍රීඩා කළමනාකරණය', 'Game management'], icon: 'game' },
  admin: { path: '/game/manage', text: ['ක්‍රීඩා කළමනාකරණය', 'Game management'], icon: 'game' },
}
// Game Mode is loaded on demand so it never adds to the main bundle (Phaser joins later).
const LandingPage = lazy(() => import('./landing').then(module => ({ default: module.LandingPage })))
const Register = lazy(() => import('./register').then(module => ({ default: module.Register })))
const Checkout = lazy(() => import('./subscription').then(module => ({ default: module.Checkout })))
const PaymentApprovals = lazy(() => import('./subscription').then(module => ({ default: module.PaymentApprovals })))
const MathTutorPage = lazy(() => import('./hub/tutor').then(module => ({ default: module.MathTutorPage })))
const LessonsHub = lazy(() => import('./hub/student').then(module => ({ default: module.LessonsHub })))
const LessonHub = lazy(() => import('./hub/student').then(module => ({ default: module.LessonHub })))
const PracticeHub = lazy(() => import('./hub/student').then(module => ({ default: module.PracticeHub })))
const PracticeRunner = lazy(() => import('./hub/student').then(module => ({ default: module.PracticeRunner })))
const MyTutesHub = lazy(() => import('./hub/student').then(module => ({ default: module.MyTutesHub })))
const ProgressHub = lazy(() => import('./hub/student').then(module => ({ default: module.ProgressHub })))
const OnlineClassesStudent = lazy(() => import('./hub/media').then(module => ({ default: module.OnlineClassesStudent })))
const OnlineClassesTeacher = lazy(() => import('./hub/media').then(module => ({ default: module.OnlineClassesTeacher })))
const StudentFiles = lazy(() => import('./hub/media').then(module => ({ default: module.StudentFiles })))
const ChildSubmissions = lazy(() => import('./hub/parent').then(module => ({ default: module.ChildSubmissions })))
const GameReport = lazy(() => import('./hub/parent').then(module => ({ default: module.GameReport })))
const QuestionBankHub = lazy(() => import('./hub/teacher').then(module => ({ default: module.QuestionBankHub })))
const LessonAssignmentsHub = lazy(() => import('./hub/teacher').then(module => ({ default: module.LessonAssignmentsHub })))
const ReviewsHub = lazy(() => import('./hub/teacher').then(module => ({ default: module.ReviewsHub })))
const GameHome = lazy(() => import('./game/student').then(module => ({ default: module.GameHome })))
const GameWorldMap = lazy(() => import('./game/student').then(module => ({ default: module.GameWorldMap })))
const GameLevelBriefing = lazy(() => import('./game/student').then(module => ({ default: module.GameLevelBriefing })))
const CharacterSetup = lazy(() => import('./game/character').then(module => ({ default: module.CharacterSetup })))
const Wardrobe = lazy(() => import('./game/character').then(module => ({ default: module.Wardrobe })))
const Achievements = lazy(() => import('./game/rewards').then(module => ({ default: module.Achievements })))
const QuestionImport = lazy(() => import('./game/curriculum').then(module => ({ default: module.QuestionImport })))
const QuestionAuthoring = lazy(() => import('./game/authoring').then(module => ({ default: module.QuestionAuthoring })))
const GameReports = lazy(() => import('./game/reports').then(module => ({ default: module.GameReports })))
const MiniGamePage = lazy(() => import('./game/minigame').then(module => ({ default: module.MiniGamePage })))
const QuizPlayer = lazy(() => import('./game/quiz').then(module => ({ default: module.QuizPlayer })))
const LevelQuestionMapping = lazy(() => import('./game/mapping').then(module => ({ default: module.LevelQuestionMapping })))
const GameManagement = lazy(() => import('./game/management').then(module => ({ default: module.GameManagement })))
const GameWorldManagement = lazy(() => import('./game/management').then(module => ({ default: module.GameWorldManagement })))

const demoIcons: Record<Role, IconName> = { student: 'school', teacher: 'book', parent: 'people', admin: 'settings' }
const publicRoutes = ['/', '/home', '/login', '/demo-login', '/register', '/forgot-password', '/reset-password', '/privacy', '/help']
type Preferences = Pick<User, 'locale' | 'theme'>
type SavePreferences = (changes: Partial<Preferences>) => Promise<void>

export function App() {
  const { t, locale, theme, setLocale, setTheme } = useLanguage()
  const [data, setData] = useState<Workspace>()
  const [loading, setLoading] = useState(true)
  const [connectionError, setConnectionError] = useState('')
  const [preferenceError, setPreferenceError] = useState('')
  const guestChanges = useRef<Partial<Preferences>>({})
  const accountLocale = data?.user.locale
  const accountTheme = data?.user.theme
  const accountId = data?.user.id
  const location = useLocation()
  const navigate = useNavigate()
  const refresh = useCallback(async () => {
    try {
      setData(await api<Workspace>('/workspace'))
      setConnectionError('')
    } catch (reason) {
      if (reason instanceof ApiError && reason.status === 401) setData(undefined)
      else setConnectionError((reason as Error).message)
    } finally { setLoading(false) }
  }, [])
  useEffect(() => { void refresh() }, [refresh])
  useEffect(() => {
    // Any request that finds the session gone sends the user back to sign in, with a clear reason.
    const expired = () => {
      setData(current => {
        if (current) setConnectionError(t('ඔබේ පිවිසුම් කාලය අවසන් වුණා. කරුණාකර නැවත පිවිසෙන්න.', 'Your session has ended. Please sign in again.'))
        return undefined
      })
    }
    window.addEventListener('session-expired', expired)
    return () => window.removeEventListener('session-expired', expired)
  }, [t])
  useEffect(() => {
    const lapsed = () => { void refresh() }
    window.addEventListener('subscription-expired', lapsed)
    return () => window.removeEventListener('subscription-expired', lapsed)
  }, [refresh])
  useEffect(() => { window.scrollTo(0, 0) }, [location.pathname])
  useEffect(() => {
    if (accountLocale) setLocale(accountLocale)
    if (accountTheme) setTheme(accountTheme)
  }, [accountId, accountLocale, accountTheme, setLocale, setTheme])

  function applyPreferences(changes: Partial<Preferences>) {
    if (changes.locale) setLocale(changes.locale)
    if (changes.theme) setTheme(changes.theme)
  }

  async function savePreferences(changes: Partial<Preferences>) {
    setPreferenceError('')
    applyPreferences(changes)
    if (!accountId) {
      Object.assign(guestChanges.current, changes)
      return
    }
    try {
      const user = await api<User>('/me', 'PATCH', changes)
      setData(current => current?.user.id === user.id ? { ...current, user } : current)
    } catch (reason) {
      applyPreferences({ locale, theme })
      setPreferenceError((reason as Error).message)
    }
  }

  async function signIn(email: string, password: string) {
    await api('/auth/login', 'POST', { email, password })
    if (Object.keys(guestChanges.current).length) {
      try { await api('/me', 'PATCH', guestChanges.current) }
      catch (reason) { setPreferenceError((reason as Error).message) }
      finally { guestChanges.current = {} }
    }
    await refresh()
    // Stay on the page the user was on (e.g. after a session timeout); only the login page goes home.
    if (['/login', '/demo-login', '/register', '/', '/home'].includes(location.pathname)) navigate('/dashboard')
  }

  /** The registration endpoint has already signed the new student or parent in. */
  async function registered() {
    if (Object.keys(guestChanges.current).length) {
      try { await api('/me', 'PATCH', guestChanges.current) }
      catch (reason) { setPreferenceError((reason as Error).message) }
      finally { guestChanges.current = {} }
    }
    await refresh()
    navigate('/dashboard')
  }

  async function signOut() {
    await api('/auth/logout', 'POST')
    setData(undefined)
    setPreferenceError('')
    navigate('/login')
  }

  if (!data) {
    if (loading && !publicRoutes.includes(location.pathname)) return <div className="loading-screen"><Brand /><p role="status">{t("වැඩබිම සූදානම් කරමින්…", "Loading your workspace…")}</p></div>
    return <Routes>
      <Route path="/help" element={<PublicInformation help />} />
      <Route path="/privacy" element={<PublicInformation />} />
      <Route path="/forgot-password" element={<ResetPassword />} />
      <Route path="/reset-password" element={<ResetPassword reset />} />
      <Route path="/" element={<Suspense fallback={null}><LandingPage appearance={<AppearanceControls save={savePreferences} />} /></Suspense>} />
      <Route path="/home" element={<Navigate to="/" replace />} />
      <Route path="/register" element={<Suspense fallback={null}><Register onRegistered={registered} /></Suspense>} />
      <Route path="/demo-login" element={!import.meta.env.DEV ? <Navigate to="/login" replace /> : <SignIn demoMode signIn={signIn} connectionError={connectionError} appearance={<AppearanceControls save={savePreferences} />} />} />
      <Route path="*" element={<SignIn signIn={signIn} connectionError={connectionError} appearance={<AppearanceControls save={savePreferences} />} />} />
    </Routes>
  }

  // Separate addresses: the public home page is always "/" (also for signed-in users, outside the workspace shell);
  // the workspace starts at "/dashboard". The old "/home" address points to the home page.
  if (location.pathname === '/home') return <Navigate to="/" replace />
  if (location.pathname === '/') {
    return <Suspense fallback={null}><LandingPage signedInAs={data.user.name} appearance={<AppearanceControls save={savePreferences} />} /></Suspense>
  }

  return <Shell data={displayWorkspace(data, locale)} signOut={signOut} connectionError={connectionError} refresh={refresh}
    savePreferences={savePreferences} preferenceError={preferenceError} />
}

/**
 * Language and light/dark controls: a segmented සිං | EN switch with a sliding gold thumb and an iOS-style
 * switch with sun and moon. Used in the top bar, on the sign-in screen and (with captions) on the profile page.
 */
function AppearanceControls({ save, captions = false }: { save: SavePreferences; captions?: boolean }) {
  const { locale, theme, t } = useLanguage()
  const [busy, setBusy] = useState(false)
  async function change(changes: Partial<Preferences>) {
    setBusy(true)
    try { await save(changes) }
    finally { setBusy(false) }
  }
  const languages: [Locale, string, string][] = [['si', 'සිං', 'සිංහල'], ['en', 'EN', 'English']]
  const nextTheme: Theme = theme === 'dark' ? 'light' : 'dark'
  return <div className={`quick-settings ${captions ? 'with-captions' : ''}`} role="group" aria-label={t('භාෂාව සහ පෙනුම', 'Language and appearance')} aria-busy={busy}>
    <div className="quick-setting">
      {captions && <span className="quick-caption">{t('භාෂාව', 'Language')}</span>}
      <div className={`lang-switch on-${locale}`} role="radiogroup" aria-label={t('භාෂාව', 'Language')}>
        <Icon name="globe" size={16} />
        <span className="lang-thumb" aria-hidden="true" />
        {languages.map(([code, short, name]) => <button key={code} type="button" role="radio" lang={code} aria-checked={locale === code} aria-label={name}
          title={name} disabled={busy} onClick={() => { if (locale !== code) void change({ locale: code }) }}>{short}</button>)}
      </div>
    </div>
    <div className="quick-setting">
      {captions && <span className="quick-caption">{t('පෙනුම', 'Appearance')}</span>}
      <button type="button" className={`theme-switch is-${theme}`} role="switch" aria-checked={theme === 'dark'} disabled={busy}
        aria-label={t('අඳුරු ප්‍රකාරය', 'Dark mode')} title={theme === 'dark' ? t('ආලෝක ප්‍රකාරයට මාරු වන්න', 'Switch to light mode') : t('අඳුරු ප්‍රකාරයට මාරු වන්න', 'Switch to dark mode')}
        onClick={() => void change({ theme: nextTheme })}>
        <span className="theme-track" aria-hidden="true"><Icon name="sun" size={14} /><Icon name="moon" size={13} /></span>
        <span className="theme-knob" aria-hidden="true"><Icon name={theme === 'dark' ? 'moon' : 'sun'} size={14} filled /></span>
      </button>
    </div>
  </div>
}

/**
 * Professional sign-in for students, parents and staff. The demo accounts are not offered here; they live on a
 * separate link, /demo-login, which shows the same form plus one-click demo sign-in. It exists only on the
 * development server: the live site sends /demo-login to /login and its code has no demo password.
 */
function SignIn({ signIn, connectionError, appearance, demoMode = false }: {
  signIn: (email: string, password: string) => Promise<void>; connectionError: string; appearance: ReactNode; demoMode?: boolean
}) {
  const { t } = useLanguage()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [show, setShow] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  async function submit(event: FormEvent) {
    event.preventDefault()
    await login(email, password)
  }
  async function login(address: string, secret: string) {
    setBusy(true); setError('')
    try { await signIn(address, secret) }
    catch (reason) {
      const problem = reason as ApiError
      setError([401, 422].includes(problem.status) ? t("ඊමේල් ලිපිනය හෝ මුරපදය පරීක්ෂා කරන්න.", "Check your email address and password.") : problem.message)
    } finally { setBusy(false) }
  }
  return <><MathBackdrop /><main className="auth-layout" id="main-content">
    <aside className="auth-visual">
      <Link to="/" className="auth-brand" aria-label={t('මුල් පිටුවට', 'Back to home')}><Brand /></Link>
      <div className="auth-visual-copy">
        <span className="eyebrow"><Icon name="school" size={15} filled /> Maths - Sarath C. Pathirana</span>
        <h1>{t('නැවතත් සාදරයෙන් පිළිගනිමු.', 'Welcome back.')}<br /><em>{t('ගණිතය දිගටම.', 'Keep the maths going.')}</em></h1>
        <p>{t('ඔබේ පාඩම්, පුහුණුව, ක්‍රීඩා සහ ප්‍රගතිය — ඔබ නතර කළ තැනින්ම.', 'Your lessons, practice, games and progress — right where you left off.')}</p>
        <ul className="auth-points">
          <li><Icon name="tick" size={18} />{t('සිසුන් සහ දෙමාපියන් සඳහා', 'For students and parents')}</li>
          <li><Icon name="tick" size={18} />{t('9–11 ශ්‍රේණි, සිංහල සහ ඉංග්‍රීසි', 'Grades 9–11, Sinhala and English')}</li>
          <li><Icon name="tick" size={18} />{t('ආරක්ෂිත, පෞද්ගලික ගිණුම්', 'Secure, private accounts')}</li>
        </ul>
      </div>
      <div className="auth-portrait">
        <img src="/sarath-c-pathirana.webp" alt="" width="1254" height="1254" />
        <div><strong>Sarath C. Pathirana</strong><span>{t('ගණිත ගුරුවරයා · mathsfirst.lk', 'Mathematics teacher · mathsfirst.lk')}</span></div>
      </div>
    </aside>
    <section className="auth-main">
      <div className="auth-top-tools">{appearance}</div>
      <div className="auth-card">
        <div className="auth-card-head">
          <Link to="/" className="text-link"><Icon name="back" size={16} />{t('මුල් පිටුව', 'Home')}</Link>
          {demoMode && <span className="auth-step-label">{t('ආදර්ශ පිවිසුම', 'Demo sign-in')}</span>}
        </div>
        <div>
          <h2>{t('ඔබේ ගිණුමට පිවිසෙන්න', 'Log in to your account')}</h2>
          <p className="auth-sub">{t('සිසුන් සහ දෙමාපියන් තමන්ගේම ඊමේල් සහ මුරපදය භාවිත කරන්න.', 'Students and parents use their own email and password.')}</p>
        </div>
        {(error || connectionError) && <Notice>{error || connectionError}</Notice>}
        <form className="auth-form" onSubmit={submit}>
          <label className="auth-field"><span>{t("ඊමේල් ලිපිනය", "Email address")}</span>
            <input required type="email" autoComplete="username" value={email} onChange={event => setEmail(event.target.value)} placeholder="name@example.com" /></label>
          <label className="auth-field"><span>{t("මුරපදය", "Password")}</span>
            <span className="password-wrap"><input required type={show ? 'text' : 'password'} autoComplete="current-password" value={password} onChange={event => setPassword(event.target.value)} />
              <button type="button" onClick={() => setShow(!show)} aria-pressed={show}>{show ? t('සඟවන්න', 'Hide') : t('පෙන්වන්න', 'Show')}</button></span></label>
          <div className="auth-row"><span /><Link className="text-link" to="/forgot-password">{t("මුරපදය අමතකද?", "Forgot your password?")}</Link></div>
          <Button type="submit" disabled={busy} className="full">{busy ? t("පිවිසෙමින්…", "Logging in…") : <><Icon name="login" size={19} />{t("පිවිසෙන්න", "Log in")}</>}</Button>
        </form>
        {import.meta.env.DEV && demoMode && <section className="demo-panel"><h3><Icon name="spark" size={16} filled />{t("ආදර්ශ ගිණුමකින් අත්හදා බලන්න", "Try a demo account")}</h3>
          <div>{(Object.keys(roleLabels) as Role[]).map(role => <Button variant="outline" key={role} disabled={busy}
            onClick={() => login(`${role}@demo.mathpath.lk`, 'MathpathDemo!26')}><Icon name={demoIcons[role]} size={18} /> {t(...roleLabels[role])}</Button>)}</div>
        </section>}
        <div className="auth-divider">{t('නව සිසුවෙක්ද?', 'New to mathsfirst.lk?')}</div>
        <div className="signup-choices">
          <Link to="/register"><span><Icon name="school" size={18} filled /></span>{t('සිසුවෙකු ලෙස ලියාපදිංචි වන්න', 'Sign up as a student')}</Link>
          <Link to="/register?as=parent"><span><Icon name="people" size={18} filled /></span>{t('දෙමාපියෙකු ලෙස ලියාපදිංචි වන්න', 'Sign up as a parent')}</Link>
        </div>
        <div className="public-links"><Link to="/help">{t("උදව්", "Help")}</Link><Link to="/privacy">{t("පෞද්ගලිකත්වය", "Privacy")}</Link></div>
      </div>
      <SiteFooter />
    </section>
  </main></>
}

function ResetPassword({ reset = false }: { reset?: boolean }) {
  const { t } = useLanguage()
  const [params] = useSearchParams()
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')
  const [busy, setBusy] = useState(false)
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const values = Object.fromEntries(new FormData(event.currentTarget))
    setBusy(true); setError(''); setSuccess('')
    try {
      await api(reset ? '/auth/reset-password' : '/auth/forgot-password', 'POST', {
        ...values, ...(reset ? { token: params.get('token') } : {}),
      })
      setSuccess(reset ? t("මුරපදය වෙනස් කළා. දැන් පිවිසෙන්න.", "Your password changed. You can sign in now.") : t("ගිණුමක් තිබේ නම් මුරපදය වෙනස් කිරීමේ සබැඳිය ඊමේල් ලිපිනයට යවනු ලැබේ.", "If an account exists, we'll send a reset link to that email address."))
    } catch (reason) { setError((reason as Error).message) }
    finally { setBusy(false) }
  }
  return <main className="public-page panel">
    <Link to="/login" className="text-link back-link"><Icon name="back" size={18} />{t(" පිවිසුම", " Sign in")}</Link>
    <PageTitle title={reset ? t("නව මුරපදයක් යොදන්න", "Choose a new password") : t("මුරපදය නැවත සකසන්න", "Reset your password")} />
    {error && <Notice>{error}</Notice>}{success && <Notice tone="success">{success}</Notice>}
    <form className="form-stack" onSubmit={submit}>
      <Field label={t("ඊමේල් ලිපිනය", "Email address")}><input type="email" name="email" autoComplete="email" defaultValue={params.get('email') ?? ''} required /></Field>
      {reset && <><Field label={t("නව මුරපදය", "New password")}><input type="password" name="password" minLength={12} autoComplete="new-password" required /></Field>
        <Field label={t("මුරපදය තහවුරු කරන්න", "Confirm password")}><input type="password" name="password_confirmation" minLength={12} autoComplete="new-password" required /></Field></>}
      <Button type="submit" disabled={busy}>{reset ? t("මුරපදය සුරකින්න", "Save password") : t("මුරපද සබැඳිය ඉල්ලන්න", "Request a reset link")}</Button>
    </form>
  </main>
}

function PublicInformation({ help = false, inside = false }: { help?: boolean; inside?: boolean }) {
  const { t } = useLanguage()
  const Tag = inside ? 'article' : 'main'
  return <Tag className={inside ? 'panel action-panel' : 'public-page panel'}>
    {!inside && <Link to="/login" className="text-link back-link"><Icon name="back" size={18} />{t(" පිවිසුම", " Sign in")}</Link>}
    <PageTitle title={help ? t("mathsfirst.lk උපකාර", "mathsfirst.lk help") : t("පෞද්ගලිකත්වය", "Privacy")} />
    {help ? <p>{t("පාඩමක් තෝරන්න, පුහුණු ප්‍රශ්නවලට පිළිතුරු දෙන්න, ඉන්පසු ප්‍රගතිය බලන්න. ගිණුමක් හෝ පන්තියක් ගැන උදව් අවශ්‍ය නම් ඔබේ ගුරුවරයා හෝ ආයතන පරිපාලකයා අමතන්න.", "Pick a lesson, answer practice questions, and check your progress. For help with an account or class, contact your teacher or institution administrator.")}</p>
      : <><p>{t("mathsfirst.lk පාඩම් සහ ප්‍රගති වාර්තා ලබා දීමට ගිණුම් විස්තර, පන්ති සම්බන්ධතා සහ පිළිතුරු සුරකියි.", "mathsfirst.lk stores account details, class memberships, and answers to provide lessons and progress reports.")}</p>
        <p>{t("සිසුන්ගේ පිළිතුරු සහ ප්‍රගතියට ප්‍රවේශය භූමිකාව හා පන්තිය අනුව සීමා වේ. ගිණුම හෝ සුරැකි දත්ත පිළිබඳ විමසීමට ඔබේ ආයතන පරිපාලකයා අමතන්න.", "Student answers and progress are limited by role and class. Contact your institution administrator with questions about your account or stored data.")}</p></>}
  </Tag>
}

function Notifications({ data, refresh }: { data: Workspace; refresh: () => Promise<void> }) {
  const { t, locale } = useLanguage()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  const [error, setError] = useState('')
  const unread = data.notifications.filter(item => !item.readAt).length
  async function visit(item: Workspace['notifications'][number]) {
    setError('')
    try {
      if (!item.readAt) {
        await api(`/notifications/${item.id}/read`, 'PATCH')
        await refresh()
      }
      setOpen(false)
      if (item.path.startsWith('/') && !item.path.startsWith('//')) navigate(item.path)
    } catch (reason) { setError((reason as Error).message) }
  }
  return <details className="popover notifications" open={open} onToggle={event => setOpen(event.currentTarget.open)}>
    <summary aria-label={unread ? t(`දැනුම්දීම් · නොකියවූ ${unread}`, `Notifications · unread ${unread}`) : t("දැනුම්දීම්", "Notifications")}><Icon name="bell" size={21} />{unread > 0 && <span aria-hidden="true" className="unread-dot" />}</summary>
    <section className="popover-panel"><h2>{t("දැනුම්දීම්", "Notifications")}</h2>
      {error && <Notice>{error}</Notice>}
      {data.notifications.length ? <ul className="notification-list">{data.notifications.map(item => <li key={item.id}>
        <button type="button" className={item.readAt ? '' : 'unread'} onClick={() => void visit(item)}>
          <strong>{notificationText(locale, item).title}</strong><span>{notificationText(locale, item).message}</span><small>{dateLabel(item.createdAt, locale)}</small>
        </button>
      </li>)}</ul> : <p>{t("අලුත් දැනුම්දීම් නැත.", "No new notifications.")}</p>}
    </section>
  </details>
}

function Shell({ data, signOut, connectionError, refresh, savePreferences, preferenceError }: {
  data: Workspace; signOut: () => Promise<void>; connectionError: string; refresh: () => Promise<void>
  savePreferences: SavePreferences; preferenceError: string
}) {
  const { t } = useLanguage()
  const { user } = data
  const location = useLocation()
  const [menuOpen, setMenuOpen] = useState(false)
  const [signOutError, setSignOutError] = useState('')
  useEffect(() => { setMenuOpen(false) }, [location.pathname])
  useEffect(() => {
    if (!menuOpen) return
    function closeOnEscape(event: KeyboardEvent) { if (event.key === 'Escape') setMenuOpen(false) }
    window.addEventListener('keydown', closeOnEscape)
    return () => window.removeEventListener('keydown', closeOnEscape)
  }, [menuOpen])
  const gameEnabled = Boolean(data.features?.game)
  const gameItem = gameEnabled ? gameMenu[user.role] : undefined
  const navItems = gameItem ? [...menu[user.role].slice(0, user.role === 'student' ? 5 : menu[user.role].length), gameItem, ...(user.role === 'student' ? menu.student.slice(5) : [])] : menu[user.role]
  const activePage = navItems.find(item => item.path === '/dashboard' ? location.pathname === '/dashboard' : location.pathname.startsWith(item.path))
  const props = { data, refresh }
  const isStaff = user.role === 'teacher' || user.role === 'admin'
  const canMessage = user.role === 'student' || user.role === 'teacher'
  // An expired student keeps their profile, subscription, checkout, messages and help; everything else shows the lock screen.
  const locked = user.role === 'student' && Boolean(data.subscription?.locked)
  const openWhileLocked = ['/profile', '/checkout', '/messages', '/help', '/privacy'].includes(location.pathname)

  // iPhone-style tab bar on small screens: the first four destinations, then "More" opens the full menu as a sheet.
  const tabItems = navItems.slice(0, 4)

  return <><MathBackdrop /><div className="app-shell">
    <a href="#main-content" className="skip-link">{t("ප්‍රධාන අන්තර්ගතයට යන්න", "Skip to main content")}</a>
    {menuOpen && <button tabIndex={-1} className="nav-scrim" type="button" aria-label={t("මෙනුව වසන්න", "Close menu")} onClick={() => setMenuOpen(false)} />}
    <aside className={`sidebar ${menuOpen ? 'open' : ''}`} id="sidebar">
      <Link to="/dashboard" className="sidebar-brand" aria-label={t("mathsfirst.lk මුල් පිටුව", "mathsfirst.lk home")}><Brand /></Link>
      <div className="sidebar-main">
        <p className="sidebar-label">{t("වැඩබිම", "Workspace")}</p>
        <nav aria-label={t("ප්‍රධාන මෙනුව", "Main navigation")}>{navItems.map(item => <NavLink key={item.path} end={item.path === '/dashboard'} to={item.path} className="nav-link">
          {({ isActive }) => <><Icon name={item.icon} size={21} filled={isActive} /><span>{t(...item.text)}</span></>}</NavLink>)}</nav>
      </div>
      <div className="sidebar-bottom">
        <NavLink to="/profile" className="nav-link">{({ isActive }) => <><Icon name="profile" size={21} filled={isActive} /><span>{t('මගේ පැතිකඩ', 'My profile')}</span></>}</NavLink>
        <NavLink to="/help" className="nav-link">{({ isActive }) => <><Icon name="help" size={21} filled={isActive} /><span>{t("උදව්", "Help")}</span></>}</NavLink>
        <Link to="/profile" className="sidebar-account"><ProfileAvatar user={user} /><div><strong>{user.name}</strong><small>{t(...roleLabels[user.role])}{t(" ගිණුම", " account")}</small></div></Link>
      </div>
    </aside>
    <div className="shell-body">
      <header className="topbar">
        <div className="breadcrumb"><Button className="mobile-menu icon-button" variant="outline" aria-label={t("මෙනුව විවෘත කරන්න", "Open menu")} aria-expanded={menuOpen} aria-controls="sidebar" onClick={() => setMenuOpen(!menuOpen)}><Icon name={menuOpen ? 'close' : 'menu'} /></Button>
          <span className="crumb-parent">{t("වැඩබිම", "Workspace")}</span><span className="crumb-divider" aria-hidden="true">/</span><strong>{activePage ? t(...activePage.text) : location.pathname === '/profile' ? t('මගේ පැතිකඩ', 'My profile') : location.pathname === '/checkout' ? t('ගෙවීම', 'Checkout') : location.pathname === '/help' ? t("උදව්", "Help") : APP_NAME}</strong></div>
        <div className="topbar-actions">
          <AppearanceControls save={savePreferences} />
          <Notifications data={data} refresh={refresh} />
          <details key={location.pathname} className="popover details-account"><summary aria-label={t("ගිණුම් මෙනුව", "Account menu")}><ProfileAvatar user={user} /><strong>{user.name.split(' ')[0]}</strong><span aria-hidden="true">⌄</span></summary>
            <div className="popover-panel"><strong>{user.name}</strong><p>{user.email}</p>
              <div className="account-links"><Link className="text-link" to="/">{t('මුල් පිටුව (වෙබ් අඩවිය)', 'Home page')}</Link><Link className="text-link" to="/profile">{t('පැතිකඩ සංස්කරණය', 'Edit profile')}</Link>{(user.role === 'student' || user.role === 'parent') && <Link className="text-link" to="/profile?tab=subscription">{t('දායකත්වය', 'Subscription')}</Link>}<Link className="text-link" to="/privacy">{t("පෞද්ගලිකත්වය", "Privacy")}</Link></div>
              <Button variant="outline" className="full" onClick={() => { void signOut().catch(reason => setSignOutError(reason.message)) }}>{t("පිටවෙන්න", "Sign out")}</Button></div>
          </details>
        </div>
      </header>
      <nav className="tab-bar" aria-label={t('ප්‍රධාන ටැබ්', 'Main tabs')}>
        {tabItems.map(item => <NavLink key={item.path} end={item.path === '/dashboard'} to={item.path} className="tab-item" aria-label={t(...item.text)}>
          {({ isActive }) => <><Icon name={item.icon} size={22} filled={isActive} /><span>{t(...item.text)}</span></>}</NavLink>)}
        <button type="button" className={`tab-item ${menuOpen ? 'active' : ''}`} aria-label={t('තවත්', 'More')} aria-expanded={menuOpen} aria-controls="sidebar" onClick={() => setMenuOpen(!menuOpen)}>
          <Icon name={menuOpen ? 'close' : 'grid'} size={22} filled={menuOpen} /><span>{t('තවත්', 'More')}</span></button>
      </nav>
      <main id="main-content" className="main-content" tabIndex={-1}>
        {connectionError && <Notice tone="info">{connectionError} <Button variant="text" onClick={() => void refresh()}>{t("නැවත උත්සාහ කරන්න", "Try again")}</Button></Notice>}
        {signOutError && <Notice>{signOutError}</Notice>}
        {preferenceError && <Notice>{preferenceError}</Notice>}
        {!locked && <RenewalBanner self={user.role === 'student'} items={user.role === 'student' ? (data.subscription ? [data.subscription] : []) : data.childSubscriptions ?? []} />}
        <Suspense fallback={<p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p>}>
        {locked && !openWhileLocked ? <SubscriptionLocked subscription={data.subscription!} /> :
        <Routes>
          {gameEnabled && user.role === 'student' && <>
            <Route path="/game" element={<GameHome />} />
            <Route path="/game/worlds/:id" element={<GameWorldMap key={location.pathname} />} />
            <Route path="/game/levels/:id" element={<GameLevelBriefing key={location.pathname} />} />
            <Route path="/game/character" element={<CharacterSetup />} />
            <Route path="/game/wardrobe" element={<Wardrobe />} />
            <Route path="/game/quiz/:id" element={<QuizPlayer key={location.pathname} />} />
            <Route path="/game/achievements" element={<Achievements />} />
            <Route path="/game/levels/:id/bonus" element={<MiniGamePage key={location.pathname} />} />
          </>}
          {gameEnabled && isStaff && <>
            <Route path="/game/manage" element={<GameManagement data={data} />} />
            <Route path="/game/manage/:id" element={<GameWorldManagement key={location.pathname} data={data} />} />
            <Route path="/game/manage/levels/:id" element={<LevelQuestionMapping key={location.pathname} />} />
            <Route path="/game/manage/reports" element={<GameReports />} />
            {user.role === 'teacher' && <Route path="/game/manage/import" element={<QuestionImport />} />}
            {user.role === 'teacher' && <Route path="/game/manage/questions" element={<QuestionAuthoring />} />}
          </>}
          <Route path="/dashboard" element={user.role === 'student' ? <StudentHome data={data} /> : user.role === 'parent' ? <ParentHome data={data} /> : <StaffHome data={data} />} />
          {user.role === 'student' && <>
            <Route path="/topics" element={<LessonsHub data={data} />} />
            <Route path="/topics/:id" element={<LessonHub key={location.pathname} data={data} />} />
            <Route path="/practice" element={<PracticeHub data={data} />} />
            <Route path="/practice/lesson/:id" element={<PracticeRunner key={location.pathname} />} />
            <Route path="/practice/:id" element={<PracticeAttempt key={location.pathname} {...props} />} />
            <Route path="/tutes" element={<MyTutesHub data={data} />} />
            <Route path="/tutes/:id" element={<StudentTute key={location.pathname} topics={data.topics} userId={user.id} />} />
            <Route path="/progress" element={<ProgressHub />} />
            <Route path="/online-classes" element={<OnlineClassesStudent />} />
          </>}
          {canMessage && <>
            <Route path="/tutor" element={<MathTutorPage data={data} />} />
            <Route path="/messages" element={<Messages key={user.id} user={user} />} />
          </>}
          {isStaff && <Route path="/classes" element={<Classes {...props} />} />}
          {isStaff && <Route path="/payments" element={<PaymentApprovals />} />}
          {(user.role === 'student' || user.role === 'parent') && <Route path="/checkout" element={<Checkout />} />}
          {user.role === 'teacher' && <>
            <Route path="/online-classes" element={<OnlineClassesTeacher data={data} />} />
            <Route path="/student-files" element={<StudentFiles data={data} />} />
            <Route path="/textbooks" element={<TeacherLessonFiles {...props} />} />
            <Route path="/tutes/:id/class-progress" element={<TeacherTuteProgress key={location.pathname} topics={data.topics} />} />
            <Route path="/questions" element={<QuestionBankHub {...props} />} />
            <Route path="/assessments" element={<LessonAssignmentsHub {...props} />} />
            <Route path="/reviews" element={<ReviewsHub {...props} />} />
          </>}
          {user.role === 'admin' && <>
            <Route path="/users" element={<Users {...props} />} />
            <Route path="/audit" element={<Audit data={data} />} />
          </>}
          {(user.role === 'student' || user.role === 'parent') && <Route path="/game-report" element={<GameReport data={data} />} />}
          {user.role === 'parent' && <Route path="/children" element={<ChildSubmissions data={data} />} />}
          {user.role === 'parent' && <Route path="/children/:id/work" element={<ChildSubmissions data={data} />} />}
          {user.role === 'parent' && <Route path="/preferences" element={<ParentSettings {...props} />} />}
          <Route path="/profile" element={<Profile {...props} preferences={<AppearanceControls save={savePreferences} captions />} />} />
          <Route path="/help" element={<PublicInformation help inside />} />
          <Route path="/privacy" element={<PublicInformation inside />} />
          <Route path="/login" element={<Navigate to="/dashboard" replace />} />
          <Route path="/register" element={<Navigate to="/dashboard" replace />} />
          <Route path="/demo-login" element={<Navigate to="/dashboard" replace />} />
          <Route path="*" element={<><Empty title={t("මෙම පිටුව ලබා ගත නොහැක", "This page is unavailable")} /><Link to="/dashboard" className="back-link text-link"><Icon name="back" size={18} />{t(" මගේ වැඩබිමට යන්න", " Go to my dashboard")}</Link></>} />
        </Routes>}
        </Suspense>
      </main>
      <SiteFooter />
    </div>
  </div></>
}
