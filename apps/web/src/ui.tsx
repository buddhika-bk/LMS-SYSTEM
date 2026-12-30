import { useLanguage, type Locale } from './language'
import type { ComponentProps, ReactNode } from 'react'
import {
  add, addOutline, alertCircle, alertCircleOutline, barChart, barChartOutline, book, bookOutline, calculator, calculatorOutline, calendar, calendarOutline, camera, cameraOutline, chatbubbles, chatbubblesOutline, checkmarkCircle, checkmarkCircleOutline, chevronBack, chevronBackOutline, chevronForward, chevronForwardOutline, close, closeOutline, cube, cubeOutline, documentText, documentTextOutline, ellipsisHorizontal, ellipsisHorizontalOutline, flame, flameOutline, gameController, gameControllerOutline, grid, gridOutline, helpCircle, helpCircleOutline, home, homeOutline, list, listOutline, lockClosed, lockClosedOutline, map, mapOutline, menu, menuOutline, notifications, notificationsOutline, open, openOutline, people, peopleOutline, personCircle, personCircleOutline, ribbon, ribbonOutline, school, schoolOutline, search, searchOutline, settings, settingsOutline, shapes, shapesOutline, sparkles, sparklesOutline, star, starOutline, statsChart, statsChartOutline, time, timeOutline, wallet, walletOutline,
  sunny, sunnyOutline, moon, moonOutline, language, languageOutline, globe, globeOutline,
  logoWhatsapp, call, callOutline, mail, mailOutline, videocam, videocamOutline, location, locationOutline, shieldCheckmark, shieldCheckmarkOutline,
  trophy, trophyOutline, rocket, rocketOutline, bulb, bulbOutline, layers, layersOutline, person, personOutline, personAdd, personAddOutline,
  logoGooglePlaystore, logoAndroid, download, downloadOutline, phonePortrait, phonePortraitOutline, gift, giftOutline,
  logIn, logInOutline, arrowDown, arrowDownOutline, checkmark, checkmarkOutline, playCircle, playCircleOutline, easel, easelOutline, timer, timerOutline, pulse, pulseOutline,
} from 'ionicons/icons'

/**
 * iOS-style icons (Ionicons, MIT licence): an outline form, and a filled form for selected tabs and emphasis,
 * the way iPhone tab bars work. Ionicons ship as SVG data URIs; they are drawn inline so currentColor applies.
 */
const icons = {
  add: [addOutline, add],
  alert: [alertCircleOutline, alertCircle],
  back: [chevronBackOutline, chevronBack],
  right: [chevronForwardOutline, chevronForward],
  diagonal: [openOutline, open],
  award: [ribbonOutline, ribbon],
  book: [bookOutline, book],
  calculator: [calculatorOutline, calculator],
  calendar: [calendarOutline, calendar],
  camera: [cameraOutline, camera],
  close: [closeOutline, close],
  bars: [barChartOutline, barChart],
  chart: [statsChartOutline, statsChart],
  check: [checkmarkCircleOutline, checkmarkCircle],
  clock: [timeOutline, time],
  cube: [cubeOutline, cube],
  home: [homeOutline, home],
  file: [documentTextOutline, documentText],
  fire: [flameOutline, flame],
  function: [shapesOutline, shapes],
  school: [schoolOutline, school],
  help: [helpCircleOutline, helpCircle],
  menu: [menuOutline, menu],
  bell: [notificationsOutline, notifications],
  search: [searchOutline, search],
  settings: [settingsOutline, settings],
  spark: [sparklesOutline, sparkles],
  people: [peopleOutline, people],
  messages: [chatbubblesOutline, chatbubbles],
  profile: [personCircleOutline, personCircle],
  coins: [walletOutline, wallet],
  game: [gameControllerOutline, gameController],
  list: [listOutline, list],
  lock: [lockClosedOutline, lockClosed],
  map: [mapOutline, map],
  star: [starOutline, star],
  more: [ellipsisHorizontalOutline, ellipsisHorizontal],
  whatsapp: [logoWhatsapp, logoWhatsapp], call: [callOutline, call], mail: [mailOutline, mail], video: [videocamOutline, videocam],
  location: [locationOutline, location], shield: [shieldCheckmarkOutline, shieldCheckmark], trophy: [trophyOutline, trophy],
  rocket: [rocketOutline, rocket], bulb: [bulbOutline, bulb], layers: [layersOutline, layers], person: [personOutline, person],
  personAdd: [personAddOutline, personAdd], login: [logInOutline, logIn], down: [arrowDownOutline, arrowDown], tick: [checkmarkOutline, checkmark],
  play: [playCircleOutline, playCircle], easel: [easelOutline, easel], timer: [timerOutline, timer], pulse: [pulseOutline, pulse],
  sun: [sunnyOutline, sunny], moon: [moonOutline, moon], language: [languageOutline, language], globe: [globeOutline, globe],
  grid: [gridOutline, grid],
  playStore: [logoGooglePlaystore, logoGooglePlaystore], android: [logoAndroid, logoAndroid], download: [downloadOutline, download],
  phone: [phonePortraitOutline, phonePortrait], gift: [giftOutline, gift],
} satisfies Record<string, [string, string]>
export type IconName = keyof typeof icons

const parsed = new Map<string, { viewBox: string; body: string }>()
function svgParts(uri: string) {
  let found = parsed.get(uri)
  if (!found) {
    const markup = uri.slice(uri.indexOf('<svg'))
    found = { viewBox: markup.match(/viewBox='([^']+)'/)?.[1] ?? '0 0 512 512', body: markup.replace(/^<svg[^>]*>/, '').replace(/<\/svg>$/, '') }
    parsed.set(uri, found)
  }
  return found
}

export function Icon({ name, size = 20, filled = false }: { name: IconName; size?: number; filled?: boolean }) {
  const { viewBox, body } = svgParts(icons[name][filled ? 1 : 0])
  return <svg className="ionicon icon" width={size} height={size} viewBox={viewBox} aria-hidden="true" focusable="false"
    dangerouslySetInnerHTML={{ __html: body }} />
}

export const APP_NAME = 'mathsfirst.lk'

/** The mathsfirst.lk wordmark: "maths" + gold "first" + ".lk", with the teacher's name underneath. */
export function Brand() {
  return <div className="brand"><span className="brand-mark" aria-hidden="true">∑</span><div>
    <strong className="wordmark" aria-label={APP_NAME}><span>maths</span><span className="wordmark-gold">first</span><span className="wordmark-tld">.lk</span></strong>
    <span lang="en">SARATH C. PATHIRANA</span>
  </div></div>
}

/** Site footer shown under every page and on the sign-in screen. */
export function SiteFooter() {
  const { t } = useLanguage()
  return <footer className="site-footer" aria-label={t('පාදකය', 'Footer')}>
    <span className="footer-credit"><span className="footer-mark" aria-hidden="true">∑</span>
      <span>{t('ඉදිරිපත් කරන්නේ', 'Provided by')} <strong>Sarath C. Pathirana</strong> <span className="footer-year">© 2026</span></span></span>
    <span className="footer-dot" aria-hidden="true" />
    <a className="footer-site" href="/" aria-label={`${APP_NAME} ${t('මුල් පිටුව', 'home')}`}>{APP_NAME}</a>
    <span className="footer-dot" aria-hidden="true" />
    <span className="footer-dev">{t('සංවර්ධනය', 'Developed by')} <a href="https://webpoint.lk" target="_blank" rel="noopener noreferrer">webpoint.lk</a></span>
  </footer>
}

export function Button({ children, variant = 'primary', ...props }: ComponentProps<'button'> & {
  variant?: 'primary' | 'gold' | 'outline' | 'text'
}) {
  return <button {...props} type={props.type ?? 'button'} className={`button ${variant} ${props.className ?? ''}`}>
    {children}
  </button>
}

export function PageTitle({ title, description, children }: { title: string; description?: string; children?: ReactNode }) {
  return <header className="page-title"><div><h1>{title}</h1>{description && <p>{description}</p>}</div>{children}</header>
}

export function SectionTitle({ title, children }: { title: string; children?: ReactNode }) {
  return <div className="section-title"><h2>{title}</h2>{children}</div>
}

export function Empty({ icon = 'book', title, children }: { icon?: IconName; title: string; children?: ReactNode }) {
  return <div className="empty"><span className="icon-tile blue"><Icon name={icon} size={24} /></span>
    <h3>{title}</h3>{children && <p>{children}</p>}</div>
}

export function Notice({ children, tone = 'error' }: { children: ReactNode; tone?: 'error' | 'info' | 'success' }) {
  return <div className={`notice ${tone}`} role={tone === 'error' ? 'alert' : 'status'}>
    <Icon name={tone === 'success' ? 'check' : 'alert'} size={19} /><span>{children}</span>
  </div>
}

export function Progress({ value, label }: { value: number; label: string }) {
  const percentage = Math.round(Math.min(Math.max(Number(value) || 0, 0), 100))
  return <progress className="progress" max="100" value={percentage} aria-label={label}>{percentage}%</progress>
}

export function Status({ value }: { value: string }) {
  const { t } = useLanguage()
  const labels: Record<string, [string, string]> = {
    draft: [t("කෙටුම්පත", "Draft"), 'muted'], published: [t("පළ කර ඇත", "Published"), 'green'], approved: [t("අනුමතයි", "Approved"), 'green'],
    pending: [t("සැකසෙමින්", "Processing"), 'gold'], queued: [t("පෝලිමේ", "Queued"), 'blue'], processing: [t("සැකසෙමින්", "Processing"), 'blue'],
    extracted: [t("සමාලෝචනයට", "Needs review"), 'gold'], review: [t("සමාලෝචනයට", "Needs review"), 'gold'],
    needs_review: [t("සමාලෝචනයට", "Needs review"), 'gold'], review_required: [t("සමාලෝචනයට", "Needs review"), 'gold'],
    failed: [t("අසාර්ථකයි", "Failed"), 'muted'], submitted: [t("යවා ඇත", "Submitted"), 'blue'], in_progress: [t("කරමින් පවතී", "In progress"), 'blue'],
    graded: [t("ලකුණු ලබා දී ඇත", "Graded"), 'green'], reviewed: [t("සමාලෝචනය කළා", "Reviewed"), 'green'],
    completed: [t("සම්පූර්ණයි", "Completed"), 'green'], active: [t("සක්‍රියයි", "Active"), 'green'],
  }
  const [label, color] = labels[value] ?? [value, 'muted']
  return <span className={`status ${color}`}>{label}</span>
}

export function Field({ label, children }: { label: string; children: ReactNode }) {
  return <label className="field"><span>{label}</span>{children}</label>
}

/** Browsers do not all have Sinhala month names, so they are listed here. */
const sinhalaMonths = ['ජනවාරි', 'පෙබරවාරි', 'මාර්තු', 'අප්‍රේල්', 'මැයි', 'ජූනි', 'ජූලි', 'අගෝස්තු', 'සැප්තැම්බර්', 'ඔක්තෝබර්', 'නොවැම්බර්', 'දෙසැම්බර්']

function sinhalaDate(date: Date, year: boolean, timeZone?: string) {
  const parts = new Intl.DateTimeFormat('en-CA', { year: 'numeric', month: '2-digit', day: '2-digit', timeZone }).formatToParts(date)
  const part = (type: string) => Number(parts.find(item => item.type === type)?.value)
  return `${year ? `${part('year')} ` : ''}${sinhalaMonths[part('month') - 1]} ${part('day')}`
}

/** "Dec 2" / "දෙසැම්බර් 2" for a date without a time (2026-12-02). */
export function shortDate(value: string, locale: Locale) {
  const date = new Date(`${value}T00:00:00`)
  return locale === 'en' ? new Intl.DateTimeFormat('en-LK', { day: 'numeric', month: 'short' }).format(date) : sinhalaDate(date, false)
}

/** Sri Lankan clock time: "4:30 pm" / "ප.ව. 4:30". */
export function timeLabel(value: string, locale: Locale) {
  const [hour, minute] = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Colombo' }).format(new Date(value)).split(':')
  const clock = `${Number(hour) % 12 || 12}:${minute}`
  return locale === 'en' ? `${clock} ${Number(hour) < 12 ? 'am' : 'pm'}` : `${Number(hour) < 12 ? 'පෙ.ව.' : 'ප.ව.'} ${clock}`
}

export function dateLabel(value: string | null, locale: Locale = 'si') {
  if (!value) return locale === 'en' ? 'No date' : 'දිනයක් නැත'
  const date = new Date(value)
  if (Number.isNaN(date.valueOf())) return value
  return locale === 'si' ? sinhalaDate(date, true, 'Asia/Colombo') : new Intl.DateTimeFormat('en-LK', {
    day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Colombo',
  }).format(date)
}
