import { useLanguage } from './language'
import { useEffect, useRef, useState, type FormEvent } from 'react'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { api, type Assignment, type AttemptDetail, type Topic, type TutorResult, type Workspace } from './api'
import { demoText } from './demo-language'
import { Button, dateLabel, Empty, Field, Icon, Notice, PageTitle, Progress, SectionTitle, Status } from './ui'
import { StudentLessonFiles } from './lesson-files'
import { StudentTutes } from './tutes'

const topicIcons = ['calculator', 'cube', 'function', 'chart'] as const
const colors = ['blue', 'gold', 'lilac', 'mint']
const completedStatuses = ['completed', 'graded', 'reviewed', 'marked']

function TopicCard({ topic, index }: { topic: Topic; index: number }) {
  const { t } = useLanguage()
  const color = colors[index % colors.length]
  return <Link to={`/topics/${topic.id}`} className="topic-card">
    <div className="topic-top">
      <span className={`icon-tile ${color}`}><Icon name={topicIcons[index % topicIcons.length]} size={24} /></span>
      <Icon name="diagonal" size={18} />
    </div>
    <div><h3>{topic.title}</h3><p>{topic.subtitle || topic.description}</p></div>
    <div className="topic-progress"><Progress value={topic.mastery} label={t(`${topic.title} ප්‍රගතිය`, `${topic.title} progress`)} /><span>{Math.round(topic.mastery)}%</span></div>
  </Link>
}

export function StudentHome({ data }: { data: Workspace }) {
  const { t } = useLanguage()
  const { user, topics, stats, assignments, attempts } = data
  const nextTopic = topics.find(topic => topic.mastery < 100) ?? topics[0]
  const nextTask = assignments.find(assignment => !attempts.some(attempt => attempt.assignmentId === assignment.id && [...completedStatuses, 'needs_review'].includes(attempt.status)))
  const firstName = user.name.split(' ')[0]
  return <>
    <div className="greeting">
      <div><h1>{t("ආයුබෝවන්, ", "Hello, ")}{firstName}! <span aria-hidden="true">👋</span></h1>
        <p>{t("අදත් ගණිතය ටිකක් ඉගෙන ගනිමු!", "Ready to learn some math today?")}</p></div>
      <span className="grade-pill"><Icon name="school" size={19} />{t(" 6 ශ්‍රේණිය · ගණිතය", " Grade 6 · Mathematics")}</span>
    </div>
    <div className="dashboard-grid">
      <div className="dashboard-primary">
        <section className="learning-hero">
          <img className="hero-art" src="/math-forms.webp" alt="" width="980" height="653" fetchPriority="high" />
          <div className="hero-copy">
            <span className="hero-tag"><Icon name="book" size={16} /> {nextTopic ? t("දිගටම ඉගෙන ගන්න", "Continue learning") : t("ඔබේ ගණිත පාඩම්", "Your math lessons")}</span>
            <h2>{nextTopic?.title || t("ගණිත ගමන අරඹමු", "Start learning math")}</h2>
            <p>{nextTopic?.description || t("පාඩම් ලබා ගැනීමට ඔබේ ගුරුවරයා සමඟ සම්බන්ධ වන්න.", "Ask your teacher about adding lessons to your class.")}</p>
            <Link className="button gold" to={nextTopic ? `/topics/${nextTopic.id}` : '/topics'}>{t("පාඩම බලන්න ", "Open lesson ")}<Icon name="right" size={18} /></Link>
          </div>
        </section>
        <section className="dash-section">
          <SectionTitle title={t("ගණිත මාතෘකා", "Math topics")}><Link className="text-link" to="/topics">{t("සියල්ල බලන්න ", "View all ")}<Icon name="right" size={17} /></Link></SectionTitle>
          {topics.length ? <div className="topic-grid dashboard-topics">{topics.slice(0, 4).map((topic, index) => <TopicCard key={topic.id} topic={topic} index={index} />)}</div>
            : <Empty title={t("තවමත් පාඩම් කිසිවක් නැත", "No lessons yet")} />}
        </section>
        <section className="dash-section">
          <SectionTitle title={t("මගේ පුහුණුව", "My practice")}><Link className="text-link" to="/practice">{t("සියල්ල බලන්න ", "View all ")}<Icon name="right" size={17} /></Link></SectionTitle>
          {nextTask ? <AssignmentRow assignment={nextTask} data={data} /> : <Empty icon="calculator" title={t("කරන්න ඉතිරි පුහුණු නැත", "You're all caught up")} />}
        </section>
      </div>
      <aside className="dashboard-aside" aria-label={t("ප්‍රගතිය සහ උපකාර", "Progress and help")}>
        <section className="panel progress-panel">
          <SectionTitle title={t("මගේ ප්‍රගතිය", "My progress")}><span className="icon-tile small blue"><Icon name="bars" size={19} /></span></SectionTitle>
          <div className="progress-ring" role="img" aria-label={t(`සාමාන්‍ය ලකුණු ${Math.round(stats.mastery)}%`, `Average score ${Math.round(stats.mastery)}%`)}
            style={{ background: `conic-gradient(#5276ec ${Math.min(Math.max(stats.mastery, 0), 100)}%, var(--track) 0)` }}>
            <div><strong>{Math.round(stats.mastery)}<small>%</small></strong><span>{t("සාමාන්‍ය ලකුණු", "Average score")}</span></div>
          </div>
          <ul className="stat-list">
            <li><span className="icon-tile small mint"><Icon name="check" size={18} /></span><span>{t("සම්පූර්ණ කළ පුහුණු", "Completed assignments")}</span><strong>{stats.completed}/{stats.assigned}</strong></li>
            <li><span className="icon-tile small gold"><Icon name="fire" size={18} /></span><span>{t("අඛණ්ඩ පුහුණු දින", "Day streak")}</span><strong>{stats.streak}</strong></li>
          </ul>
          <Link className="button outline full" to="/progress">{t("ප්‍රගතිය බලන්න ", "View progress ")}<Icon name="right" size={17} /></Link>
        </section>
        <section className="tutor-promo">
          <span className="icon-tile gold"><Icon name="spark" size={23} /></span>
          <h2>{t("ගණිත ප්‍රශ්නයක්ද?", "Have a math question?")}</h2>
          <p>{t("සිංහලෙන් අහන්න. අදාළ පාඩම සොයාගන්න.", "Ask a question and find the relevant lesson.")}</p>
          <Link to="/tutor" className="text-link">{t("ගණිත සහායක විවෘත කරන්න ", "Open the math tutor ")}<Icon name="right" size={17} /></Link>
        </section>
      </aside>
    </div>
  </>
}

export function Topics({ data }: { data: Workspace }) {
  const { t } = useLanguage()
  const [params, setParams] = useSearchParams()
  const search = params.get('q') ?? ''
  const topics = data.topics.filter(topic => `${topic.title} ${topic.subtitle} ${topic.description} ${topic.slug}`.toLowerCase().includes(search.trim().toLowerCase()))
  return <>
    <PageTitle title={t("ගණිත පාඩම්", "Math lessons")} description={t("ඔයාට ඉගෙන ගන්න ඕනෑ මාතෘකාව තෝරන්න.", "Choose a topic to learn.")} />
    <label className="search-field"><Icon name="search" size={19} /><input type="search" aria-label={t("මාතෘකා සොයන්න", "Search topics")} placeholder={t("මාතෘකාවක් සොයන්න", "Search for a topic")} value={search} onChange={event => setParams(event.target.value ? { q: event.target.value } : {}, { replace: true })} /></label>
    {topics.length ? <div className="topic-grid topic-grid-wide">{topics.map((topic, index) => <TopicCard key={topic.id} topic={topic} index={index} />)}</div>
      : <Empty title={search ? t("ගැළපෙන මාතෘකා නැත", "No matching topics") : t("තවමත් පාඩම් එකතු කර නැත", "No lessons have been added yet")}>{t("වෙනත් වචනයක් යොදා බලන්න.", "Try a different search term.")}</Empty>}
  </>
}

export function TopicLesson({ data }: { data: Workspace }) {
  const { t } = useLanguage()
  const { id } = useParams()
  const topic = data.topics.find(item => item.id === Number(id))
  if (!topic) return <Empty title={t("මේ පාඩම සොයාගත නොහැක", "This lesson is unavailable")} />
  const assignments = data.assignments.filter(item => item.topicId === topic.id)
  return <>
    <Link className="text-link back-link" to="/topics"><Icon name="back" size={18} />{t(" ගණිත පාඩම්", " Math lessons")}</Link>
    <PageTitle title={topic.title} description={topic.description}><span className="grade-pill"><Icon name="clock" size={18} />{t(" මිනිත්තු ", " Minutes ")}{topic.minutes}</span></PageTitle>
    <div className="reading-layout">
      <article className="panel lesson"><h2>{t("පාඩම", "Lesson")}</h2>
        <p className="preserve">{topic.reading || t('පාඩම් පෙළ තවම එක් කර නැත.', 'The lesson text has not been added yet.')}</p>
        {topic.example && <div className="worked-example"><h3>{t("උදාහරණයක්", "Worked example")}</h3><p className="preserve">{topic.example}</p></div>}
        <p className="meta"><Icon name="book" size={18} /> {[topic.sourceTitle, topic.chapter, topic.page ? t(`පිටුව ${topic.page}`, `Page ${topic.page}`) : ''].filter(Boolean).join(' · ')}</p>
      </article>
      <aside className="panel shortcut-panel">
        <span className="icon-tile lilac"><Icon name="spark" /></span>
        <h2>{t("ප්‍රශ්නයක් අහන්න", "Ask a question")}</h2><p>{t("මෙම මාතෘකාව ගැන සිංහලෙන් අහන්න.", "Ask the tutor about this topic.")}</p>
        <Link to={`/tutor?topic=${topic.id}`} className="button primary">{t("සහායක විවෘත කරන්න ", "Open tutor ")}<Icon name="right" size={16} /></Link>
        <Link to="/messages" className="text-link"><Icon name="messages" size={18} /> {t('ගුරුවරයාට පණිවිඩයක් යවන්න', 'Message your teacher')}</Link>
      </aside>
    </div>
    <StudentLessonFiles key={topic.id} topicId={topic.id} />
    <section className="dash-section"><SectionTitle title={t("මේ පාඩම පුහුණු වෙන්න", "Practice this lesson")} />
      {assignments.length ? <div className="row-list">{assignments.map(assignment => <AssignmentRow key={assignment.id} assignment={assignment} data={data} />)}</div>
        : <Empty title={t("මේ පාඩමට තවම පුහුණු එකතු කර නැත", "No assignments for this lesson yet")} icon="calculator" />}
    </section>
  </>
}

function AssignmentRow({ assignment, data }: { assignment: Assignment; data: Workspace }) {
  const { t, locale } = useLanguage()
  const attempt = data.attempts.find(item => item.id === assignment.attemptId)
  return <Link className="item-row" to={`/practice/${assignment.id}`}>
    <span className="icon-tile blue"><Icon name="calculator" size={23} /></span>
    <div className="row-copy"><strong>{assignment.title}</strong><p>{assignment.questionCount}{t(" ප්‍රශ්න", " questions")}{assignment.dueDate ? t(` · අවසන් දිනය ${dateLabel(assignment.dueDate, locale)}`, ` · Due ${dateLabel(assignment.dueDate, locale)}`) : ''}</p></div>
    {attempt && <Status value={attempt.status === 'draft' ? 'in_progress' : attempt.status} />}<Icon name="right" size={18} />
  </Link>
}

export function PracticeList({ data }: { data: Workspace }) {
  const { t } = useLanguage()
  return <>
    <PageTitle title={t("ගණිත පුහුණුව", "Math practice")} description={t("ප්‍රශ්න විසඳලා, පිළිතුරු සහ ප්‍රතිචාර බලන්න.", "Solve questions and see your answers and feedback.")} />
    {data.assignments.length ? <div className="row-list">{data.assignments.map(assignment => <AssignmentRow key={assignment.id} assignment={assignment} data={data} />)}</div>
      : <Empty title={t("තවම පුහුණු කිසිවක් නැත", "No assignments yet")} icon="calculator">{t("ගුරුවරයා පුහුණුවක් පළ කළ විට මෙහි පෙන්වයි.", "Assignments will appear here when your teacher publishes them.")}</Empty>}
  </>
}

export function PracticeAttempt({ data, refresh }: { data: Workspace; refresh: () => Promise<void> }) {
  const { locale, t } = useLanguage()
  const translateDemo = locale === 'en' && Boolean(data.institution.demo)
  const { id } = useParams()
  const assignment = data.assignments.find(item => item.id === Number(id))
  const [attempt, setAttempt] = useState<AttemptDetail>()
  const [answers, setAnswers] = useState<Record<number, string>>({})
  const [uploaded, setUploaded] = useState<Record<number, boolean>>({})
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const loadedAttemptId = useRef<number>(undefined)
  const attemptId = assignment?.attemptId
  useEffect(() => {
    let live = true
    if (attemptId && loadedAttemptId.current !== attemptId) {
      setBusy(true)
      api<AttemptDetail>(`/attempts/${attemptId}`).then(result => {
        if (!live) return
        loadedAttemptId.current = result.id
        setAttempt(result)
        setAnswers(Object.fromEntries(result.questions.map(question => [question.id, question.response ?? ''])))
      }).catch(reason => { if (live) setError(reason.message) }).finally(() => { if (live) setBusy(false) })
    }
    return () => { live = false }
  }, [attemptId])
  if (!assignment) return <Empty title={t("මේ පුහුණුව සොයාගත නොහැක", "This assignment is unavailable")} />
  const currentAssignment = assignment
  async function run(work: () => Promise<void>) {
    setBusy(true); setError('')
    try { await work() }
    catch (reason) { setError((reason as Error).message) }
    finally { setBusy(false) }
  }
  async function start() {
    await run(async () => {
      const result = await api<{ id: number }>(`/assignments/${currentAssignment.id}/attempts`, 'POST')
      const detail = await api<AttemptDetail>(`/attempts/${result.id}`)
      loadedAttemptId.current = detail.id
      setAttempt(detail)
      setAnswers(Object.fromEntries(detail.questions.map(question => [question.id, question.response ?? ''])))
      await refresh()
    })
  }
  async function submit(event: FormEvent) {
    event.preventDefault()
    if (!attempt) return
    await run(async () => {
      setAttempt(await api<AttemptDetail>(`/attempts/${attempt.id}/submit`, 'POST', {
        responses: attempt.questions.map(question => ({ questionId: question.id, answer: answers[question.id]?.trim() ?? '' })),
      }))
      await refresh()
    })
  }
  async function upload(questionId: number, file: File) {
    if (!attempt) return
    const payload = new FormData()
    payload.set('questionId', String(questionId))
    payload.set('file', file)
    await run(async () => {
      await api(`/attempts/${attempt.id}/photo`, 'POST', payload)
      setUploaded(current => ({ ...current, [questionId]: true }))
    })
  }
  const isOpen = attempt && ['in_progress', 'draft', 'started'].includes(attempt.status)
  return <>
    <Link className="text-link back-link" to="/practice"><Icon name="back" size={18} />{t(" පුහුණු ලැයිස්තුව", " Assignments")}</Link>
    <PageTitle title={assignment.title} description={assignment.description} />
    {error && <Notice>{error}</Notice>}
    {!attempt ? <section className="panel start-card"><span className="icon-tile blue"><Icon name="calculator" /></span>
      <h2>{assignment.questionCount}{t(" ප්‍රශ්න", " questions")}</h2><Button onClick={start} disabled={busy}>{busy ? t("විවෘත වෙමින්…", "Opening…") : attemptId ? t("නැවත උත්සාහ කරන්න", "Try again") : t("පුහුණුව අරඹන්න", "Start practice")} <Icon name="right" size={18} /></Button></section>
      : <form className="form-stack" onSubmit={submit}>
        {!isOpen && <div className="panel result-panel"><Status value={attempt.status} /><h2>{attempt.score === null ? t("පිළිතුරු ලැබුණා", "Answers received") : t(`ලකුණු ${attempt.score} / ${attempt.total}`, `Score ${attempt.score} / ${attempt.total}`)}</h2>
          {attempt.feedback && <p>{demoText(attempt.feedback, translateDemo)}</p>}
          {['graded', 'completed', 'marked', 'submitted'].includes(attempt.status)
            && <Button variant="outline" disabled={busy} onClick={() => run(async () => {
              await api(`/attempts/${attempt.id}/request-review`, 'POST')
              setAttempt(await api<AttemptDetail>(`/attempts/${attempt.id}`))
              await refresh()
            })}>{t("ගුරුවරයාගේ සමාලෝචනය ඉල්ලන්න", "Ask your teacher to review")}</Button>}
        </div>}
        {attempt.questions.map((question, index) => <fieldset key={question.id} className="panel question-panel">
          <legend>{t("ප්‍රශ්නය ", "Question ")}{index + 1}{t(" · ලකුණු ", " · Points ")}{question.marks}</legend><h2>{demoText(question.prompt, translateDemo)}</h2>
          {isOpen ? <>
            {question.options.length ? <div className="choices">{question.options.map(option => <label key={option} className="choice">
              <input type="radio" name={`q-${question.id}`} value={option} checked={answers[question.id] === option}
                onChange={event => setAnswers({ ...answers, [question.id]: event.target.value })} /> {option}
            </label>)}</div>
              : <Field label={t("ඔයාගේ පිළිතුර", "Your answer")}><input value={answers[question.id] ?? ''} onChange={event => setAnswers({ ...answers, [question.id]: event.target.value })} maxLength={1500} /></Field>}
            <label className="upload-control"><Icon name="camera" size={18} /><span>{uploaded[question.id] || question.attachment ? t("ඡායාරූපය එක් කළා · වෙනස් කරන්න", "Photo added · replace") : t("ලිඛිත වැඩේ ඡායාරූපයක් එක් කරන්න", "Add a photo of your work")}</span>
              <input type="file" accept="image/jpeg,image/png" disabled={busy} onChange={event => {
                const file = event.target.files?.[0]
                if (file) void upload(question.id, file)
                event.target.value = ''
              }} /></label>
          </> : <><p>{question.response || (question.attachment ? t("ඡායාරූපයක් යවා ඇත", "Photo submitted") : t("පිළිතුරක් ලබා දී නැත", "No answer submitted"))}</p>
            {question.feedback && <Notice tone={question.correct === true ? 'success' : 'info'}>{demoText(question.feedback, translateDemo)}</Notice>}</>}
        </fieldset>)}
        {isOpen && <Button className="submit-practice" type="submit" disabled={busy}>{busy ? t("යවමින්…", "Sending…") : t("පිළිතුරු යවන්න", "Submit answers")} <Icon name="right" size={18} /></Button>}
      </form>}
  </>
}

type TutorEntry = { question: string; reply: TutorResult }
export function Tutor({ data }: { data: Workspace }) {
  const { t } = useLanguage()
  const [params] = useSearchParams()
  const [topicId, setTopicId] = useState(params.get('topic') ?? '')
  const [message, setMessage] = useState('')
  const [entries, setEntries] = useState<TutorEntry[]>([])
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const input = useRef<HTMLTextAreaElement>(null)
  async function ask(event: FormEvent) {
    event.preventDefault()
    const question = message.trim()
    if (!question || busy) return
    setBusy(true); setError('')
    try {
      const reply = await api<TutorResult>('/ai/tutor', 'POST', { message: question, topicId: topicId ? Number(topicId) : undefined })
      setEntries(current => [...current, { question, reply }])
      setMessage('')
    } catch (reason) { setError((reason as Error).message) }
    finally { setBusy(false); input.current?.focus() }
  }
  return <>
    <PageTitle title={t("ගණිත සහායක", "Math tutor")} description={t("ගණිත ප්‍රශ්නය සිංහලෙන් අහන්න. අදාළ පාඩමේ මූලාශ්‍රයත් බලන්න පුළුවන්.", "Ask a math question and see the lesson source.")} />
    <section className="panel tutor">
      <div className="tutor-heading"><span className="icon-tile lilac"><Icon name="spark" size={23} /></span>
        <div><h2>{t("AI ගණිත සහායක", "AI math tutor")}</h2><p>{t("ගුරුවරයා අනුමත කළ පාඩම් ඇසුරින්", "Based on teacher-approved lessons")}</p></div></div>
      <div className="chat-log" role="log" aria-live="polite" aria-label={t("ගණිත සංවාදය", "Math conversation")}>
        {!entries.length && <div className="chat-empty"><span className="icon-tile blue"><Icon name="spark" size={28} /></span>
          <h3>{t("අද මොන ගණිත ප්‍රශ්නයද?", "What math question do you have?")}</h3><p>{t("පහළින් ප්‍රශ්නයක් ලියන්න, නැත්නම් උදාහරණයක් තෝරන්න.", "Type a question below or choose an example.")}</p>
          <div className="suggestions">{[t("භාග එකතු කරන්නේ කොහොමද?", "How do I add fractions?"), t("ස්ථානීය අගය කියන්නේ මොකක්ද?", "What is place value?"), t("කෝණයක් මනින්නේ කොහොමද?", "How do I measure an angle?")].map(question =>
            <Button variant="outline" key={question} onClick={() => { setMessage(question); input.current?.focus() }}>{question}</Button>)}</div></div>}
        {entries.map(({ question, reply }, index) => <div className="chat-turn" key={index}>
          <p className="bubble user-bubble">{question}</p>
          <article className="bubble tutor-bubble"><span className="chat-name"><Icon name="spark" size={17} />{t(" ගණිත සහායක", " Math tutor")}</span>
            <p className="preserve">{reply.answer}</p>
            {!!reply.sourceRefs?.length && <ul className="sources" aria-label={t("මූලාශ්‍ර", "Sources")}>{reply.sourceRefs.map((source, idx) => <li key={idx}>
              <Icon name="book" size={16} /> {[source.title || source.textbook, source.edition, source.chapter, source.page ? t(`පිටුව ${source.page}`, `Page ${source.page}`) : ''].filter(Boolean).join(' · ')}
            </li>)}</ul>}
          </article>
        </div>)}
        {busy && <p className="chat-status">{t("අදාළ පාඩම් සොයමින්…", "Looking up lesson material…")}</p>}
      </div>
      <form onSubmit={ask} className="chat-form">
        {error && <Notice>{error}</Notice>}
        <Field label={t("මාතෘකාව", "Topic")}><select value={topicId} onChange={event => setTopicId(event.target.value)}><option value="">{t("සියලු මාතෘකා", "All topics")}</option>
          {data.topics.map(topic => <option key={topic.id} value={topic.id}>{topic.title}</option>)}
        </select></Field>
        <div className="chat-input"><textarea ref={input} rows={2} aria-label={t("ගණිත ප්‍රශ්නය", "Math question")} placeholder={t("ඔයාගේ ගණිත ප්‍රශ්නය ලියන්න…", "Enter your math question…")} value={message} maxLength={500} onChange={event => setMessage(event.target.value)} required />
          <Button type="submit" aria-label={t("ප්‍රශ්නය යවන්න", "Send question")} disabled={busy || !message.trim()}><Icon name="right" size={21} /></Button></div>
      </form>
    </section>
  </>
}

export function LearnerProgress({ data }: { data: Workspace }) {
  const { t } = useLanguage()
  return <>
    <PageTitle title={t("මගේ ප්‍රගතිය", "My progress")} description={t("ඔයාගේ ලකුණු සහ නැවත පුහුණු වීමට අවශ්‍ය පාඩම් බලන්න.", "See your scores and the lessons you can practice again.")} />
    <div className="metric-grid">
      <div className="panel metric"><span className="icon-tile blue"><Icon name="bars" /></span><strong>{Math.round(data.stats.mastery)}%</strong><p>{t("සාමාන්‍ය ලකුණු", "Average score")}</p></div>
      <div className="panel metric"><span className="icon-tile mint"><Icon name="check" /></span><strong>{data.stats.completed}/{data.stats.assigned}</strong><p>{t("අවසන් කළ පුහුණු", "Completed assignments")}</p></div>
      <div className="panel metric"><span className="icon-tile gold"><Icon name="fire" /></span><strong>{data.stats.streak}</strong><p>{t("අඛණ්ඩ පුහුණු දින", "Day streak")}</p></div>
    </div>
    <section className="dash-section"><SectionTitle title={t("මාතෘකා අනුව ප්‍රගතිය", "Progress by topic")} />
      {data.topics.length ? <div className="topic-grid topic-grid-wide">{data.topics.map((topic, index) => <TopicCard topic={topic} index={index} key={topic.id} />)}</div>
        : <Empty title={t("තවම ප්‍රගති වාර්තා නැත", "No progress reports yet")} icon="chart" />}
    </section>
    <section className="dash-section"><StudentTutes topics={data.topics} compact /></section>
  </>
}
