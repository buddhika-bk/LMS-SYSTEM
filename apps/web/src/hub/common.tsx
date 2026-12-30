import { useCallback, useEffect, useState, type ReactNode } from 'react'
import { api, type Topic, type Workspace } from '../api'
import { useLanguage, type Locale } from '../language'
import { Button, Field, Icon, Notice } from '../ui'
import './hub.css'

/** Lesson name in the current language: "පාඩම 9 · භාග" / "Lesson 9 · Fractions". */
export function lessonName(topic: { title: string; titleEn?: string | null; subtitle?: string; chapterNumber?: number | null } | undefined, locale: Locale, withNumber = true) {
  if (!topic) return '—'
  const title = locale === 'en' ? topic.titleEn || topic.subtitle || topic.title : topic.title
  if (!withNumber || !topic.chapterNumber) return title
  return locale === 'en' ? `Lesson ${topic.chapterNumber} · ${title}` : `පාඩම ${topic.chapterNumber} · ${title}`
}

export const byChapter = <T extends { chapterNumber?: number | null; id: number }>(a: T, b: T) =>
  (a.chapterNumber ?? 999) - (b.chapterNumber ?? 999) || a.id - b.id

export function teacherGrades(data: Workspace) {
  return [...new Set(data.classes.map(item => item.grade))].sort((a, b) => a - b)
}

export function gradeLessons(data: Workspace, grade: number | '') {
  return grade === '' ? [] : data.topics.filter(topic => topic.grade === grade).sort(byChapter)
}

/** Step 1 grade → step 2 lesson. `allowAll` adds an "All" option (for filters). */
export function GradeLessonPicker({ data, grade, topicId, onGrade, onTopic, allowAll = false, steps = false, disabled = false }: {
  data: Workspace; grade: number | ''; topicId: number | ''; onGrade: (grade: number | '') => void; onTopic: (topic: number | '') => void
  allowAll?: boolean; steps?: boolean; disabled?: boolean
}) {
  const { t, locale } = useLanguage()
  const grades = teacherGrades(data)
  const lessons = gradeLessons(data, grade)
  return <div className={`grade-lesson ${steps ? 'with-steps' : ''}`}>
    <Field label={steps ? t('1 · ශ්‍රේණිය තෝරන්න', '1 · Choose a grade') : t('ශ්‍රේණිය', 'Grade')}>
      <select value={grade} disabled={disabled} required={!allowAll} onChange={event => { onGrade(event.target.value ? Number(event.target.value) : ''); onTopic('') }}>
        <option value="">{allowAll ? t('සියලු ශ්‍රේණි', 'All grades') : t('ශ්‍රේණිය තෝරන්න', 'Choose a grade')}</option>
        {grades.map(item => <option key={item} value={item}>{t(`${item} ශ්‍රේණිය`, `Grade ${item}`)}</option>)}
      </select>
    </Field>
    <Field label={steps ? t('2 · පාඩම තෝරන්න', '2 · Choose a lesson') : t('පාඩම', 'Lesson')}>
      <select value={topicId} disabled={disabled || grade === ''} required={!allowAll} onChange={event => onTopic(event.target.value ? Number(event.target.value) : '')}>
        <option value="">{allowAll ? t('සියලු පාඩම්', 'All lessons') : t('පාඩම තෝරන්න', 'Choose a lesson')}</option>
        {lessons.map(topic => <option key={topic.id} value={topic.id}>{lessonName(topic, locale)}</option>)}
      </select>
    </Field>
  </div>
}

/** GET loader with reload(); keeps the old data while reloading. */
export function useLoad<T>(path: string | null) {
  const [data, setData] = useState<T>()
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(Boolean(path))
  const [tick, setTick] = useState(0)
  useEffect(() => {
    if (!path) return
    let live = true
    setLoading(true)
    setError('')
    api<T>(path).then(result => { if (live) setData(result) }).catch(reason => { if (live) setError(reason.message) })
      .finally(() => { if (live) setLoading(false) })
    return () => { live = false }
  }, [path, tick])
  const reload = useCallback(() => setTick(value => value + 1), [])
  return { data, error, loading, reload, setData }
}

/** Busy/error/saved state around one async action. */
export function useAction() {
  const { t } = useLanguage()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [saved, setSaved] = useState('')
  async function run(work: () => Promise<void>, message = t('වෙනස්කම් සුරැකුණා.', 'Changes saved.')) {
    setBusy(true); setError(''); setSaved('')
    try { await work(); setSaved(message) } catch (reason) { setError((reason as Error).message) } finally { setBusy(false) }
  }
  const feedback = <>{error && <Notice>{error}</Notice>}{saved && <Notice tone="success">{saved}</Notice>}</>
  return { busy, run, feedback, clear: () => { setError(''); setSaved('') } }
}

export function Loading() {
  const { t } = useLanguage()
  return <p role="status" className="meta">{t('පූරණය වෙමින්…', 'Loading…')}</p>
}

export function LoadError({ error, retry }: { error: string; retry: () => void }) {
  const { t } = useLanguage()
  return <><Notice>{error}</Notice><Button variant="outline" onClick={retry}>{t('නැවත උත්සාහ කරන්න', 'Try again')}</Button></>
}

export function Pill({ tone = 'muted', children }: { tone?: 'muted' | 'blue' | 'green' | 'gold' | 'red' | 'lilac'; children: ReactNode }) {
  return <span className={`hub-pill ${tone}`}>{children}</span>
}

export function PdfLink({ href, label }: { href: string; label?: string }) {
  const { t } = useLanguage()
  return <a href={href} target="_blank" rel="noopener noreferrer" className="text-link pdf-link"><Icon name="file" size={16} /> {label ?? t('පීඩීඑෆ් බලන්න', 'View PDF')}</a>
}

/** Small ring for a percentage (null shows a dash). */
export function Ring({ value, size = 56, label }: { value: number | null; size?: number; label: string }) {
  const pct = value === null ? 0 : Math.max(0, Math.min(100, value))
  return <span className="hub-ring" style={{ width: size, height: size, background: `conic-gradient(var(--ring, #5276ec) ${pct}%, var(--track) 0)` }} role="img" aria-label={label}>
    <span>{value === null ? '—' : `${Math.round(pct)}%`}</span>
  </span>
}

export function Tabs<T extends string>({ value, options, onChange, label }: { value: T; options: [T, string, number?][]; onChange: (value: T) => void; label: string }) {
  return <div className="hub-tabs" role="tablist" aria-label={label}>
    {options.map(([key, text, count]) => <button key={key} type="button" role="tab" aria-selected={value === key} className={value === key ? 'active' : ''} onClick={() => onChange(key)}>
      {text}{count !== undefined && <span className="tab-count">{count}</span>}
    </button>)}
  </div>
}

export function topicById(topics: Topic[], id: number) {
  return topics.find(topic => topic.id === id)
}
