import { Fragment, useEffect, useRef, useState, type CSSProperties, type PointerEvent as ReactPointerEvent, type ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { MathBackdrop } from './backdrop'
import { useLanguage } from './language'
import { APP_NAME, Brand, Icon, SiteFooter, type IconName } from './ui'
import { TEACHER_PHONE_DISPLAY, TEACHER_PHONE_INTL, whatsappLink } from './contact'
import { ParentPhone, PhoneFrame, StudentPhone } from './phone-demo'
import { APK_URL, PLAY_STORE_URL } from './app-links'
import './landing.css'

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches

/** Reveals [data-reveal] elements in 3D as they scroll into view (once each). */
function useReveal(root: React.RefObject<HTMLElement | null>) {
  useEffect(() => {
    const box = root.current
    if (!box) return
    const items = [...box.querySelectorAll<HTMLElement>('[data-reveal]')]
    if (!('IntersectionObserver' in window) || reducedMotion()) {
      items.forEach(item => item.classList.add('is-visible'))
      return
    }
    // Only now hide the items for their entrance, so a failure here never leaves the page blank.
    box.classList.add('reveal-ready')
    const observer = new IntersectionObserver(entries => entries.forEach(entry => {
      if (entry.isIntersecting) { entry.target.classList.add('is-visible'); observer.unobserve(entry.target) }
    }), { rootMargin: '0px 0px -10% 0px', threshold: .12 })
    items.forEach(item => observer.observe(item))
    return () => observer.disconnect()
  }, [root])
}

/**
 * One animation loop for the whole page, written as CSS variables:
 * - on the page: --scroll (px), --sp (0…1 page progress), eased pointer --mx/--my (-1…1)
 * - on each [data-depth] section: --p (-1 above … 0 centred … 1 below) for scroll-linked 3D
 * - on each [data-progress] element: --g (0…1, how far the reader has scrolled through it)
 */
function useDepth(root: React.RefObject<HTMLElement | null>) {
  useEffect(() => {
    const box = root.current
    if (!box || reducedMotion()) return
    const sections = [...box.querySelectorAll<HTMLElement>('[data-depth]')]
    const tracks = [...box.querySelectorAll<HTMLElement>('[data-progress]')]
    const pointer = { x: 0, y: 0, cx: 0, cy: 0 }
    let frame = 0
    const paint = () => {
      frame = 0
      const vh = window.innerHeight
      const max = Math.max(1, document.documentElement.scrollHeight - vh)
      box.style.setProperty('--scroll', `${window.scrollY}`)
      box.style.setProperty('--sp', (window.scrollY / max).toFixed(4))
      for (const section of sections) {
        const rect = section.getBoundingClientRect()
        if (rect.bottom < -vh || rect.top > vh * 2) continue
        section.style.setProperty('--p', Math.max(-1.2, Math.min(1.2, (rect.top + rect.height / 2 - vh / 2) / vh)).toFixed(4))
      }
      for (const track of tracks) {
        const rect = track.getBoundingClientRect()
        track.style.setProperty('--g', Math.max(0, Math.min(1, (vh * .62 - rect.top) / rect.height)).toFixed(4))
      }
      pointer.cx += (pointer.x - pointer.cx) * .08
      pointer.cy += (pointer.y - pointer.cy) * .08
      box.style.setProperty('--mx', pointer.cx.toFixed(4))
      box.style.setProperty('--my', pointer.cy.toFixed(4))
      if (Math.abs(pointer.x - pointer.cx) + Math.abs(pointer.y - pointer.cy) > .002) frame = requestAnimationFrame(paint)
    }
    const wake = () => { if (!frame) frame = requestAnimationFrame(paint) }
    const onPointer = (event: PointerEvent) => {
      pointer.x = event.clientX / window.innerWidth * 2 - 1
      pointer.y = event.clientY / window.innerHeight * 2 - 1
      wake()
    }
    // Magnetic buttons lean towards the pointer when it comes close.
    const magnets = [...box.querySelectorAll<HTMLElement>('[data-magnetic]')]
    const onMagnet = (event: PointerEvent) => {
      if (event.pointerType !== 'mouse') return
      for (const el of magnets) {
        const r = el.getBoundingClientRect()
        const dx = event.clientX - (r.left + r.width / 2)
        const dy = event.clientY - (r.top + r.height / 2)
        const near = Math.hypot(dx, dy) < Math.max(r.width, 120)
        el.style.translate = near ? `${(dx * .18).toFixed(1)}px ${(dy * .28).toFixed(1)}px` : ''
      }
    }
    window.addEventListener('scroll', wake, { passive: true })
    window.addEventListener('resize', wake)
    window.addEventListener('pointermove', onPointer, { passive: true })
    window.addEventListener('pointermove', onMagnet, { passive: true })
    wake()
    return () => {
      cancelAnimationFrame(frame)
      window.removeEventListener('scroll', wake)
      window.removeEventListener('resize', wake)
      window.removeEventListener('pointermove', onPointer)
      window.removeEventListener('pointermove', onMagnet)
    }
  }, [root])
}

/** Counts up to a number the first time it scrolls into view. */
function CountUp({ to, suffix = '' }: { to: number; suffix?: string }) {
  const [value, setValue] = useState(reducedMotion() ? to : 0)
  const ref = useRef<HTMLElement>(null)
  useEffect(() => {
    const el = ref.current
    if (!el || reducedMotion() || !('IntersectionObserver' in window)) { setValue(to); return }
    let raf = 0
    const observer = new IntersectionObserver(([entry]) => {
      if (!entry.isIntersecting) return
      observer.disconnect()
      const start = performance.now()
      const step = (now: number) => {
        const k = Math.min(1, (now - start) / 1400)
        setValue(Math.round(to * (1 - Math.pow(1 - k, 3))))
        if (k < 1) raf = requestAnimationFrame(step)
      }
      raf = requestAnimationFrame(step)
    }, { threshold: .6 })
    observer.observe(el)
    return () => { observer.disconnect(); cancelAnimationFrame(raf) }
  }, [to])
  return <strong ref={ref}>{value.toLocaleString('en')}{suffix}</strong>
}

/** A card that tilts towards the pointer in 3D while hovered, with a moving shine. */
function TiltCard({ children, className = '', delay = 0, index = 0, as: Tag = 'article' }: { children: ReactNode; className?: string; delay?: number; index?: number; as?: 'article' | 'li' | 'div' }) {
  function move(event: ReactPointerEvent<HTMLElement>) {
    if (event.pointerType !== 'mouse') return
    const rect = event.currentTarget.getBoundingClientRect()
    event.currentTarget.style.setProperty('--rx', `${((event.clientY - rect.top) / rect.height - .5) * -12}deg`)
    event.currentTarget.style.setProperty('--ry', `${((event.clientX - rect.left) / rect.width - .5) * 14}deg`)
    event.currentTarget.style.setProperty('--gx', `${((event.clientX - rect.left) / rect.width) * 100}%`)
    event.currentTarget.style.setProperty('--gy', `${((event.clientY - rect.top) / rect.height) * 100}%`)
  }
  function leave(event: ReactPointerEvent<HTMLElement>) {
    event.currentTarget.style.setProperty('--rx', '0deg')
    event.currentTarget.style.setProperty('--ry', '0deg')
  }
  return <Tag className={`tilt-card ${className}`} data-reveal style={{ '--delay': `${delay}ms`, '--k': index } as CSSProperties} onPointerMove={move} onPointerLeave={leave}>
    <div className="tilt-inner">{children}</div>
  </Tag>
}

function SectionHead({ eyebrow, title, text, icon, align = 'center' }: { eyebrow: string; title: string; text?: string; icon: IconName; align?: 'center' | 'start' }) {
  return <header className={`section-head ${align}`} data-reveal>
    <span className="eyebrow"><Icon name={icon} size={15} filled />{eyebrow}</span>
    <h2 className="shine">{title}</h2>
    {text && <p>{text}</p>}
  </header>
}

/** Splits a line into words that rise into place one after another. */
function Words({ text, start = 0, className = '' }: { text: string; start?: number; className?: string }) {
  // Real spaces sit between the animated words, so text copies and screen readers read it normally.
  return <span className={`words ${className}`}>{text.split(' ').map((word, i) => <Fragment key={i}>{i > 0 && ' '}<span className="word" style={{ '--w': start + i } as CSSProperties}>{word}</span></Fragment>)}</span>
}

export function LandingPage({ appearance, signedInAs }: { appearance: ReactNode; signedInAs?: string }) {
  const { t } = useLanguage()
  const root = useRef<HTMLDivElement>(null)
  const [menu, setMenu] = useState(false)
  const [scrolled, setScrolled] = useState(false)
  useReveal(root)
  useDepth(root)
  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 24)
    onScroll()
    window.addEventListener('scroll', onScroll, { passive: true })
    return () => window.removeEventListener('scroll', onScroll)
  }, [])
  const whatsapp = whatsappLink(t('ආයුබෝවන් සර්, mathsfirst.lk ගණිත පන්ති ගැන විස්තර දැනගන්න කැමතියි.', 'Hello Sir, I would like to know more about the mathsfirst.lk maths classes.'))
  const nav: [string, string][] = [
    ['#modules', t('පද්ධතිය', 'Modules')], ['#students', t('සිසුන්ට', 'Students')], ['#parents', t('දෙමාපියන්ට', 'Parents')],
    ['#pricing', t('මිල', 'Pricing')], ['#app', t('ඇප්', 'App')], ['#contact', t('සම්බන්ධ වන්න', 'Contact')],
  ]

  const modules: [IconName, string, string][] = [
    ['book', t('පාඩම් සහ පෙළපොත්', 'Lessons & textbooks'), t('6–11 ශ්‍රේණිවල සම්පූර්ණ විෂය නිර්දේශය පාඩමෙන් පාඩමට, සිංහල සහ ඉංග්‍රීසි මාධ්‍යයෙන්.', 'The full Grade 6–11 syllabus, lesson by lesson, in Sinhala and English medium.')],
    ['calculator', t('පුහුණුව සහ පැවරුම්', 'Practice & assignments'), t('එක් එක් පාඩමට ප්‍රශ්න, ස්වයංක්‍රීය ලකුණු සහ ගුරුවරයාගේ සමාලෝචනය.', 'Questions for every lesson, instant marking and teacher review.')],
    ['game', t('ක්‍රීඩා ප්‍රකාරය', 'Game Mode'), t('එක් ශ්‍රේණියකට මට්ටම් 100ක්, කාල සීමිත ප්‍රශ්නාවලි සහ පාඩමට ගැළපෙන ක්‍රීඩා.', '100 levels per grade, timed quizzes and a game for every lesson.')],
    ['spark', t('ගණිත සහායක', 'Maths tutor'), t('සිංහල, ඉංග්‍රීසි හෝ සිංග්ලිෂ් වලින් ප්‍රශ්න අසන්න — පෙළපොතට අනුව පියවරෙන් පියවර පිළිතුරු.', 'Ask in Sinhala, English or Singlish and get step-by-step answers based on the textbook.')],
    ['file', t('ටියුට් සහ පාඩම් ගොනු', 'Tutes & lesson files'), t('ගුරුවරයා දෙන ටියුට් බාගන්න, පිළිතුරු උඩුගත කරන්න, ප්‍රගතිය සලකුණු කරන්න.', 'Download the teacher’s tutes, upload answers and mark your progress.')],
    ['bars', t('ප්‍රගති වාර්තා', 'Progress reports'), t('පාඩම්, ලකුණු සහ දුර්වල මාතෘකා එක බැල්මෙන් — සිසුන්ට සහ දෙමාපියන්ට.', 'Lessons, scores and weak topics at a glance — for students and parents.')],
  ]
  const gameFeatures: [IconName, string, string][] = [
    ['map', t('මට්ටම් 100ක ගමනක්', 'A 100-level journey'), t('සෑම ශ්‍රේණියකටම පාඩම් අනුපිළිවෙලට මට්ටම් 100ක් — සිතියමේ පියවරෙන් පියවර.', 'Every grade has 100 levels in lesson order — climb the map step by step.')],
    ['timer', t('මිනිත්තු 10ක ප්‍රශ්නාවලි', '10-minute quizzes'), t('මට්ටමකට ප්‍රශ්න 10ක්; 60% ලබා ඊළඟ මට්ටම විවෘත කරන්න. කාලය අවසන් වූ විට ස්වයංක්‍රීයව භාර දේ.', '10 questions per level; score 60% to unlock the next. It submits itself when time runs out.')],
    ['trophy', t('XP, කාසි සහ ජයග්‍රහණ', 'XP, coins and achievements'), t('ලකුණු එකතු කර ඔබේ චරිතයට ඇඳුම් සහ උපාංග විවෘත කරන්න.', 'Earn rewards and unlock outfits and items for your character.')],
    ['play', t('පාඩමට ගැළපෙන ක්‍රීඩා', 'A game for every lesson'), t('බැලූන්, රොකට්, ධාවන සහ ගැළපීම් ක්‍රීඩා — ප්‍රශ්නාවලියෙන් පසු ප්‍රසාදයක්.', 'Balloons, rockets, runners and matching games — a bonus after each quiz.')],
  ]
  const otherFeatures: [IconName, string][] = [
    ['spark', t('ගණිත සහායක — 24/7 උදව්', 'Maths tutor — help any time')],
    ['file', t('ටියුට් සහ පැවරුම්', 'Tutes and assignments')],
    ['bars', t('ඔබේම ප්‍රගති වාර්තාව', 'Your own progress report')],
    ['messages', t('ගුරුවරයාට පණිවිඩ', 'Messages to the teacher')],
  ]
  const parentFeatures: [IconName, string, string][] = [
    ['chart', t('සජීවී ප්‍රගතිය', 'Live progress'), t('ලකුණු, පාඩම් සහ සමත් මට්ටම් සැණෙකින්.', 'Scores, lessons and levels passed at a glance.')],
    ['bars', t('මාතෘකා වාර්තා', 'Topic reports'), t('දරුවාට උදව් අවශ්‍ය මාතෘකා හඳුනාගන්න.', 'See exactly which topics need more practice.')],
    ['bell', t('ක්ෂණික දැනුම්දීම්', 'Instant alerts'), t('ප්‍රශ්නාවලි, පැවරුම් සහ ගුරු පණිවිඩ ගැන.', 'For quizzes, assignments and teacher messages.')],
    ['people', t('දරුවන් කිහිප දෙනෙක්', 'Every child, one account'), t('සහෝදර සහෝදරියන් එකම දෙමාපිය ගිණුමකින්.', 'Follow brothers and sisters from one parent account.')],
  ]
  const steps: [IconName, string, string][] = [
    ['personAdd', t('ලියාපදිංචි වන්න', 'Sign up with a parent'), t('සිසු සහ දෙමාපිය විස්තර එකවර ඇතුළත් කරන්න — ගිණුම් දෙකම මිනිත්තු කිහිපයකින්.', 'Enter student and parent details together — both accounts are ready in minutes.')],
    ['login', t('පිවිසෙන්න', 'Log in'), t('ඔබේ ඊමේල් සහ මුරපදය භාවිතයෙන් ඕනෑම උපාංගයකින් පිවිසෙන්න.', 'Log in from any phone or computer with your email and password.')],
    ['book', t('පාඩම තෝරන්න', 'Pick a lesson'), t('ඔබේ ශ්‍රේණියේ පාඩම කියවා වැඩ කළ උදාහරණ සහ ටියුට් බලන්න.', 'Open a lesson for your grade and study the worked examples and tutes.')],
    ['calculator', t('පුහුණු වන්න', 'Practise'), t('ප්‍රශ්න විසඳා ක්ෂණික ලකුණු සහ පැහැදිලි කිරීම් ලබාගන්න.', 'Solve questions and get instant marks and explanations.')],
    ['game', t('ක්‍රීඩා ප්‍රකාරය', 'Play Game Mode'), t('මිනිත්තු 10ක ප්‍රශ්නාවලිය 60% කින් සමත් වී ඊළඟ මට්ටමට යන්න.', 'Pass the 10-minute quiz with 60% to move to the next level.')],
    ['spark', t('ප්‍රශ්න අසන්න', 'Ask the maths tutor'), t('ගැටලුවක් ආවොත් සිංහලෙන්, ඉංග්‍රීසියෙන් හෝ සිංග්ලිෂ් වලින් අහන්න.', 'Stuck? Ask in Sinhala, English or Singlish and get steps.')],
    ['pulse', t('ප්‍රගතිය බලන්න', 'Track your progress'), t('දුර්වල තැන් නැවත පුහුණු වන්න — දෙමාපියන්ද ඔබේ ප්‍රගතිය දකියි.', 'Revisit weak topics — your parents see your progress too.')],
  ]

  return <><MathBackdrop /><div className="landing" ref={root}>
    <div className="scroll-progress" aria-hidden="true" />
    <a href="#landing-main" className="skip-link">{t('ප්‍රධාන අන්තර්ගතයට යන්න', 'Skip to main content')}</a>
    <header className={`landing-nav ${scrolled ? 'scrolled' : ''} ${menu ? 'open' : ''}`}>
      <a href="#top" className="landing-brand" aria-label={`${APP_NAME} ${t('මුල් පිටුව', 'home')}`}><Brand /></a>
      <nav aria-label={t('පිටුවේ කොටස්', 'Page sections')} className="landing-links">
        {nav.map(([href, label]) => <a key={href} href={href} onClick={() => setMenu(false)}>{label}</a>)}
      </nav>
      <div className="landing-actions">
        {appearance}
        {signedInAs
          ? <Link to="/dashboard" className="button gold nav-signup nav-dashboard"><Icon name="home" size={18} />{t('මගේ වැඩබිම', 'My dashboard')}</Link>
          : <><Link to="/login" className="button outline nav-login"><Icon name="login" size={18} />{t('පිවිසෙන්න', 'Log in')}</Link>
            <Link to="/register" className="button gold nav-signup"><Icon name="personAdd" size={18} />{t('ලියාපදිංචි වන්න', 'Sign up')}</Link></>}
        <button type="button" className="button outline icon-button landing-menu" aria-expanded={menu} aria-label={t('මෙනුව', 'Menu')} onClick={() => setMenu(!menu)}>
          <Icon name={menu ? 'close' : 'menu'} />
        </button>
      </div>
    </header>

    <main id="landing-main">
      {/* ---------------------------------------------------------------- hero */}
      <section className="hero-3d" id="top" data-depth>
        <div className="hero-text">
          <span className="eyebrow hero-eyebrow"><Icon name="school" size={15} filled />Maths - Sarath C. Pathirana · {t('6–11 ශ්‍රේණි', 'Grades 6–11')}</span>
          <h1><Words text={t('ගණිතයට ප්‍රථම තැන.', 'Put maths first.')} /><br />
            <Words className="gold-text" start={4} text={t('පියවරෙන් පියවර ජය.', 'Win it step by step.')} /></h1>
          <p className="hero-lead">{t('පාඩම්, පුහුණුව, ක්‍රීඩා, ගණිත සහායකයා සහ දෙමාපිය වාර්තා — 6–11 ශ්‍රේණිවල ගණිතයට අවශ්‍ය සියල්ල එකම තැනක, Sarath C. Pathirana සර්ගේ මඟපෙන්වීම යටතේ.',
            'Lessons, practice, games, a maths tutor and parent reports — everything for Grade 6–11 maths in one place, guided by Sarath C. Pathirana.')}</p>
          <div className="hero-cta">
            <Link to="/register" className="button gold" data-magnetic><Icon name="school" size={19} />{t('සිසුවෙකු ලෙස ලියාපදිංචි වන්න', 'Sign up as a student')}</Link>
            <Link to="/register?as=parent" className="button outline" data-magnetic><Icon name="people" size={19} />{t('දෙමාපියෙකු ලෙස ලියාපදිංචි වන්න', 'Sign up as a parent')}</Link>
          </div>
          <p className="hero-login">{signedInAs
            ? <>{t(`${signedInAs} ලෙස පිවිසී ඇත.`, `Signed in as ${signedInAs}.`)} <Link to="/dashboard">{t('මගේ වැඩබිමට යන්න', 'Go to my dashboard')} <Icon name="right" size={14} /></Link></>
            : <>{t('දැනටමත් ගිණුමක් තිබේද?', 'Already have an account?')} <Link to="/login">{t('පිවිසෙන්න', 'Log in')} <Icon name="right" size={14} /></Link></>}</p>
          <ul className="hero-stats">
            <li><strong>6–11</strong><span>{t('ශ්‍රේණි', 'Grades')}</span></li>
            <li><CountUp to={600} /><span>{t('ක්‍රීඩා මට්ටම්', 'Game levels')}</span></li>
            <li><CountUp to={2} /><span>{t('මාධ්‍ය', 'Mediums')}</span></li>
            <li><strong>24/7</strong><span>{t('ගණිත සහායක', 'Maths tutor')}</span></li>
          </ul>
        </div>
        <div className="hero-visual" aria-hidden="true">
          <div className="portrait-stage">
            <div className="portrait-ring" /><div className="portrait-ring r2" />
            <figure className="portrait-card">
              <img src="/sarath-c-pathirana.webp" alt="" width="1254" height="1254" fetchPriority="high" />
              <figcaption><strong>Sarath C. Pathirana</strong><span>{t('ගණිත ගුරුවරයා · mathsfirst.lk', 'Mathematics teacher · mathsfirst.lk')}</span></figcaption>
            </figure>
            <span className="float-chip c1"><Icon name="spark" size={16} filled />{t('ගණිත සහායක', 'Maths tutor')}</span>
            <span className="float-chip c2"><Icon name="trophy" size={16} filled />{t('මට්ටම් 100', '100 levels')}</span>
            <span className="float-chip c3"><Icon name="chart" size={16} filled />{t('දෙමාපිය වාර්තා', 'Parent reports')}</span>
            <span className="float-glyph g1">π</span><span className="float-glyph g2">∑</span><span className="float-glyph g3">√</span>
          </div>
        </div>
        <a href="#modules" className="scroll-cue" aria-label={t('පහළට යන්න', 'Scroll down')}><span /><Icon name="down" size={16} /></a>
      </section>

      {/* ---------------------------------------------------------------- modules */}
      <section className="landing-section" id="modules" data-depth>
        <SectionHead icon="layers" eyebrow={t('පද්ධතියේ කොටස්', 'System modules')} title={t('ගණිතයට අවශ්‍ය සියල්ල, එකම පද්ධතියක', 'Everything maths needs, in one system')}
          text={t('එකිනෙකට සම්බන්ධ කොටස් හයක් — ඉගෙනීමේ සිට ප්‍රගතිය දක්වා.', 'Six connected modules — from learning to progress.')} />
        <div className="module-grid">{modules.map(([icon, title, text], index) => <TiltCard key={title} delay={index * 70} index={index} className="module-card">
          <span className="module-number">0{index + 1}</span>
          <span className="module-icon"><Icon name={icon} size={26} filled /></span><h3>{title}</h3><p>{text}</p>
        </TiltCard>)}</div>
      </section>

      {/* ---------------------------------------------------------------- students */}
      <section className="landing-section showcase" id="students" data-depth>
        <div className="showcase-copy">
          <SectionHead align="start" icon="game" eyebrow={t('සිසුන්ට', 'For students')} title={t('ඉගෙනීම ක්‍රීඩාවක් වන තැන', 'Where learning becomes a game')}
            text={t('ක්‍රීඩා ප්‍රකාරය මඟින් සෑම පාඩමක්ම අභියෝගයක් බවට පත් වේ. ඔබේ දුරකථනයෙන්ම ඉගෙන ගන්න, ක්‍රීඩා කරන්න, ජය ගන්න.', 'Game Mode turns every lesson into a challenge. Learn, play and win — right from your phone.')} />
          <ul className="game-features">{gameFeatures.map(([icon, title, text], index) => <TiltCard as="li" key={title} delay={index * 80} index={index} className="feature-item">
            <span className="feature-icon"><Icon name={icon} size={22} filled /></span><div><h3>{title}</h3><p>{text}</p></div>
          </TiltCard>)}</ul>
          <div className="also" data-reveal><span>{t('තවත්:', 'Also inside:')}</span>{otherFeatures.map(([icon, label]) => <em key={label}><Icon name={icon} size={14} filled />{label}</em>)}</div>
        </div>
        <div className="showcase-device" data-reveal>
          <div className="device-orbit" aria-hidden="true">
            <span className="orbit-chip o1"><Icon name="star" size={14} filled />+70 XP</span>
            <span className="orbit-chip o2"><Icon name="timer" size={14} />9:42</span>
            <span className="orbit-chip o3"><Icon name="trophy" size={14} filled />{t('මට්ටම 8!', 'Level 8!')}</span>
          </div>
          <StudentPhone />
          <p className="device-hint"><Icon name="play" size={14} filled />{t('ටැබ් ඔබා ආදර්ශනය උත්සාහ කරන්න', 'Tap the tabs to try the demo')}</p>
        </div>
      </section>

      {/* ---------------------------------------------------------------- parents */}
      <section className="landing-section showcase reverse" id="parents" data-depth>
        <div className="showcase-device" data-reveal>
          <div className="device-orbit" aria-hidden="true">
            <span className="orbit-chip o1"><Icon name="bell" size={14} filled />{t('ප්‍රශ්නාවලිය සමත්', 'Quiz passed')}</span>
            <span className="orbit-chip o2"><Icon name="chart" size={14} filled />86%</span>
            <span className="orbit-chip o3"><Icon name="people" size={14} filled />{t('දරුවන් 2', '2 children')}</span>
          </div>
          <ParentPhone />
          <p className="device-hint"><Icon name="play" size={14} filled />{t('දරුවා මාරු කර ටැබ් උත්සාහ කරන්න', 'Switch child and try the tabs')}</p>
        </div>
        <div className="showcase-copy">
          <SectionHead align="start" icon="people" eyebrow={t('දෙමාපියන්ට', 'For parents')} title={t('ඔබේ දරුවාගේ ගමන, ඔබ ඇස් ඉදිරියේ', 'Your child’s progress, always in view')}
            text={t('සිසු ගිණුම සෑදෙන විටම දෙමාපිය ගිණුමද සෑදේ. ඔබේ දුරකථනයෙන්ම දරුවාගේ ප්‍රගතිය, වාර්තා සහ දැනුම්දීම් බලන්න.', 'A parent account is created with every student account. Follow progress, reports and alerts right from your phone.')} />
          <ul className="game-features">{parentFeatures.map(([icon, title, text], index) => <TiltCard as="li" key={title} delay={index * 80} index={index} className="feature-item">
            <span className="feature-icon"><Icon name={icon} size={22} filled /></span><div><h3>{title}</h3><p>{text}</p></div>
          </TiltCard>)}</ul>
        </div>
      </section>

      {/* ---------------------------------------------------------------- how it works */}
      <section className="landing-section" id="how" data-depth>
        <SectionHead icon="bulb" eyebrow={t('භාවිතය', 'How it works')} title={t('සිසුන් සඳහා පියවරෙන් පියවර මාර්ගෝපදේශය', 'A step-by-step guide for students')}
          text={t('ලියාපදිංචියේ සිට ප්‍රගතිය දක්වා — mathsfirst.lk භාවිත කරන ආකාරය.', 'From sign-up to progress — how to use mathsfirst.lk.')} />
        <ol className="guide" data-progress>
          <span className="guide-line" aria-hidden="true"><i /></span>
          {steps.map(([icon, title, text], index) => <li key={title} className={`guide-step ${index % 2 ? 'right' : 'left'}`} style={{ '--at': (index + .5) / steps.length } as CSSProperties}>
            <span className="guide-node"><Icon name={icon} size={22} filled /></span>
            <div className="guide-card" data-reveal style={{ '--delay': '60ms' } as CSSProperties}>
              <span className="guide-num">{t('පියවර', 'Step')} {index + 1}</span><h3>{title}</h3><p>{text}</p>
            </div>
          </li>)}
        </ol>
        <div className="guide-cta" data-reveal><Link to="/register" className="button gold" data-magnetic><Icon name="rocket" size={19} />{t('දැන්ම අරඹන්න', 'Start now')}</Link></div>
      </section>

      {/* ---------------------------------------------------------------- classes */}
      <section className="landing-section" id="classes" data-depth>
        <SectionHead icon="easel" eyebrow={t('පන්ති', 'Classes')} title={t('කණ්ඩායම් සහ පුද්ගලික පන්ති', 'Group and individual classes')}
          text={t('ඔබට ගැළපෙන ක්‍රමය තෝරන්න — පන්ති දෙවර්ගයේම සිසුන්ට mathsfirst.lk පද්ධතිය සම්පූර්ණයෙන්ම භාවිත කළ හැක.', 'Choose the way that suits you — students in both get full access to the mathsfirst.lk system.')} />
        <div className="class-grid">
          <TiltCard className="class-card group" delay={0} index={0}>
            <span className="class-icon"><Icon name="people" size={30} filled /></span>
            <h3>{t('කණ්ඩායම් පන්ති', 'Group classes')}</h3>
            <p>{t('එකම ශ්‍රේණියේ සිසුන් සමඟ නියමිත කාලසටහනකට අනුව ඉගෙනීම.', 'Learn with students of your grade on a regular weekly timetable.')}</p>
            <ul>{[t('ශ්‍රේණිය අනුව සතිපතා පන්ති', 'Weekly classes by grade'), t('සම්පූර්ණ විෂය නිර්දේශය ආවරණය', 'Covers the full syllabus'),
              t('පැවරුම් සහ විභාග පුහුණුව', 'Assignments and exam practice'), t('සගයන් සමඟ ඉගෙනීමේ උද්යෝගය', 'Learn and compete with classmates')].map(item => <li key={item}><Icon name="tick" size={16} />{item}</li>)}</ul>
            <a className="button outline" href={whatsappLink(t('ආයුබෝවන් සර්, කණ්ඩායම් පන්ති ගැන විස්තර දැනගන්න කැමතියි.', 'Hello Sir, I would like details about the group classes.'))} target="_blank" rel="noopener noreferrer">
              <Icon name="whatsapp" size={18} />{t('කණ්ඩායම් පන්ති ගැන අහන්න', 'Ask about group classes')}</a>
          </TiltCard>
          <TiltCard className="class-card individual" delay={120} index={1}>
            <span className="class-badge">{t('පුද්ගලික අවධානය', 'One-to-one')}</span>
            <span className="class-icon"><Icon name="person" size={30} filled /></span>
            <h3>{t('පුද්ගලික පන්ති', 'Individual classes')}</h3>
            <p>{t('ඔබේ අවශ්‍යතා සහ වේගයට ගැළපෙන සේ සකස් කළ තනි පන්ති.', 'One-to-one lessons shaped around your needs and pace.')}</p>
            <ul>{[t('ඔබට ගැළපෙන කාලවලට', 'Times that suit you'), t('දුර්වල මාතෘකා ඉලක්ක කර', 'Focused on your weak topics'),
              t('ඔබේ වේගයට ඉගැන්වීම', 'Taught at your own pace'), t('විභාග ඉලක්ක සඳහා විශේෂ සැලසුම්', 'Plans for your exam goals')].map(item => <li key={item}><Icon name="tick" size={16} />{item}</li>)}</ul>
            <a className="button gold" href={whatsappLink(t('ආයුබෝවන් සර්, පුද්ගලික පන්ති ගැන විස්තර දැනගන්න කැමතියි.', 'Hello Sir, I would like details about individual classes.'))} target="_blank" rel="noopener noreferrer">
              <Icon name="whatsapp" size={18} />{t('පුද්ගලික පන්ති ගැන අහන්න', 'Ask about individual classes')}</a>
          </TiltCard>
        </div>
      </section>

      <Pricing />
      <AppDownload />

      {/* ---------------------------------------------------------------- contact */}
      <section className="landing-section" id="contact" data-depth>
        <SectionHead icon="call" eyebrow={t('සම්බන්ධ වන්න', 'Contact')} title={t('ප්‍රශ්නයක් තිබේද? අපිට කතා කරන්න', 'Questions? Talk to us')}
          text={t('පන්ති, ලියාපදිංචිය හෝ පද්ධතිය ගැන ඕනෑම දෙයක් අහන්න.', 'Ask anything about classes, registration or the system.')} />
        <div className="contact-grid">
          <a className="contact-card whatsapp" href={whatsapp} target="_blank" rel="noopener noreferrer" data-reveal>
            <span className="contact-icon"><Icon name="whatsapp" size={30} /></span>
            <div><small>WhatsApp</small><strong>{TEACHER_PHONE_DISPLAY}</strong><span>{t('කෙලින්ම පණිවිඩයක් යවන්න', 'Send a direct message')}</span></div>
            <Icon name="right" size={20} />
          </a>
          <a className="contact-card" href={`tel:+${TEACHER_PHONE_INTL}`} data-reveal style={{ '--delay': '90ms' } as CSSProperties}>
            <span className="contact-icon call"><Icon name="call" size={28} filled /></span>
            <div><small>{t('දුරකථනය', 'Phone')}</small><strong>{TEACHER_PHONE_DISPLAY}</strong><span>{t('ඇමතුමක් ගන්න', 'Give us a call')}</span></div>
            <Icon name="right" size={20} />
          </a>
          <a className="contact-card" href="https://mathsfirst.lk" target="_blank" rel="noopener noreferrer" data-reveal style={{ '--delay': '180ms' } as CSSProperties}>
            <span className="contact-icon web"><Icon name="globe" size={28} filled /></span>
            <div><small>{t('වෙබ් අඩවිය', 'Website')}</small><strong>{APP_NAME}</strong><span>{t('ඕනෑම වෙලාවක ඉගෙන ගන්න', 'Learn any time')}</span></div>
            <Icon name="right" size={20} />
          </a>
        </div>
      </section>

      {/* ---------------------------------------------------------------- call to action */}
      <section className="landing-cta" data-reveal data-depth>
        <span className="cta-glyph" aria-hidden="true">∑</span>
        <div>
          <h2>{t('අදම ඔබේ ගණිත ගමන අරඹන්න', 'Start your maths journey today')}</h2>
          <p>{t('සිසු සහ දෙමාපිය ගිණුම් එකවර — මිනිත්තු කිහිපයකින්.', 'Student and parent accounts together — in a few minutes.')}</p>
        </div>
        <div className="hero-cta">
          <Link to="/register" className="button gold" data-magnetic><Icon name="personAdd" size={19} />{t('ලියාපදිංචි වන්න', 'Sign up')}</Link>
          <Link to="/login" className="button outline light" data-magnetic><Icon name="login" size={19} />{t('පිවිසෙන්න', 'Log in')}</Link>
        </div>
      </section>
    </main>
    <div className="landing-footer"><SiteFooter /></div>
    <a className="whatsapp-fab" href={whatsapp} target="_blank" rel="noopener noreferrer" aria-label={`WhatsApp ${TEACHER_PHONE_DISPLAY}`}>
      <Icon name="whatsapp" size={30} />
    </a>
  </div></>
}

/** Rupee amount that rolls smoothly to a new value (used when switching monthly/annual billing). */
function RollingNumber({ value }: { value: number }) {
  const [shown, setShown] = useState(value)
  const from = useRef(value)
  useEffect(() => {
    if (reducedMotion()) { setShown(value); from.current = value; return }
    const start = performance.now(), begin = from.current
    let raf = 0
    const step = (now: number) => {
      const k = Math.min(1, (now - start) / 650)
      const next = Math.round(begin + (value - begin) * (1 - Math.pow(1 - k, 3)))
      setShown(next); from.current = next
      if (k < 1) raf = requestAnimationFrame(step)
    }
    raf = requestAnimationFrame(step)
    // Browsers pause animation frames in hidden tabs; make sure the right price always lands.
    const settle = window.setTimeout(() => { cancelAnimationFrame(raf); setShown(value); from.current = value }, 800)
    return () => { cancelAnimationFrame(raf); window.clearTimeout(settle) }
  }, [value])
  return <>{shown.toLocaleString('en')}</>
}

type Billing = 'monthly' | 'annual'
const rupees = (value: number) => `Rs. ${value.toLocaleString('en')}`

/** Subscription plans: Grade 6–8 and Grade 9–11, monthly or annual, each with a 14-day free trial. */
function Pricing() {
  const { t } = useLanguage()
  const [billing, setBilling] = useState<Billing>('monthly')
  const plans = [
    { id: 'junior', grades: '6–8', name: t('කනිෂ්ඨ', 'Junior'), icon: 'school' as IconName, monthly: 799, annual: 7998, featured: false,
      tagline: t('6, 7 සහ 8 ශ්‍රේණි සඳහා ශක්තිමත් පදනමක්.', 'Strong foundations for Grades 6, 7 and 8.'),
      perks: [t('6–8 ශ්‍රේණි විෂය නිර්දේශය, සිංහල සහ ඉංග්‍රීසි', 'Grade 6–8 syllabus, Sinhala and English'), t('ඔබේ ශ්‍රේණියට ක්‍රීඩා මට්ටම් 100', '100 Game Mode levels for your grade'),
        t('පුහුණුව සහ ක්ෂණික ලකුණු', 'Practice with instant marking'), t('ඕනෑම වේලාවක ගණිත සහායක', 'Maths tutor, any time'), t('දෙමාපිය ගිණුම සහ වාර්තා', 'Parent account and reports')] },
    { id: 'senior', grades: '9–11', name: t('ජ්‍යෙෂ්ඨ', 'Senior'), icon: 'trophy' as IconName, monthly: 999, annual: 9998, featured: true,
      tagline: t('9, 10 සහ 11 ශ්‍රේණි — සා/පෙළ දක්වා.', 'Grades 9, 10 and 11 — all the way to O/L.'),
      perks: [t('9–11 ශ්‍රේණි විෂය නිර්දේශය, සිංහල සහ ඉංග්‍රීසි', 'Grade 9–11 syllabus, Sinhala and English'), t('ඔබේ ශ්‍රේණියට ක්‍රීඩා මට්ටම් 100', '100 Game Mode levels for your grade'),
        t('සා/පෙළ ඉලක්ක කළ පුහුණුව', 'Practice that builds towards O/L'), t('ඕනෑම වේලාවක ගණිත සහායක', 'Maths tutor, any time'), t('දෙමාපිය ගිණුම සහ වාර්තා', 'Parent account and reports')] },
  ]
  const services: [IconName, string, string][] = [
    ['book', t('සම්පූර්ණ පාඩම්', 'Every lesson'), t('පෙළපොතට අනුව පාඩම්, වැඩ කළ උදාහරණ සහ සාරාංශ.', 'Textbook-based lessons, worked examples and summaries.')],
    ['calculator', t('පුහුණු ප්‍රශ්න', 'Practice questions'), t('එක් එක් පාඩමට ප්‍රශ්න, ක්ෂණික ලකුණු සහ පැහැදිලි කිරීම්.', 'Questions for every lesson with instant marks and explanations.')],
    ['game', t('ක්‍රීඩා ප්‍රකාරය', 'Game Mode'), t('මිනිත්තු 10ක ප්‍රශ්නාවලි, XP, කාසි සහ පාඩම් ක්‍රීඩා.', '10-minute quizzes, XP, coins and lesson games.')],
    ['spark', t('ගණිත සහායක', 'Maths tutor'), t('සිංහල, ඉංග්‍රීසි හෝ සිංග්ලිෂ් වලින් පියවරෙන් පියවර උදව්.', 'Step-by-step help in Sinhala, English or Singlish.')],
    ['file', t('ටියුට් සහ පැවරුම්', 'Tutes & assignments'), t('ගුරුවරයාගේ ටියුට් බාගෙන පිළිතුරු උඩුගත කරන්න.', 'Download the teacher’s tutes and upload your answers.')],
    ['chart', t('ප්‍රගති වාර්තා', 'Progress reports'), t('දුර්වල මාතෘකා සහ ලකුණු — සිසුන්ට සහ දෙමාපියන්ට.', 'Weak topics and scores — for students and parents.')],
    ['messages', t('ගුරු පණිවිඩ', 'Teacher messages'), t('ප්‍රශ්න සහ නිවේදන කෙලින්ම ගුරුවරයාගෙන්.', 'Questions and notices straight from the teacher.')],
    ['phone', t('ජංගම ඇප් එක', 'Mobile app'), t('එකම ගිණුමෙන් දුරකථනයෙන් සහ පරිගණකයෙන්.', 'The same account on phone and computer.')],
  ]
  return <section className="landing-section pricing" id="pricing" data-depth>
    <SectionHead icon="gift" eyebrow={t('දායකත්ව සැලසුම්', 'Subscription plans')} title={t('ඔබේ ශ්‍රේණියට ගැළපෙන සැලසුම', 'A plan for every grade')}
      text={t('දින 14ක් නොමිලේ උත්සාහ කරන්න. පසුව මාසිකව හෝ වාර්ෂිකව — වාර්ෂිකව ගෙවා තවත් ඉතිරි කරගන්න.', 'Try everything free for 14 days. Then pay monthly or yearly — and save more with yearly.')} />
    <div className="billing-switch" role="radiogroup" aria-label={t('ගෙවීමේ කාලය', 'Billing period')} data-reveal data-billing={billing}>
      <span className="billing-thumb" aria-hidden="true" />
      {(['monthly', 'annual'] as Billing[]).map(option => <button key={option} type="button" role="radio" aria-checked={billing === option} onClick={() => setBilling(option)}>
        {option === 'monthly' ? t('මාසික', 'Monthly') : <>{t('වාර්ෂික', 'Annual')} <em>{t('17% ඉතිරියි', 'Save 17%')}</em></>}
      </button>)}
    </div>
    <div className="plan-grid">{plans.map((plan, index) => {
      const price = billing === 'monthly' ? plan.monthly : plan.annual
      const saving = plan.monthly * 12 - plan.annual
      return <TiltCard key={plan.id} index={index} delay={index * 120} className={`plan-card ${plan.featured ? 'featured' : ''}`}>
        <span className="plan-glyph" aria-hidden="true">{plan.grades}</span>
        <span className="trial-ribbon"><Icon name="gift" size={14} filled />{t('දින 14 නොමිලේ', '14 days free')}</span>
        <div className="plan-head">
          <span className="plan-icon"><Icon name={plan.icon} size={26} filled /></span>
          <div><small>{t(`${plan.grades} ශ්‍රේණි`, `Grade ${plan.grades}`)}</small><h3>{plan.name}</h3></div>
          {plan.featured && <span className="plan-badge"><Icon name="star" size={13} filled />{t('සා/පෙළ සූදානම', 'O/L ready')}</span>}
        </div>
        <p className="plan-tagline">{plan.tagline}</p>
        <div className="plan-price">
          <span className="currency">Rs.</span><strong><RollingNumber value={price} /></strong>
          <span className="per">/ {billing === 'monthly' ? t('මසකට', 'month') : t('වසරකට', 'year')}</span>
        </div>
        <p className="plan-note">{billing === 'annual'
          ? <><Icon name="tick" size={14} />{t(`මසකට ${rupees(Math.round(plan.annual / 12))} පමණ · ${rupees(saving)} ඉතිරියි`, `About ${rupees(Math.round(plan.annual / 12))} a month · save ${rupees(saving)}`)}</>
          : <><Icon name="gift" size={14} />{t(`වාර්ෂිකව ගෙවා ${rupees(saving)} ඉතිරි කරගන්න`, `Switch to yearly and save ${rupees(saving)}`)}</>}</p>
        <ul className="plan-perks">{plan.perks.map(perk => <li key={perk}><Icon name="tick" size={15} />{perk}</li>)}</ul>
        <Link to="/register" className={`button ${plan.featured ? 'gold' : 'primary'} full`}><Icon name="rocket" size={18} />{t('දින 14ක නොමිලේ අත්හදා බැලීම අරඹන්න', 'Start 14-day free trial')}</Link>
      </TiltCard>
    })}</div>
    <div className="services" data-reveal>
      <h3><Icon name="layers" size={18} filled />{t('සෑම සැලසුමකම ඇතුළත් සේවා', 'Included in every plan')}</h3>
      <ul>{services.map(([icon, title, text], index) => <li key={title} style={{ '--k': index } as CSSProperties}>
        <span><Icon name={icon} size={20} filled /></span><div><strong>{title}</strong><p>{text}</p></div>
      </li>)}</ul>
      <p className="pricing-foot">{t('මිල ගණන් ශ්‍රී ලංකා රුපියල්වලින්. ගෙවීම් ගැන ප්‍රශ්න ඇත්නම් WhatsApp කරන්න.', 'Prices in Sri Lankan rupees. Questions about payment? Message us on WhatsApp.')}</p>
    </div>
  </section>
}

/** The phone in the app section: an install screen that downloads, installs and opens the app, on a loop. */
function InstallPhone() {
  const { t } = useLanguage()
  const [progress, setProgress] = useState(reducedMotion() ? 100 : 0)
  useEffect(() => {
    if (reducedMotion()) return
    let value = 0
    const id = window.setInterval(() => { value = value >= 160 ? 0 : value + 2; setProgress(Math.min(100, value)) }, 60)
    return () => window.clearInterval(id)
  }, [])
  const done = progress >= 100
  return <PhoneFrame tilt="left" label={t('mathsfirst.lk ජංගම ඇප් එක ස්ථාපනය කිරීම', 'Installing the mathsfirst.lk mobile app')}>
    <div className="install-screen">
      <div className={`install-icon ${done ? 'ready' : ''}`} aria-hidden="true">
        <svg viewBox="0 0 100 100"><circle cx="50" cy="50" r="46" /><circle className="ring" cx="50" cy="50" r="46" style={{ strokeDashoffset: 289 - 289 * progress / 100 }} /></svg>
        <span>∑</span>
      </div>
      <strong className="install-name">mathsfirst.lk</strong>
      <span className="install-dev">Sarath C. Pathirana</span>
      <div className="install-tags"><span>{t('අධ්‍යාපනය', 'Education')}</span><span>{t('6–11 ශ්‍රේණි', 'Grades 6–11')}</span><span>{t('සිං / ඉං', 'Sin / Eng')}</span></div>
      <div className={`install-button ${done ? 'ready' : ''}`}>
        <i style={{ width: `${progress}%` }} />
        <span>{done ? t('විවෘත කරන්න', 'Open') : t(`ස්ථාපනය වෙමින්… ${progress}%`, `Installing… ${progress}%`)}</span>
      </div>
      <div className="install-shots" aria-hidden="true">
        <div className="shot s1"><Icon name="game" size={20} filled /><b>{t('ක්‍රීඩා', 'Game')}</b><i /><i /></div>
        <div className="shot s2"><Icon name="spark" size={20} filled /><b>{t('සහායක', 'Tutor')}</b><i /><i /></div>
        <div className="shot s3"><Icon name="chart" size={20} filled /><b>{t('වාර්තා', 'Reports')}</b><i /><i /></div>
      </div>
      <ul className="install-points">
        <li><Icon name="bell" size={15} filled />{t('ප්‍රශ්නාවලි සහ පණිවිඩ දැනුම්දීම්', 'Quiz and message alerts')}</li>
        <li><Icon name="shield" size={15} filled />{t('ඔබේ ගිණුමෙන්ම පිවිසෙන්න', 'Log in with your own account')}</li>
      </ul>
    </div>
  </PhoneFrame>
}

/** Download the Android app: Google Play (when the store link is set) or the APK file straight from the site. */
function AppDownload() {
  const { t } = useLanguage()
  const steps: [IconName, string, string][] = [
    ['download', t('බාගන්න', 'Download'), t('Google Play වෙතින් හෝ APK ගොනුව කෙලින්ම.', 'From Google Play, or the APK file directly.')],
    ['android', t('ස්ථාපනය කරන්න', 'Install'), t('APK සඳහා Android ඉල්ලන විට මෙම මූලාශ්‍රයට අවසර දෙන්න.', 'For the APK, allow this source when Android asks.')],
    ['login', t('පිවිසෙන්න', 'Log in'), t('ඔබේ mathsfirst.lk ඊමේල් සහ මුරපදයෙන්.', 'With your mathsfirst.lk email and password.')],
  ]
  return <section className="landing-section app-section" id="app" data-depth>
    <div className="app-panel" data-reveal>
      <span className="app-orb o1" aria-hidden="true" /><span className="app-orb o2" aria-hidden="true" />
      <span className="app-glyph a1" aria-hidden="true">π</span><span className="app-glyph a2" aria-hidden="true">√x</span><span className="app-glyph a3" aria-hidden="true">∞</span>
      <div className="app-copy">
        <span className="eyebrow app-eyebrow"><Icon name="phone" size={15} filled />{t('mathsfirst.lk ජංගම ඇප් එක', 'The mathsfirst.lk mobile app')}</span>
        <h2>{t('ගණිතය, ', 'Maths in ')}<span className="app-gold">{t('ඔබේ සාක්කුවේ.', 'your pocket.')}</span></h2>
        <p>{t('පාඩම්, ක්‍රීඩා ප්‍රකාරය, ගණිත සහායකයා සහ දෙමාපිය වාර්තා — ඔබේ Android දුරකථනයෙන් ඕනෑම තැනක. වෙබ් අඩවියේ ගිණුමම භාවිත කරන්න.',
          'Lessons, Game Mode, the maths tutor and parent reports — anywhere, on your Android phone. Use the same account as the website.')}</p>
        <div className="store-buttons">
          {PLAY_STORE_URL
            ? <a className="store-badge play" href={PLAY_STORE_URL} target="_blank" rel="noopener noreferrer" data-magnetic>
              <Icon name="playStore" size={30} /><span><small>{t('ලබා ගන්න', 'GET IT ON')}</small><strong>Google Play</strong></span></a>
            : <span className="store-badge play soon" aria-disabled="true">
              <Icon name="playStore" size={30} /><span><small>{t('ඉක්මනින්', 'COMING SOON')}</small><strong>Google Play</strong></span></span>}
          <a className="store-badge apk" href={APK_URL} download data-magnetic>
            <Icon name="android" size={30} /><span><small>{t('කෙලින්ම බාගන්න', 'DOWNLOAD THE')}</small><strong>{t('APK ගොනුව', 'APK file')}</strong></span>
            <Icon name="download" size={18} /></a>
        </div>
        <ol className="app-steps">{steps.map(([icon, title, text], index) => <li key={title} style={{ '--k': index } as CSSProperties}>
          <span className="app-step-num">{index + 1}</span>
          <div><strong><Icon name={icon} size={16} filled />{title}</strong><p>{text}</p></div>
        </li>)}</ol>
      </div>
      <div className="app-visual">
        <div className="app-halo" aria-hidden="true" />
        <span className="dl-chip c1" aria-hidden="true"><Icon name="bell" size={14} filled />{t('නව ප්‍රශ්නාවලිය සූදානම්', 'New quiz ready')}</span>
        <span className="dl-chip c2" aria-hidden="true"><Icon name="trophy" size={14} filled />+70 XP</span>
        <span className="dl-chip c3" aria-hidden="true"><Icon name="android" size={14} />Android</span>
        <InstallPhone />
      </div>
    </div>
  </section>
}
