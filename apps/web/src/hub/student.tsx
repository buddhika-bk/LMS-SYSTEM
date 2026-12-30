import { useEffect, useMemo, useState, type FormEvent } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { api, type Workspace } from '../api'
import { named, useLanguage, type Locale } from '../language'
import { tutePdf } from '../tutes'
import { StudentLessonFiles } from '../lesson-files'
import { LessonVideos } from './media'
import { shortDate, Button, dateLabel, Empty, Field, Icon, Notice, PageTitle, Progress, SectionTitle, Status } from '../ui'
import { Loading, LoadError, PdfLink, Pill, Ring, Tabs, lessonName, useAction, useLoad } from './common'
import type { HubAssignment, HubSubmission } from './teacher'

export type Lesson = {
  id: number; title: string; titleEn: string | null; chapter: string; chapterNumber: number | null; grade: number; description: string; hasReading: boolean
  practice: { questions: number; teacherQuestions: number; answered: number; correct: number; accuracy: number | null }
  tutes: { count: number; files: number; exercises: number; completed: number }
  assignments: { count: number; submitted: number; scorePercent: number | null; pending: number }
  papers: { count: number; scorePercent: number | null }
  progress: number | null; score: number | null; status: 'not_started' | 'in_progress' | 'completed'; lastActivity: string | null
}

function StatusPill({ status }: { status: Lesson['status'] }) {
  const { t } = useLanguage()
  return status === 'completed' ? <Pill tone="green">{t('සම්පූර්ණයි', 'Completed')}</Pill>
    : status === 'in_progress' ? <Pill tone="blue">{t('කරමින් පවතී', 'In progress')}</Pill> : <Pill>{t('ආරම්භ කර නැත', 'Not started')}</Pill>
}

function LessonCard({ lesson }: { lesson: Lesson }) {
  const { t, locale } = useLanguage()
  return <Link to={`/topics/${lesson.id}`} className={`lesson-card status-${lesson.status}`}>
    <div className="lesson-card-top">
      <span className="chapter-badge">{lesson.chapterNumber ?? '•'}</span>
      <StatusPill status={lesson.status} />
    </div>
    <h3>{lessonName(lesson, locale, false)}</h3>
    <div className="lesson-card-progress"><Progress value={lesson.progress ?? 0} label={t('පාඩමේ ප්‍රගතිය', 'Lesson progress')} />
      <span>{lesson.progress === null ? '—' : `${lesson.progress}%`}</span></div>
    <ul className="lesson-counts" aria-label={t('පාඩමේ අන්තර්ගතය', 'Lesson content')}>
      <li title={t('පුහුණු ප්‍රශ්න', 'Practice questions')}><Icon name="calculator" size={15} /> {lesson.practice.questions}</li>
      <li title={t('ටියුට් / පීඩීඑෆ්', 'Tutes / PDFs')}><Icon name="file" size={15} /> {lesson.tutes.files}</li>
      <li title={t('පැවරුම්', 'Assignments')}><Icon name="check" size={15} /> {lesson.assignments.count}</li>
    </ul>
  </Link>
}

/* ====================================================================== home: continue learning */

export function ContinueLessons() {
  const { t, locale } = useLanguage()
  const lessons = useLoad<{ lessons: Lesson[] }>('/student/lessons')
  if (lessons.error) return <LoadError error={lessons.error} retry={lessons.reload} />
  if (!lessons.data) return <Loading />
  const all = lessons.data.lessons
  const ongoing = all.filter(lesson => lesson.status === 'in_progress').sort((a, b) => (b.lastActivity ?? '').localeCompare(a.lastActivity ?? ''))
  const unfinished = all.filter(lesson => lesson.status !== 'completed' && (lesson.practice.questions || lesson.tutes.files || lesson.assignments.count))
  const dueWork = all.filter(lesson => lesson.assignments.pending > 0)
  const next = ongoing[0] ?? unfinished[0]
  return <>
    <section className="learning-hero">
      <img className="hero-art" src="/math-forms.webp" alt="" width="980" height="653" fetchPriority="high" />
      <div className="hero-copy">
        <span className="hero-tag"><Icon name="book" size={16} /> {ongoing[0] ? t('දිගටම ඉගෙන ගන්න', 'Continue where you left off') : next ? t('ඊළඟ පාඩම', 'Up next') : t('ඔබේ ගණිත පාඩම්', 'Your math lessons')}</span>
        <h2>{next ? lessonName(next, locale) : t('ගණිත ගමන අරඹමු', 'Start learning math')}</h2>
        <p>{next?.progress ? t(`ඔබ මෙම පාඩමෙන් ${next.progress}% ක් සම්පූර්ණ කර ඇත.`, `You have done ${next.progress}% of this lesson.`)
          : next ? t('ප්‍රශ්න, ටියුට් සහ පැවරුම් එකම තැනක.', 'Questions, tutes and assignments in one place.') : t('පාඩම් ලබා ගැනීමට ඔබේ ගුරුවරයා සමඟ සම්බන්ධ වන්න.', 'Ask your teacher about adding lessons to your class.')}</p>
        {next && next.progress !== null && <div className="hero-progress"><Progress value={next.progress} label={t('පාඩමේ ප්‍රගතිය', 'Lesson progress')} /><span>{next.progress}%</span></div>}
        <Link className="button gold" to={next ? `/topics/${next.id}` : '/topics'}>{t('පාඩම විවෘත කරන්න ', 'Open lesson ')}<Icon name="right" size={18} /></Link>
      </div>
    </section>
    <section className="dash-section">
      <SectionTitle title={t('කරමින් පවතින පාඩම්', 'Ongoing lessons')}><Link className="text-link" to="/topics">{t('සියලු පාඩම් ', 'All lessons ')}<Icon name="right" size={17} /></Link></SectionTitle>
      {ongoing.length ? <div className="lesson-grid">{ongoing.slice(0, 4).map(lesson => <LessonCard key={lesson.id} lesson={lesson} />)}</div>
        : <Empty icon="book" title={t('තවම ආරම්භ කළ පාඩම් නැත', 'No lessons started yet')}>{t('පහත පාඩමකින් අරඹන්න.', 'Start with one of the lessons below.')}</Empty>}
    </section>
    <section className="dash-section">
      <SectionTitle title={t('සම්පූර්ණ නොකළ පාඩම්', 'Lessons to finish')} />
      {unfinished.length ? <div className="row-list">{unfinished.slice(0, 5).map(lesson => <Link className="item-row" key={lesson.id} to={`/topics/${lesson.id}`}>
        <span className="chapter-badge small">{lesson.chapterNumber ?? '•'}</span>
        <div className="row-copy"><strong>{lessonName(lesson, locale, false)}</strong>
          <p>{[lesson.assignments.pending ? t(`පැවරුම් ${lesson.assignments.pending}ක් ඉතිරියි`, `${lesson.assignments.pending} assignment(s) to do`) : '',
            lesson.tutes.exercises ? t(`අභ්‍යාස ${lesson.tutes.completed}/${lesson.tutes.exercises}`, `Exercises ${lesson.tutes.completed}/${lesson.tutes.exercises}`) : '',
            lesson.practice.questions ? t(`ප්‍රශ්න ${lesson.practice.answered}/${lesson.practice.questions}`, `Questions ${lesson.practice.answered}/${lesson.practice.questions}`) : ''].filter(Boolean).join(' · ')}</p></div>
        <span className="row-percent">{lesson.progress ?? 0}%</span><Icon name="right" size={18} />
      </Link>)}</div> : <Empty icon="check" title={t('සියල්ල සම්පූර්ණයි!', 'All caught up!')} />}
      {dueWork.length > 0 && <Notice tone="info">{t(`පාඩම් ${dueWork.length}ක පැවරුම් ඉදිරිපත් කිරීමට ඇත.`, `${dueWork.length} lesson(s) have assignments to hand in.`)} <Link className="text-link" to="/tutes">{t('මගේ ටියුට් බලන්න', 'Open My tutes')}</Link></Notice>}
    </section>
  </>
}

/* ====================================================================== math lessons */

export function LessonsHub({ data }: { data: Workspace }) {
  const { t } = useLanguage()
  const lessons = useLoad<{ lessons: Lesson[] }>('/student/lessons')
  const [filter, setFilter] = useState<'all' | Lesson['status']>('all')
  const [search, setSearch] = useState('')
  const grade = data.classes[0]?.grade
  if (lessons.error) return <LoadError error={lessons.error} retry={lessons.reload} />
  const all = lessons.data?.lessons ?? []
  const count = (status: Lesson['status']) => all.filter(lesson => lesson.status === status).length
  const shown = all.filter(lesson => (filter === 'all' || lesson.status === filter)
    && `${lesson.title} ${lesson.titleEn ?? ''} ${lesson.chapterNumber ?? ''}`.toLowerCase().includes(search.trim().toLowerCase()))
  const done = all.length ? Math.round(all.reduce((sum, lesson) => sum + (lesson.progress ?? 0), 0) / all.length) : 0
  return <>
    <PageTitle title={t('ගණිත පාඩම්', 'Math lessons')} description={grade ? t(`${grade} ශ්‍රේණියේ සියලු පාඩම් සහ ඔබේ ප්‍රගතිය.`, `Every Grade ${grade} lesson and your progress.`) : undefined}>
      <div className="title-ring"><Ring value={done} size={64} label={t('සමස්ත ප්‍රගතිය', 'Overall progress')} /><span>{t('සමස්ත ප්‍රගතිය', 'Overall progress')}</span></div>
    </PageTitle>
    <div className="hub-filters">
      <Tabs label={t('පාඩම් පෙරහන', 'Lesson filter')} value={filter} onChange={setFilter} options={[
        ['all', t('සියල්ල', 'All'), all.length], ['in_progress', t('කරමින් පවතී', 'In progress'), count('in_progress')],
        ['not_started', t('ආරම්භ කර නැත', 'Not started'), count('not_started')], ['completed', t('සම්පූර්ණයි', 'Completed'), count('completed')]]} />
      <label className="search-field compact"><Icon name="search" size={18} /><input type="search" value={search} onChange={event => setSearch(event.target.value)}
        placeholder={t('පාඩමක් සොයන්න', 'Search lessons')} aria-label={t('පාඩමක් සොයන්න', 'Search lessons')} /></label>
    </div>
    {!lessons.data ? <Loading /> : shown.length ? <div className="lesson-grid wide">{shown.map(lesson => <LessonCard key={lesson.id} lesson={lesson} />)}</div>
      : <Empty icon="book" title={t('ගැළපෙන පාඩම් නැත', 'No matching lessons')} />}
  </>
}

/* ====================================================================== one lesson */

export function LessonHub({ data }: { data: Workspace }) {
  const { t, locale } = useLanguage()
  const { id } = useParams()
  const detail = useLoad<{ lesson: Lesson; assignments: HubAssignment[] }>(`/student/lessons/${Number(id)}`)
  const topic = data.topics.find(item => item.id === Number(id))
  const [params] = useSearchParams()
  const [tab, setTab] = useState<'practice' | 'tutes' | 'videos' | 'assignments' | 'read'>(params.get('tab') === 'videos' ? 'videos' : 'practice')
  if (detail.error) return <><Link className="text-link back-link" to="/topics"><Icon name="back" size={18} /> {t('ගණිත පාඩම්', 'Math lessons')}</Link><LoadError error={detail.error} retry={detail.reload} /></>
  if (!detail.data) return <Loading />
  const { lesson, assignments } = detail.data
  const papers = data.assignments.filter(item => item.topicId === lesson.id)
  return <>
    <Link className="text-link back-link" to="/topics"><Icon name="back" size={18} /> {t('ගණිත පාඩම්', 'Math lessons')}</Link>
    <header className="lesson-header panel">
      <span className="chapter-badge large">{lesson.chapterNumber ?? '•'}</span>
      <div><p className="meta">{t(`${lesson.grade} ශ්‍රේණිය`, `Grade ${lesson.grade}`)} · {lesson.chapterNumber ? t(`පාඩම ${lesson.chapterNumber}`, `Lesson ${lesson.chapterNumber}`) : lesson.chapter}</p><h1>{lessonName(lesson, locale, false)}</h1><StatusPill status={lesson.status} /></div>
      <div className="lesson-header-stats">
        <Ring value={lesson.progress} size={78} label={t('ප්‍රගතිය', 'Progress')} /><small>{t('ප්‍රගතිය', 'Progress')}</small>
      </div>
      <div className="lesson-header-stats">
        <Ring value={lesson.score} size={78} label={t('ලකුණු', 'Score')} /><small>{t('සාමාන්‍ය ලකුණු', 'Average score')}</small>
      </div>
    </header>
    <div className="lesson-summary">
      <div><Icon name="calculator" /><strong>{lesson.practice.answered}/{lesson.practice.questions}</strong><span>{t('පුහුණු ප්‍රශ්න', 'Practice questions')}</span></div>
      <div><Icon name="file" /><strong>{lesson.tutes.completed}/{lesson.tutes.exercises}</strong><span>{t('ටියුට් අභ්‍යාස', 'Tute exercises')}</span></div>
      <div><Icon name="check" /><strong>{lesson.assignments.submitted}/{lesson.assignments.count}</strong><span>{t('පැවරුම්', 'Assignments')}</span></div>
    </div>
    <Tabs label={t('පාඩමේ කොටස්', 'Lesson sections')} value={tab} onChange={setTab} options={[
      ['practice', t('ප්‍රශ්නාවලිය / පුහුණුව', 'Quiz & practice'), lesson.practice.questions + papers.length],
      ['tutes', t('ටියුට් සහ පීඩීඑෆ්', 'Tutes & PDFs'), lesson.tutes.files],
      ['videos', t('වීඩියෝ', 'Videos')],
      ['assignments', t('පැවරුම්', 'Assignments'), assignments.length],
      ...(lesson.hasReading ? [['read', t('පාඩම කියවන්න', 'Read the lesson')] as ['read', string]] : [])]} />
    {tab === 'practice' && <section className="panel hub-card">
      {lesson.practice.questions ? <div className="practice-start">
        <div><h2>{t('ගුරුවරයාගේ ප්‍රශ්න සමඟ පුහුණු වන්න', 'Practise with your teacher’s questions')}</h2>
          <p>{t(`ප්‍රශ්න ${lesson.practice.questions} (ගුරුවරයාගේ ${lesson.practice.teacherQuestions}) · ඔබ ${lesson.practice.answered}ක් කළා`, `${lesson.practice.questions} questions (${lesson.practice.teacherQuestions} from your teacher) · you have done ${lesson.practice.answered}`)}
            {lesson.practice.accuracy !== null && t(` · නිවැරදි ${lesson.practice.accuracy}%`, ` · ${lesson.practice.accuracy}% right first time`)}</p></div>
        <Link className="button primary" to={`/practice/lesson/${lesson.id}`}>{lesson.practice.answered ? t('දිගටම පුහුණු වන්න ', 'Continue practice ') : t('පුහුණුව අරඹන්න ', 'Start practice ')}<Icon name="right" size={18} /></Link>
      </div> : <Empty icon="calculator" title={t('මෙම පාඩමට තවම ප්‍රශ්න නැත', 'No questions for this lesson yet')} />}
      {papers.length > 0 && <><h3 className="sub-heading">{t('ගුරුවරයාගේ පුහුණු පත්‍ර', 'Practice papers from your teacher')}</h3>
        <div className="row-list">{papers.map(paper => <Link key={paper.id} className="item-row" to={`/practice/${paper.id}`}>
          <span className="icon-tile blue"><Icon name="calculator" size={20} /></span>
          <div className="row-copy"><strong>{paper.title}</strong><p>{paper.questionCount}{t(' ප්‍රශ්න', ' questions')}</p></div><Icon name="right" size={18} /></Link>)}</div></>}
    </section>}
    {tab === 'tutes' && <StudentLessonFiles topicId={lesson.id} />}
    {tab === 'videos' && <LessonVideos topicId={lesson.id} />}
    {tab === 'assignments' && <section className="panel hub-card">
      {assignments.length ? <div className="hub-stack">{assignments.map(item => <AssignmentPanel key={item.id} assignment={item} saved={detail.reload} />)}</div>
        : <Empty icon="check" title={t('මෙම පාඩමට පැවරුම් නැත', 'No assignments for this lesson')} />}
    </section>}
    {tab === 'read' && topic && <article className="panel lesson"><h2>{t('පාඩම', 'Lesson')}</h2><p className="preserve">{topic.reading}</p>
      {topic.example && <div className="worked-example"><h3>{t('උදාහරණයක්', 'Worked example')}</h3><p className="preserve">{topic.example}</p></div>}</article>}
    <p className="meta lesson-help"><Link className="text-link" to={`/tutor?topic=${lesson.id}`}><Icon name="spark" size={16} /> {t('මෙම පාඩම ගැන ගණිත සහායකගෙන් අහන්න', 'Ask the math tutor about this lesson')}</Link></p>
  </>
}

/** An assignment with its guide, the student's submission form or the teacher's review. */
export function AssignmentPanel({ assignment, saved, showLesson = false }: { assignment: HubAssignment; saved: () => void; showLesson?: boolean }) {
  const { t, locale } = useLanguage()
  const action = useAction()
  const submission = assignment.submission as HubSubmission | null | undefined
  const [editing, setEditing] = useState(!submission)
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const values = new FormData(form)
    if (!(values.get('file') as File)?.size) values.delete('file')
    void action.run(async () => { await api(`/lesson-assignments/${assignment.id}/submission`, 'POST', values); form.reset(); setEditing(false); saved() },
      t('ඔබේ වැඩ ගුරුවරයාට යැව්වා!', 'Your work was sent to your teacher!'))
  }
  return <article className={`assignment-panel ${submission?.status ?? 'todo'}`}>
    <div className="entry-heading"><div><h3>{assignment.title}</h3>
      {showLesson && <p className="meta">{locale === 'en' ? assignment.topicTitleEn || assignment.topicTitle : assignment.topicTitle}</p>}</div>
      {submission?.status === 'reviewed' ? <Pill tone="green">{t('සමාලෝචනය කළා', 'Reviewed')}</Pill> : submission ? <Pill tone="blue">{t('යැව්වා', 'Submitted')}</Pill>
        : assignment.overdue ? <Pill tone="red">{t('කල් ඉකුත්', 'Past due')}</Pill> : <Pill tone="gold">{t('කළ යුතුයි', 'To do')}</Pill>}</div>
    <p className="meta"><Icon name="calendar" size={15} /> {t('අවසන් දිනය ', 'Due ')}{dateLabel(assignment.dueDate, locale)}{assignment.totalMarks ? t(` · ලකුණු ${assignment.totalMarks}`, ` · ${assignment.totalMarks} marks`) : ''}</p>
    {assignment.details && <p className="preserve">{assignment.details}</p>}
    {assignment.guideUrl && <PdfLink href={assignment.guideUrl} label={t('උපදෙස් පීඩීඑෆ් එක බලන්න', 'Open the guide PDF')} />}
    {submission?.status === 'reviewed' && <div className="teacher-review">
      <strong>{t('ගුරුවරයාගේ ප්‍රතිචාරය', 'Teacher feedback')}{submission.score !== null ? ` · ${submission.score}${assignment.totalMarks ? ` / ${assignment.totalMarks}` : ''}` : ''}</strong>
      <p className="preserve">{submission.feedback}</p></div>}
    {submission && !editing && <p className="meta">{t('යැවූ දිනය ', 'Submitted ')}{dateLabel(submission.submittedAt, locale)}{submission.late ? t(' (ප්‍රමාදයි)', ' (late)') : ''}
      {submission.fileUrl && <> · <a className="text-link" href={submission.fileUrl} target="_blank" rel="noreferrer">{submission.fileName}</a></>}</p>}
    {submission?.status === 'submitted' && !editing && <Button variant="outline" onClick={() => setEditing(true)}>{t('වැඩ යාවත්කාලීන කරන්න', 'Update my work')}</Button>}
    {editing && submission?.status !== 'reviewed' && <form className="hub-form submit-work" onSubmit={submit}>
      <Field label={t('ගුරුවරයාට සටහනක් (අත්‍යවශ්‍ය නොවේ)', 'A note for your teacher (optional)')}><textarea name="note" rows={2} maxLength={3000} defaultValue={submission?.note ?? ''} /></Field>
      <Field label={t('ඔබේ වැඩ: පීඩීඑෆ් හෝ ඡායාරූපය', 'Your work: PDF or photo')}><input className="file-drop" name="file" type="file" accept="application/pdf,image/jpeg,image/png" /></Field>
      {action.feedback}
      <div className="form-actions"><Button type="submit" disabled={action.busy}><Icon name="right" size={18} /> {t('ගුරුවරයාට යවන්න', 'Send to teacher')}</Button>
        {submission && <Button variant="outline" onClick={() => setEditing(false)}>{t('අවලංගු කරන්න', 'Cancel')}</Button>}</div>
    </form>}
    {!editing && action.feedback}
  </article>
}

/* ====================================================================== practice */

export function PracticeHub({ data }: { data: Workspace }) {
  const { t, locale } = useLanguage()
  const lessons = useLoad<{ lessons: Lesson[] }>('/student/lessons')
  const [search, setSearch] = useState('')
  const withQuestions = (lessons.data?.lessons ?? []).filter(lesson => lesson.practice.questions > 0
    && `${lesson.title} ${lesson.titleEn ?? ''}`.toLowerCase().includes(search.trim().toLowerCase()))
  return <>
    <PageTitle title={t('ගණිත පුහුණුව', 'Math practice')} description={t('පාඩමෙන් පාඩම ගුරුවරයා එක් කළ බහුවරණ සහ කෙටි ප්‍රශ්න එකින් එක විසඳන්න.', 'Solve your teacher’s MCQs and short questions one by one, lesson by lesson.')} />
    <label className="search-field"><Icon name="search" size={19} /><input type="search" value={search} onChange={event => setSearch(event.target.value)}
      placeholder={t('පාඩමක් සොයන්න', 'Search lessons')} aria-label={t('පාඩමක් සොයන්න', 'Search lessons')} /></label>
    {lessons.error && <LoadError error={lessons.error} retry={lessons.reload} />}
    {!lessons.data ? <Loading /> : withQuestions.length ? <div className="practice-list">{withQuestions.map(lesson => <Link key={lesson.id} to={`/practice/lesson/${lesson.id}`} className="practice-row panel">
      <span className="chapter-badge">{lesson.chapterNumber ?? '•'}</span>
      <div className="row-copy"><strong>{lessonName(lesson, locale, false)}</strong>
        <p>{t(`ප්‍රශ්න ${lesson.practice.questions} · ගුරුවරයාගේ ${lesson.practice.teacherQuestions}`, `${lesson.practice.questions} questions · ${lesson.practice.teacherQuestions} from your teacher`)}</p>
        <Progress value={lesson.practice.questions ? 100 * lesson.practice.answered / lesson.practice.questions : 0} label={t('පුහුණු ප්‍රගතිය', 'Practice progress')} /></div>
      <div className="practice-stat"><strong>{lesson.practice.accuracy === null ? '—' : `${lesson.practice.accuracy}%`}</strong><small>{t('නිවැරදි', 'correct')}</small></div>
      <Icon name="right" size={18} />
    </Link>)}</div> : <Empty icon="calculator" title={t('තවම පුහුණු ප්‍රශ්න නැත', 'No practice questions yet')}>{t('ගුරුවරයා ප්‍රශ්න එක් කළ විට මෙහි පෙනේ.', 'Questions appear here when your teacher adds them.')}</Empty>}
    {data.assignments.length > 0 && <section className="dash-section"><SectionTitle title={t('ගුරුවරයාගේ පුහුණු පත්‍ර', 'Practice papers from your teacher')} />
      <div className="row-list">{data.assignments.map(paper => <Link key={paper.id} className="item-row" to={`/practice/${paper.id}`}>
        <span className="icon-tile blue"><Icon name="calculator" size={20} /></span><div className="row-copy"><strong>{paper.title}</strong>
          <p>{paper.questionCount}{t(' ප්‍රශ්න', ' questions')}</p></div>{paper.attemptId && <Status value="submitted" />}<Icon name="right" size={18} /></Link>)}</div></section>}
  </>
}

type PracticeQuestion = { id: number; type: 'choice' | 'number' | 'text'; prompt: string; promptEn: string | null; options: string[]; optionsEn: string[] | null; marks: number; source: 'teacher' | 'textbook'; attempted: boolean; firstCorrect: boolean | null }
type Checked = { correct: boolean; answer: string; answerEn: string | null; explanation: string | null; explanationEn: string | null }

export function PracticeRunner() {
  const { t, locale } = useLanguage()
  const { id } = useParams()
  const navigate = useNavigate()
  const set = useLoad<{ topic: { id: number; title: string; titleEn: string | null; chapter: string }; questions: PracticeQuestion[] }>(`/practice/lessons/${Number(id)}`)
  const [onlyNew, setOnlyNew] = useState(true)
  const [index, setIndex] = useState(0)
  const [answer, setAnswer] = useState('')
  const [checked, setChecked] = useState<Checked>()
  const [results, setResults] = useState<boolean[]>([])
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const queue = useMemo(() => {
    const all = set.data?.questions ?? []
    const fresh = all.filter(question => !question.attempted)
    return onlyNew && fresh.length ? fresh : all
  }, [set.data, onlyNew])
  useEffect(() => { setIndex(0); setAnswer(''); setChecked(undefined); setResults([]) }, [onlyNew])
  if (set.error) return <LoadError error={set.error} retry={set.reload} />
  if (!set.data) return <Loading />
  const question = queue[index]
  const finished = index >= queue.length
  const text = (si: string, en: string | null) => locale === 'en' && en ? en : si
  async function check(event?: FormEvent) {
    event?.preventDefault()
    if (!question || !answer.trim() || checked) return
    setBusy(true); setError('')
    try {
      const result = await api<Checked>(`/practice/questions/${question.id}/answer`, 'POST', { answer })
      setChecked(result); setResults(current => [...current, result.correct])
    } catch (reason) { setError((reason as Error).message) } finally { setBusy(false) }
  }
  function next() { setIndex(index + 1); setAnswer(''); setChecked(undefined) }
  const right = results.filter(Boolean).length
  return <>
    <Link className="text-link back-link" to="/practice"><Icon name="back" size={18} /> {t('ගණිත පුහුණුව', 'Math practice')}</Link>
    <PageTitle title={lessonName({ title: set.data.topic.title, titleEn: set.data.topic.titleEn }, locale, false)}>
      {set.data.questions.some(item => item.attempted) && <label className="choice"><input type="checkbox" checked={onlyNew} onChange={event => setOnlyNew(event.target.checked)} /> {t('නොකළ ප්‍රශ්න පමණක්', 'Only questions I haven’t done')}</label>}
    </PageTitle>
    {!queue.length ? <Empty icon="calculator" title={t('ප්‍රශ්න නැත', 'No questions')} /> : finished ? <section className="panel practice-done">
      <Ring value={results.length ? 100 * right / results.length : null} size={110} label={t('ලකුණු', 'Score')} />
      <h2>{t(`ඔබ ${results.length} න් ${right}ක් නිවැරදිව කළා!`, `You got ${right} of ${results.length} right!`)}</h2>
      <div className="form-actions"><Button onClick={() => { setIndex(0); setResults([]); setChecked(undefined); setAnswer(''); set.reload() }}>{t('නැවත පුහුණු වන්න', 'Practise again')}</Button>
        <Button variant="outline" onClick={() => navigate(`/topics/${set.data!.topic.id}`)}>{t('පාඩමට', 'Back to lesson')}</Button></div>
    </section> : <section className="panel practice-card">
      <div className="practice-progress"><span>{t(`ප්‍රශ්නය ${index + 1} / ${queue.length}`, `Question ${index + 1} of ${queue.length}`)}</span>
        <ol className="lesson-pips">{queue.slice(0, 30).map((item, i) => <li key={item.id} className={i < results.length ? (results[i] ? 'ok' : 'miss') : i === index ? 'now' : ''} />)}</ol>
        <span>{t(`නිවැරදි ${right}`, `${right} right`)}</span></div>
      <div className="practice-tags"><Pill tone={question.type === 'choice' ? 'blue' : 'lilac'}>{question.type === 'choice' ? t('බහුවරණ', 'MCQ') : t('කෙටි ප්‍රශ්නය', 'Short question')}</Pill>
        {question.source === 'teacher' ? <Pill tone="green">{t('ගුරුවරයාගේ', 'From your teacher')}</Pill> : <Pill>{t('පෙළපොත', 'Textbook')}</Pill>}
        <Pill>{t(`ලකුණු ${question.marks}`, `${question.marks} mark(s)`)}</Pill></div>
      <h2 className="practice-prompt">{text(question.prompt, question.promptEn)}</h2>
      <form onSubmit={check}>
        {question.type === 'choice' ? <div className="practice-options">{question.options.map((option, i) => {
          const label = locale === 'en' && question.optionsEn?.[i] ? question.optionsEn[i] : option
          const state = checked ? (option === checked.answer ? 'right' : answer === String(i) ? 'wrong' : 'fade') : answer === String(i) ? 'picked' : ''
          return <button type="button" key={i} className={`practice-option ${state}`} disabled={!!checked} onClick={() => setAnswer(String(i))} aria-pressed={answer === String(i)}>
            <span className="option-letter">{String.fromCharCode(65 + i)}</span>{label}</button>
        })}</div> : <Field label={t('ඔබේ පිළිතුර', 'Your answer')}><input value={answer} onChange={event => setAnswer(event.target.value)} disabled={!!checked} maxLength={1500} autoFocus /></Field>}
        {error && <Notice>{error}</Notice>}
        {checked && <div className={`practice-feedback ${checked.correct ? 'ok' : 'miss'}`} role="status">
          <strong>{checked.correct ? t('නියමයි! නිවැරදියි.', 'Correct — well done!') : t('අහෝ! නිවැරදි පිළිතුර:', 'Not quite. The answer is:')}</strong>
          {!checked.correct && <span className="model-answer">{locale === 'en' && checked.answerEn ? checked.answerEn : checked.answer}</span>}
          {(checked.explanation || checked.explanationEn) && <p>{text(checked.explanation ?? '', checked.explanationEn)}</p>}
        </div>}
        <div className="form-actions">
          {!checked ? <Button type="submit" disabled={busy || !answer.trim()}>{t('පිළිතුර පරීක්ෂා කරන්න', 'Check answer')}</Button>
            : <Button onClick={next}>{index + 1 >= queue.length ? t('අවසන් කරන්න', 'Finish') : t('ඊළඟ ප්‍රශ්නය ', 'Next question ')}<Icon name="right" size={18} /></Button>}
        </div>
      </form>
    </section>}
  </>
}

/* ====================================================================== my tutes */

type Material = { id: number; title: string; titleEn?: string | null; kind: 'tute' | 'quiz' | 'worksheet'; instructions: string | null; instructionsEn?: string | null; exerciseCount: number | null; completedExercises: number; topicId: number; createdAt: string; fileUrl: string }

export function MyTutesHub({ data }: { data: Workspace }) {
  const { t, locale } = useLanguage()
  const materials = useLoad<{ worksheets: Material[]; assignments: HubAssignment[] }>('/student/materials')
  const [filter, setFilter] = useState<'all' | 'tutes' | 'assignments' | 'todo'>('all')
  const [openLesson, setOpenLesson] = useState<number>()
  const kindLabel = { tute: t('ටියුට්', 'Tute'), quiz: t('කෙටි පරීක්ෂණය', 'Quiz'), worksheet: t('ප්‍රශ්න පත්‍රය', 'Question paper') }
  const lessons = useMemo(() => {
    const topics = [...data.topics].sort((a, b) => (a.chapterNumber ?? 999) - (b.chapterNumber ?? 999) || a.id - b.id)
    return topics.map(topic => ({
      topic,
      sheets: (materials.data?.worksheets ?? []).filter(item => item.topicId === topic.id),
      tasks: (materials.data?.assignments ?? []).filter(item => item.topicId === topic.id),
    })).filter(group => (filter !== 'assignments' && group.sheets.length) || (filter !== 'tutes' && group.tasks.length))
      .filter(group => filter !== 'todo' || group.tasks.some(task => !task.submission) || group.sheets.some(sheet => sheet.exerciseCount && sheet.completedExercises < sheet.exerciseCount))
  }, [data.topics, materials.data, filter])
  if (materials.error) return <LoadError error={materials.error} retry={materials.reload} />
  const todo = (materials.data?.assignments ?? []).filter(task => !task.submission).length
  return <>
    <PageTitle title={t('මගේ ටියුට්', 'My tutes')} description={t('පාඩමෙන් පාඩම ටියුට් පීඩීඑෆ් සහ පැවරුම්.', 'Tute PDFs and assignments, lesson by lesson.')} />
    <Tabs label={t('පෙරහන', 'Filter')} value={filter} onChange={setFilter} options={[
      ['all', t('සියල්ල', 'All')], ['tutes', t('ටියුට් / පීඩීඑෆ්', 'Tutes & PDFs'), materials.data?.worksheets.length],
      ['assignments', t('පැවරුම්', 'Assignments'), materials.data?.assignments.length], ['todo', t('කළ යුතු', 'To do'), todo]]} />
    {!materials.data ? <Loading /> : lessons.length ? <div className="lesson-accordion">{lessons.map(({ topic, sheets, tasks }) => {
      const open = openLesson === topic.id || lessons.length === 1
      return <section className={`panel accordion-item ${open ? 'open' : ''}`} key={topic.id}>
        <button type="button" className="accordion-head" aria-expanded={open} onClick={() => setOpenLesson(open ? undefined : topic.id)}>
          <span className="chapter-badge small">{topic.chapterNumber ?? '•'}</span>
          <strong>{lessonName(topic, locale, false)}</strong>
          <span className="accordion-counts">{sheets.length > 0 && filter !== 'assignments' && <Pill tone="blue">{t(`ගොනු ${sheets.length}`, `${sheets.length} PDF`)}</Pill>}
            {tasks.length > 0 && filter !== 'tutes' && <Pill tone={tasks.some(task => !task.submission) ? 'gold' : 'green'}>{t(`පැවරුම් ${tasks.length}`, `${tasks.length} assignment(s)`)}</Pill>}</span>
          <Icon name="right" size={18} />
        </button>
        {open && <div className="accordion-body">
          {filter !== 'assignments' && sheets.map(sheet => <article className="material-row" key={sheet.id}>
            <span className="icon-tile blue"><Icon name="file" size={20} /></span>
            <div className="row-copy"><strong>{named(locale, sheet.title, sheet.titleEn)}</strong> <Pill tone="lilac">{kindLabel[sheet.kind]}</Pill>
              {sheet.instructions && <p className="preserve">{named(locale, sheet.instructions, sheet.instructionsEn)}</p>}
              {sheet.kind === 'tute' && sheet.exerciseCount ? <div className="tute-mini"><Progress value={100 * sheet.completedExercises / sheet.exerciseCount} label={t('ටියුට් ප්‍රගතිය', 'Tute progress')} />
                <span>{sheet.completedExercises}/{sheet.exerciseCount}</span></div> : null}</div>
            <div className="row-actions"><PdfLink href={tutePdf(locale, sheet.fileUrl)} />
              {sheet.kind === 'tute' && <Link className="button outline" to={`/tutes/${sheet.id}`}>{t('අභ්‍යාස කරන්න', 'Do exercises')}</Link>}</div>
          </article>)}
          {filter !== 'tutes' && tasks.map(task => <AssignmentPanel key={task.id} assignment={task} saved={materials.reload} />)}
        </div>}
      </section>
    })}</div> : <Empty icon="file" title={filter === 'todo' ? t('කළ යුතු දෙයක් නැත!', 'Nothing left to do!') : t('තවම ටියුට් හෝ පැවරුම් නැත', 'No tutes or assignments yet')} />}
  </>
}

/* ====================================================================== my progress */

type Report = {
  summary: { lessons: number; started: number; completed: number; averageScore: number | null; practiceAnswered: number; practiceCorrect: number
    practiceAccuracy: number | null; exercisesCompleted: number; exercisesTotal: number; assignmentsSubmitted: number; assignmentsTotal: number }
  weeks: { weekStart: string; practice: number; tute: number; assignment: number }[]
  lessons: Pick<Lesson, 'id' | 'title' | 'titleEn' | 'chapterNumber' | 'progress' | 'score' | 'status' | 'practice' | 'tutes' | 'assignments' | 'lastActivity'>[]
  best: Lesson[]; improve: Lesson[]; recent: Lesson[]
}

export function ProgressHub() {
  const { t, locale } = useLanguage()
  const report = useLoad<Report>('/student/progress')
  const [table, setTable] = useState(false)
  if (report.error) return <LoadError error={report.error} retry={report.reload} />
  if (!report.data) return <Loading />
  const { summary, weeks, lessons, best, improve, recent } = report.data
  const tiles: [string, string, string, 'blue' | 'mint' | 'gold' | 'lilac'][] = [
    [summary.averageScore === null ? '—' : `${summary.averageScore}%`, t('සාමාන්‍ය ලකුණු', 'Average score'), 'bars', 'blue'],
    [`${summary.completed}/${summary.lessons}`, t('සම්පූර්ණ පාඩම්', 'Lessons completed'), 'check', 'mint'],
    [summary.practiceAccuracy === null ? '—' : `${summary.practiceAccuracy}%`, t(`පුහුණු නිරවද්‍යතාව (ප්‍රශ්න ${summary.practiceAnswered})`, `Practice accuracy (${summary.practiceAnswered} questions)`), 'calculator', 'lilac'],
    [`${summary.assignmentsSubmitted}/${summary.assignmentsTotal}`, t('යැවූ පැවරුම්', 'Assignments handed in'), 'file', 'gold'],
  ]
  const reason = (lesson: Lesson) => lesson.score !== null && lesson.score < 75
    ? t(`ලකුණු ${lesson.score}% යි. ප්‍රශ්න නැවත පුහුණු වන්න.`, `Score is ${lesson.score}%. Practise the questions again.`)
    : t(`${lesson.progress ?? 0}% පමණක් සම්පූර්ණයි. ඉතිරි කොටස් අවසන් කරන්න.`, `Only ${lesson.progress ?? 0}% done. Finish the remaining work.`)
  return <>
    <PageTitle title={t('මගේ ප්‍රගතිය', 'My progress')} description={t('ඔබේ සියලු ක්‍රියාකාරකම්වල සාරාංශය: ප්‍රස්තාර, හොඳම පාඩම් සහ වැඩිදියුණු කළ යුතු පාඩම්.', 'A summary of all your activity: charts, your best lessons and lessons to improve.')} />
    <div className="metric-grid four">{tiles.map(([value, label, icon, tone]) => <div className="panel metric" key={label}>
      <span className={`icon-tile ${tone}`}><Icon name={icon as 'bars'} /></span><strong>{value}</strong><p>{label}</p></div>)}</div>

    <section className="panel hub-card viz-root">
      <SectionTitle title={t('සති අනුව ක්‍රියාකාරකම් (සති 8)', 'Weekly activity (last 8 weeks)')}>
        <Button variant="text" onClick={() => setTable(!table)}>{table ? t('ප්‍රස්තාරය', 'Show chart') : t('වගුවක් ලෙස', 'Show as table')}</Button></SectionTitle>
      {table ? <ActivityTable weeks={weeks} locale={locale} /> : <ActivityChart weeks={weeks} locale={locale} />}
    </section>

    <div className="hub-split even">
      <section className="panel hub-card">
        <SectionTitle title={t('ඔබේ හොඳම පාඩම්', 'Your best lessons')}><Icon name="award" /></SectionTitle>
        {best.length ? <ol className="rank-list">{best.map((lesson, i) => <li key={lesson.id}><span className="rank">{i + 1}</span>
          <Link to={`/topics/${lesson.id}`} className="text-link">{lessonName(lesson, locale)}</Link><strong>{lesson.score}%</strong></li>)}</ol>
          : <Empty icon="award" title={t('තවම ලකුණු නැත', 'No scores yet')}>{t('පුහුණු ප්‍රශ්න කර ලකුණු ලබා ගන්න.', 'Answer practice questions to earn scores.')}</Empty>}
      </section>
      <section className="panel hub-card">
        <SectionTitle title={t('වැඩිදියුණු කළ යුතු පාඩම්', 'Lessons to improve')}><Icon name="alert" /></SectionTitle>
        {improve.length ? <ul className="improve-list">{improve.map(lesson => <li key={lesson.id}>
          <div><Link to={`/topics/${lesson.id}`} className="text-link">{lessonName(lesson, locale)}</Link><p className="meta">{reason(lesson)}</p></div>
          <Link className="button outline" to={lesson.practice.questions ? `/practice/lesson/${lesson.id}` : `/topics/${lesson.id}`}>{t('පුහුණු වන්න', 'Practise')}</Link></li>)}</ul>
          : <Empty icon="check" title={t('වැඩිදියුණු කළ යුතු පාඩම් නැත', 'Nothing to improve right now')} />}
      </section>
    </div>

    <section className="panel hub-card viz-root">
      <SectionTitle title={t('පාඩම් අනුව ලකුණු සහ ප්‍රගතිය', 'Score and progress by lesson')} />
      <LessonBars lessons={lessons.filter(lesson => lesson.status !== 'not_started')} locale={locale} />
      {lessons.every(lesson => lesson.status === 'not_started') && <Empty icon="chart" title={t('තවම පාඩමක් ආරම්භ කර නැත', 'No lessons started yet')} />}
    </section>

    <section className="panel hub-card">
      <SectionTitle title={t('මෑත ක්‍රියාකාරකම්', 'Recent activity')} />
      {recent.length ? <div className="row-list">{recent.map(lesson => <Link className="item-row" key={lesson.id} to={`/topics/${lesson.id}`}>
        <span className="chapter-badge small">{lesson.chapterNumber ?? '•'}</span>
        <div className="row-copy"><strong>{lessonName(lesson, locale, false)}</strong>
          <p>{dateLabel(lesson.lastActivity, locale)} · {t(`ප්‍රශ්න ${lesson.practice.answered} · අභ්‍යාස ${lesson.tutes.completed} · පැවරුම් ${lesson.assignments.submitted}`, `${lesson.practice.answered} questions · ${lesson.tutes.completed} exercises · ${lesson.assignments.submitted} assignments`)}</p></div>
        <StatusPill status={lesson.status} /></Link>)}</div> : <Empty icon="clock" title={t('තවම ක්‍රියාකාරකම් නැත', 'No activity yet')} />}
    </section>
  </>
}

const SERIES = [['practice', '--series-1'], ['tute', '--series-2'], ['assignment', '--series-3']] as const

function weekLabel(date: string, locale: Locale) {
  return shortDate(date, locale)
}

/** Stacked weekly bars: practice answers, tute exercises, assignment submissions. Legend + per-bar tooltips. */
function ActivityChart({ weeks, locale }: { weeks: Report['weeks']; locale: Locale }) {
  const { t } = useLanguage()
  const [hover, setHover] = useState<number>()
  const names = { practice: t('පුහුණු ප්‍රශ්න', 'Practice questions'), tute: t('ටියුට් අභ්‍යාස', 'Tute exercises'), assignment: t('පැවරුම්', 'Assignments') }
  const totals = weeks.map(week => week.practice + week.tute + week.assignment)
  const max = Math.max(4, ...totals)
  const width = 640, height = 220, left = 34, bottom = 28, top = 10
  const band = (width - left) / weeks.length
  const bar = Math.min(42, band * 0.56)
  const y = (value: number) => top + (height - top - bottom) * (1 - value / max)
  const ticks = [0, Math.round(max / 2), max]
  if (totals.every(total => total === 0)) return <Empty icon="chart" title={t('පසුගිය සති 8 තුළ ක්‍රියාකාරකම් නැත', 'No activity in the last 8 weeks')} />
  return <div className="chart-wrap">
    <ul className="chart-legend">{SERIES.map(([key, color]) => <li key={key}><span style={{ background: `var(${color})` }} />{names[key]}</li>)}</ul>
    <svg viewBox={`0 0 ${width} ${height}`} className="chart" role="img" aria-label={t('සති අනුව ක්‍රියාකාරකම් ප්‍රස්තාරය', 'Weekly activity chart')}>
      {ticks.map(tick => <g key={tick}><line x1={left} x2={width} y1={y(tick)} y2={y(tick)} className="grid" /><text x={left - 6} y={y(tick) + 4} className="axis" textAnchor="end">{tick}</text></g>)}
      {weeks.map((week, i) => {
        const x = left + band * i + (band - bar) / 2
        let base = 0
        return <g key={week.weekStart} onMouseEnter={() => setHover(i)} onMouseLeave={() => setHover(undefined)}>
          <rect x={left + band * i} y={top} width={band} height={height - top - bottom} fill="transparent" />
          {SERIES.map(([key, color]) => {
            const value = week[key]
            if (!value) return null
            const y1 = y(base + value), y0 = y(base)
            base += value
            return <rect key={key} x={x} y={y1 + 1} width={bar} height={Math.max(0, y0 - y1 - 2)} rx={base === totals[i] ? 4 : 0} style={{ fill: `var(${color})` }} />
          })}
          <text x={x + bar / 2} y={height - 8} className="axis" textAnchor="middle">{weekLabel(week.weekStart, locale)}</text>
          {totals[i] > 0 && <text x={x + bar / 2} y={y(totals[i]) - 5} className="value" textAnchor="middle">{totals[i]}</text>}
        </g>
      })}
    </svg>
    {hover !== undefined && <div className="chart-tooltip" style={{ left: `${(left + band * hover + band / 2) / width * 100}%` }}>
      <strong>{t('සතිය ', 'Week of ')}{weekLabel(weeks[hover].weekStart, locale)}</strong>
      {SERIES.map(([key, color]) => <span key={key}><i style={{ background: `var(${color})` }} />{names[key]}: {weeks[hover][key]}</span>)}
    </div>}
  </div>
}

function ActivityTable({ weeks, locale }: { weeks: Report['weeks']; locale: Locale }) {
  const { t } = useLanguage()
  return <div className="table-scroll"><table className="hub-table">
    <thead><tr><th>{t('සතිය', 'Week')}</th><th>{t('පුහුණු ප්‍රශ්න', 'Practice questions')}</th><th>{t('ටියුට් අභ්‍යාස', 'Tute exercises')}</th><th>{t('පැවරුම්', 'Assignments')}</th></tr></thead>
    <tbody>{weeks.map(week => <tr key={week.weekStart}><td>{weekLabel(week.weekStart, locale)}</td><td>{week.practice}</td><td>{week.tute}</td><td>{week.assignment}</td></tr>)}</tbody>
  </table></div>
}

/** One row per started lesson: progress bar (light) with the score marked, values in text. */
function LessonBars({ lessons, locale }: { lessons: Report['lessons']; locale: Locale }) {
  const { t } = useLanguage()
  if (!lessons.length) return null
  return <div className="lesson-bars">
    <ul className="chart-legend"><li><span style={{ background: 'var(--series-1)' }} />{t('ලකුණු', 'Score')}</li><li><span className="legend-track" />{t('ප්‍රගතිය', 'Progress')}</li></ul>
    {lessons.map(lesson => <div className="lesson-bar" key={lesson.id} title={`${lessonName(lesson, locale)} · ${t('ලකුණු', 'Score')} ${lesson.score ?? '—'}% · ${t('ප්‍රගතිය', 'Progress')} ${lesson.progress ?? 0}%`}>
      <Link to={`/topics/${lesson.id}`} className="lesson-bar-name">{lessonName(lesson, locale)}</Link>
      <div className="lesson-bar-track">
        <span className="progress-fill" style={{ width: `${lesson.progress ?? 0}%` }} />
        {lesson.score !== null && <span className="score-fill" style={{ width: `${lesson.score}%` }} />}
      </div>
      <span className="lesson-bar-values">{lesson.score === null ? '—' : `${lesson.score}%`} <small>· {lesson.progress ?? 0}%</small></span>
    </div>)}
  </div>
}
