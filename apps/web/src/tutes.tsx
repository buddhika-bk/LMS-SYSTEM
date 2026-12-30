import { useEffect, useState, type FormEvent, type ReactNode } from 'react'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { api, ApiError, type Topic } from './api'
import { classLabel, named, useLanguage, type Locale, type Translate } from './language'
import { TuteAnswerForm, TuteResults, type TuteQuestion } from './tute-questions'
import { Button, dateLabel, Empty, Field, Icon, Notice, PageTitle, Progress, SectionTitle } from './ui'
import './tutes.css'

type Tute = {
  id: number; title: string; titleEn?: string | null; instructions: string | null; instructionsEn?: string | null
  topicId: number; topicTitle: string; topicTitleEn?: string | null; topicSubtitle: string; grade: number; className: string | null
  fileUrl: string; exerciseCount: number; completedExercises: number; percent: number
}
type TuteExercise = {
  number: number; answer: string | null; attachment: { name: string; url: string } | null
  submittedAt: string | null; updatedAt: string | null
  questions: TuteQuestion[]; score: number | null; total: number | null
}
type TuteDetail = { tute: Tute; exercises: TuteExercise[] }
type Learner = { id: number; name: string; completedExercises: number; percent: number }
type ClassProgress = {
  tute: Omit<Tute, 'completedExercises' | 'percent'>
  students: Learner[]
  student?: Learner & { exercises: TuteExercise[] }
}
type Draft = { answer: string; file?: File }
const attachmentLimit = 8 * 1024 * 1024

/** The tute PDF in the chosen language (a tute with one PDF returns that PDF). */
export function tutePdf(locale: Locale, url: string) {
  return locale === 'en' ? `${url}?lang=en` : url
}

function useTuteData<T>(path: string | null) {
  const [result, setResult] = useState<{ path: string; value?: T; error?: unknown }>()
  const [version, setVersion] = useState(0)
  useEffect(() => {
    if (!path) return
    let alive = true
    api<T>(path).then(value => {
      if (alive) setResult({ path, value })
    }).catch(error => {
      if (alive) setResult({ path, error })
    })
    return () => { alive = false }
  }, [path, version])
  return {
    value: result?.path === path ? result?.value : undefined,
    error: result?.path === path ? result?.error : undefined,
    retry: () => { setResult(undefined); setVersion(current => current + 1) },
    replace: (value: T) => { if (path) setResult({ path, value }) },
  }
}

function tuteError(error: unknown, t: Translate) {
  if (error instanceof ApiError) {
    if (error.status === 403 || error.status === 404) return t('මේ ටියුට් එකට ප්‍රවේශය නැහැ.', 'You do not have access to this tute.')
    if (error.status === 413) return t('8 මෙගාබයිට් දක්වා ගොනුවක් තෝරන්න.', 'Choose an attachment up to 8 MB.')
    if (error.status === 429) return t('මඳ වේලාවකින් නැවත උත්සාහ කරන්න.', 'Wait a moment and try again.')
    return error.message
  }
  return t('මේ ක්‍රියාව සම්පූර්ණ කළ නොහැකි වුණා.', 'Could not complete this action.')
}

function LoadState({ error, retry }: { error?: unknown; retry: () => void }) {
  const { t } = useLanguage()
  if (error) return <div>
    <Notice>{tuteError(error, t)}</Notice>
    <Button variant="outline" onClick={retry}>{t('නැවත උත්සාහ කරන්න', 'Try again')}</Button>
  </div>
  return <p role="status" className="meta">{t('ටියුට් තොරතුරු ලබා ගනිමින්…', 'Loading tute information…')}</p>
}

export function TuteProgress({ completed, total }: { completed: number; total: number }) {
  const { t } = useLanguage()
  const percent = total > 0 ? Math.round(completed * 100 / total) : 0
  const label = t(`අභ්‍යාස ${completed}/${total} ඉදිරිපත් කළා`, `${completed}/${total} exercises submitted`)
  return <div className="tute-progress">
    <div className="tute-progress-label"><span>{label}</span><strong>{percent}%</strong></div>
    <Progress value={percent} label={label} />
  </div>
}

function OpenPdf({ href, children }: { href: string; children: ReactNode }) {
  return <a className="button outline" href={href} target="_blank" rel="noopener noreferrer">
    <Icon name="file" size={17} /> {children} <Icon name="diagonal" size={14} />
  </a>
}

export function StudentLessonTute({ item }: {
  item: Pick<Tute, 'id' | 'title' | 'titleEn' | 'instructions' | 'instructionsEn' | 'fileUrl'> & { exerciseCount: number | null; completedExercises?: number }
}) {
  const { t, locale } = useLanguage()
  const instructions = named(locale, item.instructions ?? '', item.instructionsEn)
  return <article>
    <div className="entry-heading"><h3>{named(locale, item.title, item.titleEn)}</h3><span className="grade-pill">{t('ටියුට්', 'Tute')}</span></div>
    {instructions && <p className="preserve">{instructions}</p>}
    <div className="tute-lesson-progress"><TuteProgress completed={item.completedExercises ?? 0} total={item.exerciseCount ?? 0} /></div>
    <div className="tute-actions">
      <Link className="text-link" to={`/tutes/${item.id}`}>{t('අභ්‍යාස කරන්න', 'Work on tute')} <Icon name="right" size={16} /></Link>
      <a className="text-link" href={tutePdf(locale, item.fileUrl)} target="_blank" rel="noopener noreferrer">{t('පීඩීඑෆ් එක බලන්න', 'View PDF')} <Icon name="diagonal" size={15} /></a>
    </div>
  </article>
}

function LessonName({ tute, topic }: {
  tute: Pick<Tute, 'topicTitle' | 'topicTitleEn' | 'topicSubtitle' | 'grade' | 'className'>; topic?: Topic
}) {
  const { locale, t } = useLanguage()
  const title = topic?.title || named(locale, tute.topicTitle, tute.topicTitleEn || tute.topicSubtitle)
  return <>{title} · {t(`${tute.grade} ශ්‍රේණිය`, `Grade ${tute.grade}`)}{tute.className ? ` · ${classLabel(locale, tute.className)}` : ''}</>
}

function TuteListRows({ tutes, topics }: { tutes: Tute[]; topics: Topic[] }) {
  const { t, locale } = useLanguage()
  return <div className="tute-list">{tutes.map(tute => <Link className="item-row" to={`/tutes/${tute.id}`} key={tute.id}>
    <span className="icon-tile blue"><Icon name="file" size={23} /></span>
    <div className="row-copy">
      <strong>{named(locale, tute.title, tute.titleEn)}</strong><p><LessonName tute={tute} topic={topics.find(topic => topic.id === tute.topicId)} /></p>
      <span className={`meta ${tute.completedExercises === tute.exerciseCount ? 'tute-done' : ''}`}>
        {tute.completedExercises === tute.exerciseCount ? t('සම්පූර්ණයි', 'Complete') : tute.completedExercises ? t('කරමින් පවතී', 'In progress') : t('තවම අරඹා නැහැ', 'Not started')}
      </span>
    </div>
    <TuteProgress completed={tute.completedExercises} total={tute.exerciseCount} />
    <Icon name="right" size={18} />
  </Link>)}</div>
}

export function StudentTutes({ topics, compact = false }: { topics: Topic[]; compact?: boolean }) {
  const { t } = useLanguage()
  const tuteData = useTuteData<{ tutes: Tute[] }>('/tutes')
  const [topicId, setTopicId] = useState('')
  const tutes = tuteData.value?.tutes ?? []
  const options = topics.filter(topic => tutes.some(tute => tute.topicId === topic.id))
  const visible = topicId ? tutes.filter(tute => tute.topicId === Number(topicId)) : tutes
  return <>
    {compact
      ? <SectionTitle title={t('ටියුට් අනුව ප්‍රගතිය', 'Progress by tute')}>
        {tutes.length > 0 && <Link className="text-link" to="/tutes">{t('සියලු ටියුට්', 'All tutes')} <Icon name="right" size={18} /></Link>}
      </SectionTitle>
      : <PageTitle title={t('මගේ ටියුට්', 'My tutes')} description={t('පාඩම තෝරන්න. එක් එක් ටියුට් එකේ ඔයා ඉදිරිපත් කළ අභ්‍යාස අනුව ප්‍රගතිය බලන්න.', 'Find a lesson and see your progress on each tute as you submit exercises.')} />}
    {!compact && options.length > 1 && <div className="tute-filters">
      <Field label={t('පාඩම', 'Lesson')}><select value={topicId} onChange={event => setTopicId(event.target.value)}>
        <option value="">{t('සියලු පාඩම්', 'All lessons')}</option>
        {options.map(topic => <option key={topic.id} value={topic.id}>{topic.title}</option>)}
      </select></Field>
    </div>}
    {!tuteData.value ? <LoadState error={tuteData.error} retry={tuteData.retry} /> : visible.length
      ? <TuteListRows tutes={compact ? visible.slice(0, 4) : visible} topics={topics} />
      : <Empty icon="file" title={t('තවම ටියුට් නැහැ', 'No tutes yet')}>
        {t('ගුරුවරයා ඔයාගේ පන්තියට ටියුට් එකක් පළ කළාම මෙතැන පෙන්වයි.', 'A tute will appear here when your teacher publishes it to your class.')}
      </Empty>}
  </>
}

export function StudentTute({ topics, userId }: { topics: Topic[]; userId: number }) {
  const { locale, t } = useLanguage()
  const { id } = useParams()
  const tuteData = useTuteData<TuteDetail>(`/tutes/${id}`)
  const [selected, setSelected] = useState<number>()
  const [drafts, setDrafts] = useState<Record<number, Draft>>({})
  const [saving, setSaving] = useState(false)
  const [updated, setUpdated] = useState<number>()
  const [error, setError] = useState<unknown>()
  const { tute, exercises } = tuteData.value ?? {}
  const active = exercises?.find(exercise => exercise.number === selected) ??
    exercises?.find(exercise => !exercise.submittedAt) ?? exercises?.[0]
  const draft = active ? drafts[active.number] ?? { answer: active.answer ?? '' } : { answer: '' }

  function changeDraft(value: Draft) {
    if (!active) return
    setError(undefined)
    setUpdated(undefined)
    setDrafts(current => ({ ...current, [active.number]: value }))
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (saving || !tute || !active || (!draft.answer.trim() && !draft.file && !active.attachment)) return
    const form = event.currentTarget
    const number = active.number
    const payload = new FormData()
    payload.set('answer', draft.answer.trim())
    if (draft.file) payload.set('file', draft.file)
    setSelected(number)
    setSaving(true)
    setError(undefined)
    setUpdated(undefined)
    try {
      const detail = await api<TuteDetail>(`/tutes/${tute.id}/exercises/${number}`, 'POST', payload)
      tuteData.replace(detail)
      form.reset()
      setDrafts(current => {
        const remaining = { ...current }
        delete remaining[number]
        return remaining
      })
      setUpdated(number)
    } catch (reason) {
      setError(reason)
    } finally {
      setSaving(false)
    }
  }

  async function sendAnswers(number: number, answers: Record<number, string>) {
    if (!tute) return false
    setSelected(number)
    setSaving(true)
    setError(undefined)
    try {
      tuteData.replace(await api<TuteDetail>(`/tutes/${tute.id}/exercises/${number}/answers`, 'POST', { answers }))
      window.scrollTo({ top: 0 })
      return true
    } catch (reason) {
      setError(reason)
      return false
    } finally {
      setSaving(false)
    }
  }

  const instructions = tute ? named(locale, tute.instructions ?? '', tute.instructionsEn) : ''
  const fileField = active && <>
    <Field label={active.attachment ? t('ගොනුව වෙනස් කරන්න (අවශ්‍ය නම්)', 'Replace the file (optional)') : t('ඔයාගේ වැඩේ ගොනුවක් එක් කරන්න', 'Attach your work')}>
      <input type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" disabled={saving} onChange={event => {
        const file = event.target.files?.[0]
        if (file && file.size > attachmentLimit) {
          event.target.value = ''
          changeDraft({ ...draft, file: undefined })
          setError(new ApiError(413, ''))
          return
        }
        changeDraft({ ...draft, file })
      }} />
    </Field>
    <p className="tute-file-note">{draft.file ? draft.file.name : t('පීඩීඑෆ් හෝ ඡායාරූප · 8 මෙගාබයිට් දක්වා', 'PDF, JPG or PNG · Up to 8 MB')}</p>
  </>
  const next = exercises?.find(exercise => !exercise.submittedAt && exercise.number !== active?.number)
  const currentTopic = topics.find(topic => topic.id === tute?.topicId)
  return <>
    <Link className="text-link back-link" to="/tutes"><Icon name="back" size={18} /> {t('මගේ ටියුට්', 'My tutes')}</Link>
    {!tute || !exercises || !active ? <LoadState error={tuteData.error} retry={tuteData.retry} /> : <>
      <PageTitle title={named(locale, tute.title, tute.titleEn)} description={currentTopic?.title || named(locale, tute.topicTitle, tute.topicTitleEn)} />
      <div className="tute-details">
        <section className="panel tute-overview">
          <TuteProgress completed={tute.completedExercises} total={tute.exerciseCount} />
          <div className="tute-actions">
            <OpenPdf href={tutePdf(locale, tute.fileUrl)}>{t('ටියුට් පීඩීඑෆ් එක බලන්න', 'Open tute PDF')}</OpenPdf>
            <Link className="text-link" to={`/topics/${tute.topicId}`}>{t('පාඩමට යන්න', 'Go to lesson')} <Icon name="right" size={16} /></Link>
          </div>
          {instructions && <p className="preserve">{instructions}</p>}
          {!active.questions.length && <p className="tute-file-note">{t('පීඩීඑෆ් එකේ අංක අනුව අභ්‍යාසය තෝරා, පිළිතුරක් හෝ ලිඛිත වැඩේ ගොනුවක් ඉදිරිපත් කරන්න.', 'Use the exercise numbers in the PDF. Submit an answer or a file showing your work for each exercise.')}</p>}
        </section>
        <div className="tute-workspace">
          <nav className="panel" aria-label={t('ටියුට් අභ්‍යාස', 'Tute exercises')}>
            <SectionTitle title={t('අභ්‍යාස', 'Exercises')} />
            <ol className="tute-exercise-picker">{exercises.map(exercise =>
              <li key={exercise.number}><Button variant={exercise.number === active.number ? 'primary' : 'outline'}
                aria-current={exercise.number === active.number ? 'step' : undefined}
                aria-label={exercise.submittedAt
                  ? t(`අභ්‍යාසය ${exercise.number}, ඉදිරිපත් කළා`, `Exercise ${exercise.number}, submitted`)
                  : t(`අභ්‍යාසය ${exercise.number}`, `Exercise ${exercise.number}`)}
                className={exercise.submittedAt ? 'is-submitted' : ''}
                disabled={saving} onClick={() => { setSelected(exercise.number); setError(undefined) }}>
                {exercise.number}{exercise.submittedAt && <Icon name="check" size={14} />}
              </Button></li>)}</ol>
          </nav>
          <section className="panel action-panel">
            <SectionTitle title={t(`අභ්‍යාසය ${active.number}`, `Exercise ${active.number}`)}>
              {active.submittedAt && <span className="status green">{t('ඉදිරිපත් කළා', 'Submitted')}</span>}
            </SectionTitle>
            {active.questions.length > 0 ? active.submittedAt
              ? <><TuteResults questions={active.questions} score={active.score} total={active.total} />
                <form className="form-stack written-work" onSubmit={submit}>
                  <h3>{t('ලියූ වැඩ (අත්‍යවශ්‍ය නොවේ)', 'Your written work (optional)')}</h3>
                  {active.attachment && <a className="text-link" href={active.attachment.url} target="_blank" rel="noopener noreferrer"><Icon name="file" size={16} /> {active.attachment.name}</a>}
                  {fileField}
                  {error != null && <Notice>{tuteError(error, t)}</Notice>}
                  {updated === active.number && <Notice tone="success">{t('ඔබේ ගොනුව ගුරුවරයාට යැව්වා.', 'Your file was sent to your teacher.')}</Notice>}
                  <Button type="submit" variant="outline" disabled={saving || !draft.file}>{saving ? t('සුරකිමින්…', 'Saving…') : t('ගොනුව යවන්න', 'Send file')}</Button>
                </form>
                {next && <div className="tute-actions tq-next"><Button onClick={() => { setSelected(next.number); setError(undefined); window.scrollTo({ top: 0 }) }}>
                  {t('ඊළඟ අභ්‍යාසය', 'Next exercise')} <Icon name="right" size={16} /></Button></div>}</>
              : <TuteAnswerForm key={active.number} questions={active.questions} draftKey={`tute:${userId}:${tute.id}:${active.number}`} saving={saving}
                error={error == null ? null : tuteError(error, t)} onSubmit={answers => sendAnswers(active.number, answers)} />
            : <form className="form-stack" onSubmit={submit} key={active.number}>
              <Field label={t('ඔයාගේ පිළිතුර', 'Your answer')}>
                <textarea rows={5} maxLength={4000} value={draft.answer} disabled={saving}
                  onChange={event => changeDraft({ ...draft, answer: event.target.value })} />
              </Field>
              {active.attachment && <a className="text-link" href={active.attachment.url} target="_blank" rel="noopener noreferrer">
                <Icon name="file" size={16} /> {active.attachment.name}
              </a>}
              {fileField}
              {error != null && <Notice>{tuteError(error, t)}</Notice>}
              {updated === active.number && <Notice tone="success">{t('අභ්‍යාසය සුරැකුණා. ප්‍රගතිය යාවත්කාලීන වුණා.', 'Exercise saved. Your progress is up to date.')}</Notice>}
              <div className="tute-actions">
                <Button type="submit" disabled={saving || (!draft.answer.trim() && !draft.file && !active.attachment)}>
                  {saving ? t('සුරකිමින්…', 'Saving…') : active.submittedAt ? t('වෙනස්කම් සුරකින්න', 'Save changes') : t('අභ්‍යාසය ඉදිරිපත් කරන්න', 'Submit exercise')}
                </Button>
                {active.submittedAt && active.number < tute.exerciseCount && <Button variant="outline" disabled={saving} onClick={() => {
                  setSelected(active.number + 1)
                  setError(undefined)
                }}>{t('ඊළඟ අභ්‍යාසය', 'Next exercise')} <Icon name="right" size={16} /></Button>}
              </div>
              {active.updatedAt && <p className="tute-date">{t('අවසන් වරට සුරැකූ දිනය', 'Last saved')} {dateLabel(active.updatedAt, locale)}</p>}
            </form>}
          </section>
        </div>
      </div>
    </>}
  </>
}

export function TeacherTuteProgress({ topics }: { topics: Topic[] }) {
  const { locale, t } = useLanguage()
  const { id } = useParams()
  const [params] = useSearchParams()
  const selected = params.get('studentId')
  const path = `/tutes/${id}/class-progress`
  const overview = useTuteData<ClassProgress>(path)
  const work = useTuteData<ClassProgress>(selected ? `${path}?${new URLSearchParams({ studentId: selected })}` : null)
  const tute = overview.value?.tute
  const students = overview.value?.students ?? []
  const learner = work.value?.student
  return <>
    <Link className="text-link back-link" to="/textbooks?tab=worksheets&kind=tute"><Icon name="back" size={18} /> {t('පාඩම් ගොනු', 'Lesson files')}</Link>
    <PageTitle title={t('පන්තියේ ටියුට් ප්‍රගතිය', 'Class tute progress')} description={tute ? named(locale, tute.title, tute.titleEn) : undefined} />
    {!tute ? <LoadState error={overview.error} retry={overview.retry} /> : <>
      <section className="panel tute-overview">
        <p className="meta"><LessonName tute={tute} topic={topics.find(topic => topic.id === tute.topicId)} /></p>
        <p>{t(
          `සිසුන් ${students.filter(student => student.completedExercises === tute.exerciseCount).length}/${students.length} දෙනෙක් සියලු අභ්‍යාස ඉදිරිපත් කර ඇත.`,
          `${students.filter(student => student.completedExercises === tute.exerciseCount).length}/${students.length} students have submitted every exercise.`,
        )}</p>
        <OpenPdf href={tutePdf(locale, tute.fileUrl)}>{t('ටියුට් පීඩීඑෆ් එක බලන්න', 'Open tute PDF')}</OpenPdf>
      </section>
      <div className="management-grid dash-section">
        <section className="panel action-panel">
          <SectionTitle title={t('සිසුන්ගේ ප්‍රගතිය', 'Student progress')} />
          {students.length ? <div className="tute-student-list">{students.map(student =>
            <Link className="item-row" key={student.id} to={`?studentId=${student.id}`} aria-current={Number(selected) === student.id ? 'true' : undefined}>
              <div className="row-copy"><strong>{student.name}</strong>
                <TuteProgress completed={student.completedExercises} total={tute.exerciseCount} />
              </div><Icon name="right" size={18} />
            </Link>)}</div> : <Empty icon="people" title={t('මේ පන්තියට සිසුන් ඇතුළත් කරලා නැහැ', 'No students are enrolled in this class')} />}
        </section>
        <section className="panel action-panel tute-reader">
          <SectionTitle title={learner?.name ?? t('ඉදිරිපත් කළ අභ්‍යාස', 'Submitted exercises')} />
          {!selected ? <p className="tute-file-note">{t('ඉදිරිපත් කළ වැඩ බලන්න සිසුවෙකු තෝරන්න.', 'Select a student to read their submitted work.')}</p>
            : !learner ? <LoadState error={work.error} retry={work.retry} />
              : learner.completedExercises ? <div className="entry-list">
                {learner.exercises.filter(exercise => exercise.submittedAt).map(exercise => <article key={exercise.number}>
                  <div className="entry-heading"><h3>{t(`අභ්‍යාසය ${exercise.number}`, `Exercise ${exercise.number}`)}</h3>
                    <span className="meta">{dateLabel(exercise.updatedAt, locale)}</span></div>
                  {exercise.questions.length > 0 && <TuteResults questions={exercise.questions} score={exercise.score} total={exercise.total} name={learner.name} />}
                  {exercise.answer && <p className="preserve">{exercise.answer}</p>}
                  {exercise.attachment && <a className="text-link" href={exercise.attachment.url} target="_blank" rel="noopener noreferrer">
                    <Icon name="file" size={16} /> {exercise.attachment.name}
                  </a>}
                </article>)}
              </div> : <Empty icon="file" title={t('මේ සිසුවා තවම අභ්‍යාස ඉදිරිපත් කර නැහැ', 'This student has no submissions yet')} />}
        </section>
      </div>
    </>}
  </>
}
