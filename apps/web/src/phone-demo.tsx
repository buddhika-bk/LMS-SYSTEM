import { useEffect, useRef, useState, type CSSProperties, type ReactNode } from 'react'
import { useLanguage } from './language'
import { Icon, type IconName } from './ui'

/**
 * Interactive phone previews for the home page: a modern phone frame (Dynamic Island, side buttons) showing a
 * miniature of the real mobile app. Tabs work, the quiz can be answered, the tutor chat replies, and the parent
 * view switches between children. Until a visitor taps, the demo plays through its tabs on its own.
 */
export function PhoneFrame({ children, tilt = 'left', label }: { children: ReactNode; tilt?: 'left' | 'right'; label: string }) {
  const [time, setTime] = useState(() => new Date())
  useEffect(() => { const id = window.setInterval(() => setTime(new Date()), 30000); return () => window.clearInterval(id) }, [])
  return <div className={`phone tilt-${tilt}`} role="group" aria-label={label}>
    <span className="phone-btn b1" aria-hidden="true" /><span className="phone-btn b2" aria-hidden="true" /><span className="phone-btn b3" aria-hidden="true" />
    <div className="phone-glass">
      <div className="phone-status" aria-hidden="true">
        <span>{time.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })}</span>
        <span className="island" />
        <span className="status-icons"><i /><i /><i /><b /></span>
      </div>
      {children}
      <span className="home-indicator" aria-hidden="true" />
    </div>
  </div>
}

/** Cycles through tabs every few seconds until the visitor interacts, and only while the phone is on screen. */
function useAutoTabs<T extends string>(tabs: T[], ms = 4200) {
  const [tab, setTab] = useState<T>(tabs[0])
  const [manual, setManual] = useState(false)
  const box = useRef<HTMLDivElement>(null)
  const [onScreen, setOnScreen] = useState(false)
  useEffect(() => {
    const el = box.current
    if (!el || !('IntersectionObserver' in window)) return
    const observer = new IntersectionObserver(([entry]) => setOnScreen(entry.isIntersecting), { threshold: .35 })
    observer.observe(el)
    return () => observer.disconnect()
  }, [])
  useEffect(() => {
    if (manual || !onScreen || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return
    const id = window.setInterval(() => setTab(current => tabs[(tabs.indexOf(current) + 1) % tabs.length]), ms)
    return () => window.clearInterval(id)
  }, [manual, onScreen, tabs, ms])
  const choose = (next: T) => { setManual(true); setTab(next) }
  return { tab, choose, box, stop: () => setManual(true) }
}

function TabBar<T extends string>({ items, tab, choose }: { items: [T, IconName, string][]; tab: T; choose: (tab: T) => void }) {
  return <nav className="app-tabs" aria-label="Demo tabs">{items.map(([key, icon, label]) =>
    <button key={key} type="button" className={tab === key ? 'on' : ''} aria-pressed={tab === key} onClick={() => choose(key)}>
      <Icon name={icon} size={18} filled={tab === key} /><span>{label}</span></button>)}</nav>
}

/* ======================================================================== student */

type StudentTab = 'home' | 'game' | 'tutor' | 'me'
const studentTabs: StudentTab[] = ['home', 'game', 'tutor', 'me']

export function StudentPhone() {
  const { t } = useLanguage()
  const { tab, choose, box, stop } = useAutoTabs(studentTabs)
  return <div ref={box} className="phone-holder"><PhoneFrame tilt="right" label={t('සිසු ජංගම යෙදුමේ ආදර්ශනය', 'Student mobile app demo')}>
    <div className="app-screen student" onPointerDown={stop}>
      <div className="app-view" key={tab}>
        {tab === 'home' && <StudentHome go={choose} />}
        {tab === 'game' && <StudentGame />}
        {tab === 'tutor' && <StudentTutor />}
        {tab === 'me' && <StudentProfile />}
      </div>
      <TabBar tab={tab} choose={choose} items={[['home', 'home', t('මුල', 'Home')], ['game', 'game', t('ක්‍රීඩා', 'Game')],
        ['tutor', 'spark', t('සහායක', 'Tutor')], ['me', 'person', t('මම', 'Me')]]} />
    </div>
  </PhoneFrame></div>
}

function StudentHome({ go }: { go: (tab: StudentTab) => void }) {
  const { t } = useLanguage()
  return <>
    <header className="app-head"><div><small>{t('සුබ උදෑසනක්', 'Good morning')}</small><strong>{t('ආයුබෝවන්, නිමල් 👋', 'Hello, Nimal 👋')}</strong></div><span className="app-avatar">N</span></header>
    <div className="app-stats">
      <span><Icon name="star" size={14} filled /><b>1,240</b><small>XP</small></span>
      <span><Icon name="coins" size={14} filled /><b>86</b><small>{t('කාසි', 'Coins')}</small></span>
      <span><Icon name="fire" size={14} filled /><b>5</b><small>{t('දින', 'Days')}</small></span>
    </div>
    <button type="button" className="app-hero" onClick={() => go('game')}>
      <small>{t('දිගටම යන්න', 'Continue')}</small><strong>{t('පාඩම 9 · භාග', 'Lesson 9 · Fractions')}</strong>
      <i style={{ '--w': '68%' } as CSSProperties} /><span>68% · {t('මට්ටම 8 විවෘතයි', 'Level 8 unlocked')} <Icon name="right" size={12} /></span>
    </button>
    <p className="app-label">{t('අද', 'Today')}</p>
    <ul className="app-list">
      <li><span className="dot gold" /><b>{t('මට්ටම 7 සමත්!', 'Level 7 passed!')}</b><em>+64 XP</em></li>
      <li><span className="dot blue" /><b>{t('භාග ටියුට් 2', 'Fractions tute 2')}</b><em>{t('නව', 'New')}</em></li>
      <li><span className="dot green" /><b>{t('පැවරුම ලකුණු කළා', 'Assignment marked')}</b><em>18/20</em></li>
    </ul>
  </>
}

type Question = { q: string; options: string[]; answer: number }

function StudentGame() {
  const { t } = useLanguage()
  const questions: Question[] = [
    { q: '3/4 + 1/8 = ?', options: ['7/8', '4/12', '1/2', '5/8'], answer: 0 },
    { q: t('2/3 සරලම ආකාරයට? 8/12', 'Simplify 8/12'), options: ['4/6', '2/3', '3/4', '1/2'], answer: 1 },
    { q: '1/2 × 3/5 = ?', options: ['4/7', '3/10', '3/7', '5/6'], answer: 1 },
  ]
  const [playing, setPlaying] = useState(false)
  const [index, setIndex] = useState(0)
  const [picked, setPicked] = useState<number | null>(null)
  const [score, setScore] = useState(0)
  const [left, setLeft] = useState(600)
  useEffect(() => {
    if (!playing) return
    const id = window.setInterval(() => setLeft(value => Math.max(0, value - 1)), 1000)
    return () => window.clearInterval(id)
  }, [playing])
  const done = index >= questions.length
  function pick(option: number) {
    if (picked !== null) return
    setPicked(option)
    if (option === questions[index].answer) setScore(value => value + 1)
    window.setTimeout(() => { setPicked(null); setIndex(value => value + 1) }, 900)
  }
  const clock = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`
  if (!playing) return <>
    <header className="app-head"><div><small>{t('ක්‍රීඩා ප්‍රකාරය', 'Game Mode')}</small><strong>{t('නවීන ඉංජිනේරු නගරය', 'Engineering City')}</strong></div><span className="app-chip"><Icon name="trophy" size={12} filled />7/100</span></header>
    <div className="level-path">{[1, 2, 3, 4, 5, 6, 7, 8, 9].map(level => <span key={level} className={level < 8 ? 'done' : level === 8 ? 'now' : 'lock'}
      style={{ '--i': level } as CSSProperties}>{level < 8 ? <Icon name="tick" size={12} /> : level === 8 ? level : <Icon name="lock" size={11} />}</span>)}</div>
    <div className="level-card">
      <small>{t('මට්ටම 8', 'Level 8')}</small><strong>{t('භාග · 2 කොටස', 'Fractions · Part 2')}</strong>
      <ul><li><Icon name="calculator" size={12} />{t('ප්‍රශ්න 10', '10 questions')}</li><li><Icon name="timer" size={12} />{t('මිනි. 10', '10 min')}</li><li><Icon name="star" size={12} filled />70 XP</li></ul>
      <button type="button" onClick={() => setPlaying(true)}><Icon name="play" size={14} filled />{t('ප්‍රශ්නාවලිය අරඹන්න', 'Start quiz')}</button>
    </div>
  </>
  if (done) return <div className="quiz-done">
    <span className="burst"><Icon name="trophy" size={34} filled /></span>
    <strong>{t('නියමයි!', 'Great work!')}</strong><p>{t(`ලකුණු ${score}/${questions.length}`, `Score ${score}/${questions.length}`)} · +{score * 20} XP</p>
    <button type="button" onClick={() => { setPlaying(false); setIndex(0); setScore(0); setLeft(600) }}>{t('නැවත', 'Play again')}</button>
  </div>
  const question = questions[index]
  return <div className="quiz-demo">
    <div className="quiz-top"><span>{t(`ප්‍රශ්නය ${index + 1}/10`, `Question ${index + 1} of 10`)}</span><span className={`quiz-timer-mini ${left < 120 ? 'warn' : ''}`}><Icon name="timer" size={12} />{clock}</span></div>
    <div className="quiz-bar"><i style={{ width: `${(index + 1) * 10}%` }} /></div>
    <strong className="quiz-q">{question.q}</strong>
    <div className="quiz-options">{question.options.map((option, i) => <button key={option} type="button" onClick={() => pick(i)}
      className={picked === null ? '' : i === question.answer ? 'right' : i === picked ? 'wrong' : 'dim'}><b>{String.fromCharCode(65 + i)}</b>{option}</button>)}</div>
  </div>
}

function StudentTutor() {
  const { t } = useLanguage()
  const answers: Record<string, string[]> = {
    a: ['bhaga ekathu karanne kohomada? 1/2 + 1/3', 'Hari, api step by step karamu! Mulinma denominators samana karamu: 1/2 = 3/6, 1/3 = 2/6. Dan 3/6 + 2/6 = 5/6. Uththaraya 5/6 ✓'],
    b: [t('ත්‍රිකෝණයක වර්ගඵලය?', 'Area of a triangle?'), t('වර්ගඵලය = ½ × පාදය × උස. උදා: පාදය 8 cm, උස 5 cm → ½ × 8 × 5 = 20 cm²', 'Area = ½ × base × height. e.g. base 8 cm, height 5 cm → ½ × 8 × 5 = 20 cm²')],
    c: ['2x + 3 = 11', t('දෙපැත්තෙන්ම 3 අඩු කරන්න: 2x = 8. දෙකෙන් බෙදන්න: x = 4 ✓', 'Subtract 3 from both sides: 2x = 8. Divide by 2: x = 4 ✓')],
  }
  const [chat, setChat] = useState<[string, string][]>([['me', answers.a[0]], ['bot', answers.a[1]]])
  const [typing, setTyping] = useState(false)
  const log = useRef<HTMLDivElement>(null)
  useEffect(() => { log.current?.scrollTo({ top: log.current.scrollHeight, behavior: 'smooth' }) }, [chat, typing])
  function ask(key: string) {
    if (typing) return
    setChat(current => [...current, ['me', answers[key][0]]])
    setTyping(true)
    window.setTimeout(() => { setTyping(false); setChat(current => [...current, ['bot', answers[key][1]]]) }, 1100)
  }
  return <>
    <header className="app-head"><div><small>{t('සිංහල · English · Singlish', 'Sinhala · English · Singlish')}</small><strong>{t('ගණිත සහායක', 'Maths tutor')}</strong></div><span className="app-avatar gold">∑</span></header>
    <div className="chat" ref={log}>{chat.map(([who, text], i) => <p key={i} className={who}>{text}</p>)}
      {typing && <p className="bot typing"><i /><i /><i /></p>}</div>
    <div className="chat-chips">{(['b', 'c'] as const).map(key => <button key={key} type="button" onClick={() => ask(key)}>{answers[key][0]}</button>)}</div>
  </>
}

function StudentProfile() {
  const { t } = useLanguage()
  return <>
    <div className="profile-hero"><span className="big-avatar">🧑🏽‍🎓</span><strong>Nimal Perera</strong><small>{t('10 ශ්‍රේණිය · නවීන ඉංජිනේරු නගරය', 'Grade 10 · Engineering City')}</small>
      <div className="xp-ring"><i style={{ '--w': '72%' } as CSSProperties} /><span>{t('ලෙවල් 12 → 13', 'Rank 12 → 13')}</span></div></div>
    <p className="app-label">{t('ජයග්‍රහණ', 'Achievements')}</p>
    <div className="badges">{([['trophy', t('පළමු ජය', 'First win')], ['fire', t('දින 5', '5-day streak')], ['star', '10/10'], ['award', t('වේගවත්', 'Speedy')]] as [IconName, string][])
      .map(([icon, label], i) => <span key={i} style={{ '--i': i } as CSSProperties}><Icon name={icon} size={18} filled />{label}</span>)}</div>
    <ul className="app-list compact">
      <li><Icon name="book" size={14} filled /><b>{t('සම්පූර්ණ කළ පාඩම්', 'Lessons done')}</b><em>14</em></li>
      <li><Icon name="game" size={14} filled /><b>{t('සමත් මට්ටම්', 'Levels passed')}</b><em>7</em></li>
    </ul>
  </>
}

/* ======================================================================== parent */

type ParentTab = 'overview' | 'reports' | 'alerts'
const parentTabs: ParentTab[] = ['overview', 'reports', 'alerts']

export function ParentPhone() {
  const { t } = useLanguage()
  const { tab, choose, box, stop } = useAutoTabs(parentTabs, 4600)
  const children = [
    { name: 'Nimal', grade: 10, score: 86, lessons: 14, tutes: 7, week: [62, 80, 70, 92, 86], topics: [[t('භාග', 'Fractions'), 92], [t('ලඝුගණක', 'Logarithms'), 78], [t('වෘත්ත', 'Circles'), 64], [t('වර්ගඵලය', 'Area'), 85]] },
    { name: 'Sachini', grade: 9, score: 74, lessons: 9, tutes: 5, week: [55, 68, 72, 60, 81], topics: [[t('සමීකරණ', 'Equations'), 81], [t('ප්‍රතිශත', 'Percentages'), 70], [t('පයිතගරස්', 'Pythagoras'), 58], [t('කුලක', 'Sets'), 88]] },
  ] as const
  const [child, setChild] = useState(0)
  const kid = children[child]
  return <div ref={box} className="phone-holder"><PhoneFrame tilt="left" label={t('දෙමාපිය ජංගම යෙදුමේ ආදර්ශනය', 'Parent mobile app demo')}>
    <div className="app-screen parent" onPointerDown={stop}>
      <header className="app-head"><div><small>{t('දෙමාපිය ගිණුම', 'Parent account')}</small><strong>{t('ආයුබෝවන්, කමලා', 'Hello, Kamala')}</strong></div><span className="app-avatar">K</span></header>
      <div className="kid-switch" role="radiogroup" aria-label={t('දරුවා', 'Child')}>{children.map((item, i) =>
        <button key={item.name} type="button" role="radio" aria-checked={child === i} className={child === i ? 'on' : ''} onClick={() => setChild(i)}>
          <span>{item.name[0]}</span>{item.name}<small>G{item.grade}</small></button>)}</div>
      <div className="app-view" key={`${tab}-${child}`}>
        {tab === 'overview' && <>
          <div className="parent-score">
            <div className="ring" style={{ '--v': kid.score } as CSSProperties}><b>{kid.score}%</b><small>{t('සාමාන්‍යය', 'Average')}</small></div>
            <ul><li><b>{kid.lessons}</b>{t('පාඩම්', 'Lessons')}</li><li><b>{kid.tutes}</b>{t('ටියුට්', 'Tutes')}</li><li><b>2/3</b>{t('පැවරුම්', 'Tasks')}</li></ul>
          </div>
          <p className="app-label">{t('මෙම සතිය', 'This week')}</p>
          <div className="week-bars">{kid.week.map((value, i) => <span key={i} style={{ '--h': `${value}%`, '--i': i } as CSSProperties}><i />{['M', 'T', 'W', 'T', 'F'][i]}</span>)}</div>
        </>}
        {tab === 'reports' && <>
          <p className="app-label">{t('මාතෘකා අනුව', 'By topic')}</p>
          <ul className="topic-bars">{kid.topics.map(([name, value], i) => <li key={name} style={{ '--w': `${value}%`, '--i': i } as CSSProperties}>
            <span><b>{name}</b><em>{value}%</em></span><i /></li>)}</ul>
          <p className="tip"><Icon name="bulb" size={14} filled />{t(`${kid.topics.slice().sort((a, b) => a[1] - b[1])[0][0]} තව පුහුණු වීම හොඳයි.`, `More practice on ${kid.topics.slice().sort((a, b) => a[1] - b[1])[0][0]} will help.`)}</p>
        </>}
        {tab === 'alerts' && <ul className="alerts">
          {([['check', 'green', t('ප්‍රශ්නාවලිය සමත් · 9/10', 'Quiz passed · 9/10'), t('විනාඩි 5කට පෙර', '5 min ago')],
            ['file', 'blue', t('නව පැවරුමක්: භාග', 'New assignment: Fractions'), t('අද', 'Today')],
            ['messages', 'gold', t('ගුරුවරයාගෙන් පණිවිඩයක්', 'Message from the teacher'), t('ඊයේ', 'Yesterday')],
            ['award', 'lilac', t(`${kid.name} ටියුට් ${kid.tutes}ක් සම්පූර්ණ කළා`, `${kid.name} finished ${kid.tutes} tutes`), t('ඊයේ', 'Yesterday')]] as [IconName, string, string, string][])
            .map(([icon, tone, text, when], i) => <li key={text} style={{ '--i': i } as CSSProperties}><span className={`alert-icon ${tone}`}><Icon name={icon} size={15} filled /></span><div><b>{text}</b><small>{when}</small></div></li>)}
        </ul>}
      </div>
      <TabBar tab={tab} choose={choose} items={[['overview', 'chart', t('දළ විශ්ලේෂණය', 'Overview')], ['reports', 'bars', t('වාර්තා', 'Reports')], ['alerts', 'bell', t('දැනුම්දීම්', 'Alerts')]]} />
    </div>
  </PhoneFrame></div>
}
