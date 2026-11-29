import { useLanguage, type Locale } from './language'
import type { ComponentProps, ReactNode } from 'react'
import { HugeiconsIcon } from '@hugeicons/react'
import {
  Add01Icon, AlertCircleIcon, ArrowLeft01Icon, ArrowRight01Icon, ArrowUpRight01Icon,
  Award01Icon, BookOpen01Icon, Calculator01Icon, Calendar03Icon, Camera01Icon,
  Cancel01Icon, ChartBarLineIcon, ChartLineData01Icon, CheckmarkCircle02Icon, Clock01Icon,
  CubeIcon, DashboardSquare01Icon, File01Icon, FireIcon, FunctionSquareIcon,
  GraduationCapIcon, HelpCircleIcon, Menu01Icon, Message01Icon, Notification02Icon, Search01Icon,
  Settings02Icon, SparklesIcon, UserCircleIcon, UserMultipleIcon,
  Coins01Icon, GameController01Icon, ListViewIcon, LockIcon, MapIcon, StarIcon,
} from '@hugeicons/core-free-icons'

const icons = {
  add: Add01Icon, alert: AlertCircleIcon, back: ArrowLeft01Icon, right: ArrowRight01Icon,
  diagonal: ArrowUpRight01Icon, award: Award01Icon, book: BookOpen01Icon, calculator: Calculator01Icon,
  calendar: Calendar03Icon, camera: Camera01Icon, close: Cancel01Icon, bars: ChartBarLineIcon,
  chart: ChartLineData01Icon, check: CheckmarkCircle02Icon, clock: Clock01Icon, cube: CubeIcon,
  home: DashboardSquare01Icon, file: File01Icon, fire: FireIcon, function: FunctionSquareIcon,
  school: GraduationCapIcon, help: HelpCircleIcon, menu: Menu01Icon, bell: Notification02Icon,
  search: Search01Icon, settings: Settings02Icon, spark: SparklesIcon, people: UserMultipleIcon,
  messages: Message01Icon, profile: UserCircleIcon,
  coins: Coins01Icon, game: GameController01Icon, list: ListViewIcon, lock: LockIcon, map: MapIcon, star: StarIcon,
}
export type IconName = keyof typeof icons
export function Icon({ name, size = 20 }: { name: IconName; size?: number }) {
  return <HugeiconsIcon icon={icons[name]} size={size} strokeWidth={1.8} aria-hidden="true" />
}

export function Brand() {
  const { locale, t } = useLanguage()
  return <div className="brand"><span className="brand-mark" aria-hidden="true">∑</span><div>
    <strong>{t("ගණිත මිතුරා", "Ganitha Mithura")}</strong>{locale === 'si' && <span lang="en">GANITHA MITHURA</span>}
  </div></div>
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

export function dateLabel(value: string | null, locale: Locale = 'si') {
  if (!value) return locale === 'en' ? 'No date' : 'දිනයක් නැත'
  const date = new Date(value)
  return Number.isNaN(date.valueOf()) ? value : new Intl.DateTimeFormat(locale === 'en' ? 'en-LK' : 'si-LK', {
    day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Colombo',
  }).format(date)
}
