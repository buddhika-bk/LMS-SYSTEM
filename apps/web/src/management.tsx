import { useLanguage } from './language'
import { useState, type FormEvent, type ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { api, GRADES, type AttemptDetail, type Child, type ChildWork, type Role, type Workspace } from './api'
import { lessonName } from './hub/common'
import { Button, dateLabel, Empty, Field, Icon, Notice, PageTitle, Progress, SectionTitle, Status } from './ui'

type Save = (path: string, body?: object, method?: string) => Promise<void>
type ManagementProps = { data: Workspace; refresh: () => Promise<void> }

function ActionPanel({ title, refresh, children }: {
  title: string; refresh: () => Promise<void>; children: (save: Save, busy: boolean) => ReactNode
}) {
  const { t } = useLanguage()
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  async function save(path: string, body?: object, method = 'POST') {
    setBusy(true); setMessage(''); setError('')
    try {
      await api(path, method, body)
      await refresh()
      setMessage(t("වෙනස්කම් සුරැකුණා.", "Changes saved."))
    } catch (reason) { setError((reason as Error).message) }
    finally { setBusy(false) }
  }
  return <section className="panel action-panel"><SectionTitle title={title} />
    {error && <Notice>{error}</Notice>}
    {message && <Notice tone="success">{message}</Notice>}
    {children(save, busy)}
  </section>
}

function formValues(action: (value: FormData) => Promise<void>) {
  return (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    void action(new FormData(event.currentTarget))
  }
}

export function StaffHome({ data }: { data: Workspace }) {
  const { t } = useLanguage()
  const isAdmin = data.user.role === 'admin'
  return <>
    <PageTitle title={t(`ආයුබෝවන්, ${data.user.name.split(' ')[0]}!`, `Hello, ${data.user.name.split(' ')[0]}!`)} description={data.institution.name} />
    <div className="metric-grid">
      {([{ icon: 'school', value: data.classes.length, label: t("පන්ති", "Classes") },
        { icon: 'people', value: isAdmin ? data.users.length : data.students.length, label: isAdmin ? t("ගිණුම්", "Accounts") : t("සිසුන්", "Students") },
        { icon: 'file', value: isAdmin ? data.audit.length : data.stats.reviewCount, label: isAdmin ? t("විගණන සිදුවීම්", "Audit events") : t("සමාලෝචනයට ඇති පිළිතුරු", "Answers awaiting review") }] as const).map(item =>
        <div className="panel metric" key={item.label}><span className="icon-tile blue"><Icon name={item.icon} /></span><strong>{item.value}</strong><p>{item.label}</p></div>)}
    </div>
    <section className="dash-section"><SectionTitle title={isAdmin ? t("ආයතන කළමනාකරණය", "Institution management") : t("ඉගැන්වීම් වැඩබිම", "Teaching workspace")} />
      <div className="tile-links">
        <Link to="/classes" className="item-row"><span className="icon-tile blue"><Icon name="school" /></span><strong>{t("පන්ති කළමනාකරණය", "Manage classes")}</strong><Icon name="right" /></Link>
        {isAdmin ? <>
          <Link to="/users" className="item-row"><span className="icon-tile lilac"><Icon name="people" /></span><strong>{t("ගිණුම් සහ භාරකරුවන්", "Accounts and guardians")}</strong><Icon name="right" /></Link>
          <Link to="/audit" className="item-row"><span className="icon-tile gold"><Icon name="file" /></span><strong>{t("විගණන සටහන්", "Audit log")}</strong><Icon name="right" /></Link>
        </> : <>
          <Link to="/textbooks" className="item-row"><span className="icon-tile gold"><Icon name="book" /></span><strong>{t('පාඩම් ගොනු', 'Lesson files')}</strong><Icon name="right" /></Link>
          <Link to="/assessments" className="item-row"><span className="icon-tile lilac"><Icon name="calculator" /></span><strong>{t("පුහුණු පත්‍ර සකසන්න", "Create assignments")}</strong><Icon name="right" /></Link>
          <Link to="/reviews" className="item-row"><span className="icon-tile mint"><Icon name="check" /></span><strong>{t("පිළිතුරු සමාලෝචනය", "Review answers")}</strong><Icon name="right" /></Link>
        </>}
      </div>
    </section>
  </>
}

export function Classes({ data, refresh }: ManagementProps) {
  const { t } = useLanguage()
  const [memberType, setMemberType] = useState('students')
  return <>
    <PageTitle title={t("පන්ති සහ සිසුන්", "Classes and students")} description={t("පන්ති සාදා සිසුන් ඇතුළත් කරන්න.", "Create classes and enroll students.")} />
    <div className="management-grid">
      <ActionPanel title={t("පන්තියක් සාදන්න", "Create a class")} refresh={refresh}>{(save, busy) =>
        <form className="form-stack" onSubmit={formValues(values => save('/classes', { name: values.get('name'), grade: Number(values.get('grade')) }))}>
          <Field label={t("පන්තියේ නම", "Class name")}><input name="name" required maxLength={100} placeholder={t("9 ශ්‍රේණිය A", "Grade 9 A")} /></Field>
          <Field label={t("ශ්‍රේණිය", "Grade")}><select name="grade" defaultValue={GRADES[0]}>{GRADES.map(item => <option key={item} value={item}>{item}</option>)}</select></Field>
          <Button type="submit" disabled={busy}><Icon name="add" size={18} />{t(" පන්තිය සාදන්න", " Create class")}</Button>
        </form>}</ActionPanel>
      <ActionPanel title={t("පන්තියට එක් කරන්න", "Add to class")} refresh={refresh}>{(save, busy) =>
        <form className="form-stack" onSubmit={formValues(values => save(`/classes/${values.get('classId')}/${memberType}`, { email: values.get('email') }))}>
          <Field label={t("පන්තිය", "Class")}><select name="classId" required><option value="">{t("පන්තිය තෝරන්න", "Choose a class")}</option>
            {data.classes.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}</select></Field>
          {data.user.role === 'admin' && <Field label={t("භූමිකාව", "Role")}><select value={memberType} onChange={event => setMemberType(event.target.value)}>
            <option value="students">{t("සිසුවා", "Student")}</option><option value="teachers">{t("ගුරුවරයා", "Teacher")}</option>
          </select></Field>}
          <Field label={memberType === 'students' ? t("සිසුවාගේ ඊමේල් ලිපිනය", "Student email address") : t("ගුරුවරයාගේ ඊමේල් ලිපිනය", "Teacher email address")}><input name="email" type="email" required /></Field>
          <Button type="submit" disabled={busy || !data.classes.length}>{t("පන්තියට එක් කරන්න", "Add to class")}</Button>
        </form>}</ActionPanel>
    </div>
    <section className="dash-section"><SectionTitle title={t("ලියාපදිංචි පන්ති", "Registered classes")} />
      {data.classes.length ? <div className="row-list">{data.classes.map(item => <div className="item-row" key={item.id}>
        <span className="icon-tile blue"><Icon name="school" /></span>
        <div className="row-copy"><strong>{item.name}</strong><p>{t(`${item.grade} ශ්‍රේණිය`, `Grade ${item.grade}`)}</p></div>
        <span className="grade-pill">{t(`${item.studentCount} සිසුන්`, `${item.studentCount} students`)}</span>
      </div>)}</div> : <Empty title={t("තවම පන්ති නැත", "No classes yet")} icon="school" />}
    </section>
    {!!data.students.length && <StudentDirectory data={data} />}
  </>
}

/** Searchable student list: filter by name or email, and by class. */
function StudentDirectory({ data }: { data: Workspace }) {
  const { t } = useLanguage()
  const [query, setQuery] = useState('')
  const [classId, setClassId] = useState('')
  const needle = query.trim().toLowerCase()
  const students = data.students.filter(student => (!needle || `${student.name} ${student.email}`.toLowerCase().includes(needle))
    && (!classId || student.classIds.includes(Number(classId))))
  const className = (ids: number[]) => ids.map(id => data.classes.find(item => item.id === id)?.name).filter(Boolean).join(', ')
  return <section className="dash-section"><SectionTitle title={t("සිසුන් සහ ප්‍රගතිය", "Students and progress")}>
    <span className="meta">{t(`සිසුන් ${students.length}/${data.students.length}`, `${students.length} of ${data.students.length} students`)}</span></SectionTitle>
    <div className="student-search">
      <label className="search-field"><Icon name="search" size={19} /><input type="search" value={query} onChange={event => setQuery(event.target.value)}
        placeholder={t("සිසුවාගේ නම හෝ ඊමේල් සොයන්න", "Search a student by name or email")} aria-label={t("සිසුවාගේ නම සොයන්න", "Search student name")} autoFocus={false} /></label>
      <select value={classId} onChange={event => setClassId(event.target.value)} aria-label={t("පන්තිය", "Class")}>
        <option value="">{t("සියලු පන්ති", "All classes")}</option>{data.classes.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}
      </select>
    </div>
    {students.length ? <div className="row-list">{students.map(student => <div className="item-row" key={student.id}>
      <span className="avatar-initial" aria-hidden="true">{student.name.slice(0, 1)}</span>
      <div className="row-copy"><strong>{student.name}</strong><p>{student.email}{student.classIds.length ? ` · ${className(student.classIds)}` : ''}</p></div>
      <div className="student-score"><Progress value={student.mastery ?? 0} label={t(`${student.name} ප්‍රගතිය`, `${student.name} progress`)} /><span>{student.mastery === null ? '—' : `${student.mastery}%`}</span></div>
    </div>)}</div> : <Empty icon="people" title={t("ගැළපෙන සිසුන් නැත", "No matching students")}>{t("වෙනත් නමක් උත්සාහ කරන්න.", "Try a different name.")}</Empty>}
  </section>
}

export function QuestionBank({ data, refresh }: ManagementProps) {
  const { t } = useLanguage()
  const [kind, setKind] = useState('choice')
  return <>
    <PageTitle title={t("ප්‍රශ්න බැංකුව", "Question bank")} description={t("ප්‍රශ්න ලියා, පිළිතුරු පරීක්ෂා කර, පුහුණුවට අනුමත කරන්න.", "Write questions, check the answers, and approve them for practice.")} />
    <div className="management-grid">
      <ActionPanel title={t("නව ප්‍රශ්නයක්", "New question")} refresh={refresh}>{(save, busy) =>
        <form className="form-stack" onSubmit={formValues(values => save('/questions', {
          topicId: Number(values.get('topicId')), prompt: values.get('prompt'), type: kind,
          options: kind === 'choice' ? String(values.get('options')).split('\n').map(option => option.trim()).filter(Boolean) : [],
          answer: values.get('answer'), explanation: values.get('explanation'), marks: Number(values.get('marks')),
        }))}>
          <Field label={t("මාතෘකාව", "Topic")}><TopicSelect data={data} /></Field>
          <Field label={t("ප්‍රශ්න වර්ගය", "Question type")}><select value={kind} onChange={event => setKind(event.target.value)}><option value="choice">{t("බහුවරණ", "Multiple choice")}</option><option value="number">{t("සංඛ්‍යාත්මක", "Numeric")}</option><option value="text">{t("කෙටි පිළිතුර", "Short answer")}</option></select></Field>
          <Field label={t("ප්‍රශ්නය", "Question")}><textarea name="prompt" rows={3} required /></Field>
          {kind === 'choice' && <Field label={t("පිළිතුරු විකල්ප · එක් පේළියකට එකක්", "Answer choices, one per line")}><textarea name="options" rows={3} required /></Field>}
          <Field label={t("නිවැරදි පිළිතුර", "Correct answer")}><input name="answer" required /></Field>
          <Field label={t("විසඳුම පැහැදිලි කරන්න", "Explain the solution")}><textarea name="explanation" rows={2} /></Field>
          <Field label={t("ලකුණු", "Score")}><input type="number" min={1} max={50} name="marks" defaultValue={1} required /></Field>
          <Button type="submit" disabled={busy || !data.topics.length}>{t("කෙටුම්පත සුරකින්න", "Save draft")}</Button>
        </form>}</ActionPanel>
      <ActionPanel title={t("සුරැකි ප්‍රශ්න", "Saved questions")} refresh={refresh}>{(save, busy) => data.questions.length ? <div className="entry-list">
        {data.questions.map(question => <article key={question.id}><div className="entry-heading"><h3>{question.prompt}</h3><Status value={question.status} /></div>
          <p>{t("පිළිතුර · ", "Answer · ")}{question.answer} <span>({question.marks}{t(" ලකුණු)", " points)")}</span></p>
          {question.options.length > 0 && <p>{question.options.join(' · ')}</p>}
          {question.status === 'draft' && <Button variant="outline" disabled={busy} onClick={() => save(`/questions/${question.id}/approve`)}>{t("ප්‍රශ්නය අනුමත කරන්න", "Approve question")}</Button>}
        </article>)}
      </div> : <Empty title={t("තවම ප්‍රශ්න නැත", "No questions yet")} icon="calculator" />}</ActionPanel>
    </div>
    <section className="dash-section"><ActionPanel title={t("පාඩමකින් ප්‍රශ්න කෙටුම්පත් හදන්න", "Draft questions from a lesson")} refresh={refresh}>{(save, busy) =>
      <form className="form-stack" onSubmit={formValues(values => save('/questions/draft', { topicId: Number(values.get('topicId')), limit: 3 }))}>
        <Field label={t("මාතෘකාව", "Topic")}><TopicSelect data={data} /></Field>
        <Button type="submit" variant="outline" disabled={busy || !data.topics.length}>{t("කෙටුම්පත් සකසන්න", "Generate drafts")}</Button>
      </form>}</ActionPanel></section>
  </>
}

function TopicSelect({ data, optional = false, selected }: { data: Workspace; optional?: boolean; selected?: number | null }) {
  const { t } = useLanguage()
  return <select name="topicId" defaultValue={selected ?? ''} required={!optional}><option value="">{optional ? t("මාතෘකාවකට සම්බන්ධ නොකරන්න", "Leave unlinked") : t("මාතෘකාව තෝරන්න", "Choose a topic")}</option>
    {data.topics.map(item => <option key={item.id} value={item.id}>{item.title}</option>)}</select>
}

export function Assessments({ data, refresh }: ManagementProps) {
  const { t } = useLanguage()
  const [topic, setTopic] = useState('')
  const approved = data.questions.filter(question => question.status === 'approved' && question.topicId === Number(topic))
  return <>
    <PageTitle title={t("පුහුණු පත්‍ර", "Assignments")} description={t("අනුමත ප්‍රශ්න තෝරා පන්තියකට පුහුණුවක් පළ කරන්න.", "Choose approved questions and publish practice to a class.")}>
      <Link className="button outline" to="/textbooks?tab=worksheets&kind=quiz"><Icon name="file" size={18} /> {t('PDF කෙටි පරීක්ෂණයක් එක් කරන්න', 'Upload a PDF quiz')}</Link>
    </PageTitle>
    <div className="management-grid">
      <ActionPanel title={t("පුහුණු පත්‍රයක් සාදන්න", "Create an assignment")} refresh={refresh}>{(save, busy) =>
        <form className="form-stack" onSubmit={formValues(values => save('/assessments', {
          title: values.get('title'), description: values.get('description'), classId: Number(values.get('classId')),
          topicId: Number(topic), questionIds: values.getAll('questions').map(Number), dueDate: values.get('dueDate') || null,
        }))}>
          <Field label={t("පුහුණුවේ නම", "Assignment name")}><input name="title" required /></Field>
          <Field label={t("උපදෙස්", "Instructions")}><textarea name="description" rows={2} /></Field>
          <Field label={t("පන්තිය", "Class")}><select name="classId" required><option value="">{t("පන්තිය තෝරන්න", "Choose a class")}</option>
            {data.classes.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}</select></Field>
          <Field label={t("මාතෘකාව", "Topic")}><select value={topic} onChange={event => setTopic(event.target.value)} required><option value="">{t("මාතෘකාව තෝරන්න", "Choose a topic")}</option>
            {data.topics.map(item => <option key={item.id} value={item.id}>{item.title}</option>)}</select></Field>
          <Field label={t("අවසන් දිනය", "Due date")}><input type="date" name="dueDate" /></Field>
          <fieldset className="choice-group"><legend>{t("අනුමත ප්‍රශ්න", "Approved questions")}</legend>
            {approved.length ? approved.map(question => <label className="choice" key={question.id}><input type="checkbox" name="questions" value={question.id} /> {question.prompt}</label>)
              : <p>{t("මාතෘකාව තෝරා, අදාළ ප්‍රශ්න අනුමත කරන්න.", "Choose a topic with approved questions.")}</p>}</fieldset>
          <Button type="submit" disabled={busy || !approved.length || !data.classes.length}>{t("කෙටුම්පත සුරකින්න", "Save draft")}</Button>
        </form>}</ActionPanel>
      <ActionPanel title={t("පුහුණු ලැයිස්තුව", "Assignments")} refresh={refresh}>{(save, busy) => data.assignments.length ? <div className="entry-list">
        {data.assignments.map(item => <article key={item.id}><div className="entry-heading"><h3>{item.title}</h3><Status value={item.status} /></div>
          <p>{item.className} · {item.questionCount}{t(" ප්‍රශ්න", " questions")}</p>
          {item.status === 'draft' && <Button variant="outline" disabled={busy} onClick={() => save(`/assessments/${item.id}/publish`)}>{t("පන්තියට පළ කරන්න", "Publish to class")}</Button>}
        </article>)}
      </div> : <Empty title={t("තවම පුහුණු නැත", "No assignments yet")} icon="file" />}</ActionPanel>
    </div>
  </>
}

export function Reviews({ data, refresh }: ManagementProps) {
  const { t } = useLanguage()
  const [selected, setSelected] = useState<AttemptDetail>()
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(false)
  async function open(id: number) {
    setLoading(true); setError(''); setSelected(undefined)
    try { setSelected(await api<AttemptDetail>(`/attempts/${id}`)) }
    catch (reason) { setError((reason as Error).message) }
    finally { setLoading(false) }
  }
  const attempts = data.attempts.filter(attempt => !['in_progress', 'draft', 'started'].includes(attempt.status))
  return <>
    <PageTitle title={t("පිළිතුරු සමාලෝචනය", "Review answers")} description={t("සිසුන්ගේ පිළිතුරු බලලා ලකුණු සහ ප්‍රතිචාර සුරකින්න.", "Review student answers and save scores and feedback.")} />
    {error && <Notice>{error}</Notice>}
    <div className="management-grid">
      <section className="panel action-panel"><SectionTitle title={t("ඉදිරිපත් කළ පිළිතුරු", "Submitted answers")} />
        {attempts.length ? <div className="entry-list">{attempts.map(attempt => <article key={attempt.id}>
          <div className="entry-heading"><h3>{attempt.title}</h3><Status value={attempt.status} /></div><p>{attempt.studentName}</p>
          <Button variant="outline" disabled={loading} onClick={() => open(attempt.id)}>{t("පිළිතුරු බලන්න", "View answers")}</Button>
        </article>)}</div> : <Empty title={t("තවම පිළිතුරු නැත", "No answers yet")} icon="check" />}
      </section>
      {loading && <p role="status">{t("පිළිතුරු පූරණය වෙමින්…", "Loading answers…")}</p>}
      {selected && <ActionPanel key={selected.id} title={selected.title} refresh={refresh}>{(save, busy) =>
        <form className="form-stack" onSubmit={formValues(async values => {
          await save(`/attempts/${selected.id}/review`, { score: Number(values.get('score')), feedback: values.get('feedback') })
          await open(selected.id)
        })}>
          <div className="entry-list">{selected.questions.map(question => <article key={question.id}>
            <h3>{question.prompt}</h3><p>{question.response || t("ලිඛිත පිළිතුරක් නැත", "No written answer")}</p>
            {typeof question.attachment === 'string' && question.attachment.startsWith('/api/') && <a className="text-link" href={question.attachment} target="_blank" rel="noreferrer">{t("ඡායාරූපය බලන්න ", "View photo ")}<Icon name="diagonal" size={16} /></a>}
            {question.attachment === true && <p>{t("ඡායාරූපයක් ලබා දී ඇත.", "A photo was submitted.")}</p>}
          </article>)}</div>
          {selected.status === 'needs_review' ? <>
            <Field label={t(`ලකුණු (උපරිම ${selected.total})`, `Score (maximum ${selected.total})`)}><input name="score" type="number" min={0} max={selected.total} step="0.01" defaultValue={selected.score ?? ''} required /></Field>
            <Field label={t("සිසුවාට ප්‍රතිචාරය", "Feedback for the student")}><textarea name="feedback" rows={3} defaultValue={selected.feedback ?? ''} required /></Field>
            <Button type="submit" disabled={busy}>{t("සමාලෝචනය සුරකින්න", "Save review")}</Button>
          </> : <div><Status value={selected.status} />{selected.score !== null && <p>{t("ලකුණු ", "Score ")}{selected.score} / {selected.total}</p>}
            {selected.feedback && <p>{selected.feedback}</p>}</div>}
        </form>}</ActionPanel>}
    </div>
  </>
}

export function ParentHome({ data }: { data: Workspace }) {
  const { t } = useLanguage()
  return <>
    <PageTitle title={t("දරුවන්ගේ ගණිත ප්‍රගතිය", "Learner math progress")} description={t("පුහුණු ප්‍රශ්න, ටියුට් සහ පැවරුම්: ඔබේ දරුවන්ගේ සියලු වැඩ මෙහි බලන්න.", "Practice, tutes and assignments: see all your children's work here.")} />
    {data.children.length ? <div className="management-grid">{data.children.map(child => <ChildProgress child={child} key={child.id} />)}</div>
      : <Empty title={t("දරුවෙකු සම්බන්ධ කර නැත", "No learners are linked")} icon="people">{t("ඔබේ ආයතන පරිපාලකයා අමතන්න.", "Contact your institution administrator.")}</Empty>}
  </>
}

function WorkCounts({ work }: { work: ChildWork }) {
  const { t } = useLanguage()
  const items: [number | null, string][] = [
    [work.practice, t('පුහුණු ප්‍රශ්න', 'Practice questions')],
    [work.tutes, t('ටියුට් අභ්‍යාස', 'Tute exercises')],
    [work.assignments, t('යැවූ පැවරුම්', 'Assignments handed in')],
    [work.papers || null, t('පුහුණු පත්‍ර', 'Practice papers')],
  ]
  return <dl className="child-work">{items.map(([value, label]) => value !== null && <div key={label}><dt>{label}</dt><dd>{value}</dd></div>)}</dl>
}

function ChildProgress({ child }: { child: Child }) {
  const { t, locale } = useLanguage()
  type Weekly = { mastery: number | null; work: ChildWork; from: string; through: string }
  const [weekly, setWeekly] = useState<Weekly>()
  const started = child.topics.filter(topic => topic.status !== 'not_started')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  async function loadWeekly() {
    setBusy(true); setError('')
    try {
      const report = await api<{ weekly: Weekly }>(`/parent/children/${child.id}/weekly-report`)
      setWeekly(report.weekly)
    } catch (reason) { setError((reason as Error).message) }
    finally { setBusy(false) }
  }
  return <section className="panel action-panel">
    <div className="entry-heading"><h2>{child.name}</h2><span className="grade-pill">{t(`${child.grade} ශ්‍රේණිය`, `Grade ${child.grade}`)}</span></div>
    <div className="child-score"><strong>{child.mastery === null ? '—' : `${child.mastery}%`}</strong><div>{t("සාමාන්‍ය ලකුණු", "Average score")}<br />
      {t(`ආරම්භ කළ පාඩම් ${started.length}/${child.topics.length}`, `${started.length} of ${child.topics.length} lessons started`)}</div></div>
    <WorkCounts work={child.work} />
    <div className="form-actions"><Link className="button primary" to={`/children/${child.id}/work`}><Icon name="file" size={18} /> {t('යැවූ වැඩ බලන්න', 'View submitted work')}</Link>
      <Link className="button outline" to={`/game-report?child=${child.id}`}><Icon name="game" size={18} /> {t('ක්‍රීඩා වාර්තාව', 'Game report')}</Link></div>
    <h3>{t('පාඩම් අනුව', 'Lesson by lesson')}</h3>
    {started.length ? <div className="parent-topics">{started.map(topic => <div key={topic.id}>
      <div><span>{lessonName(topic, locale)}</span><strong>{topic.mastery === null ? t('තවම ලකුණු නැත', 'No score yet') : t(`ලකුණු ${topic.mastery}%`, `Score ${topic.mastery}%`)}</strong></div>
      <Progress value={topic.progress ?? 0} label={lessonName(topic, locale)} />
      <p className="meta">{t(`වැඩ ${topic.progress ?? 0}% ක් නිමයි`, `${topic.progress ?? 0}% of the work done`)}</p></div>)}</div>
      : <p className="meta">{t('තවම පාඩමක් ආරම්භ කර නැත.', 'No lessons started yet.')}</p>}
    <div className="dash-section">
      {error && <Notice>{error}</Notice>}
      {weekly ? <div className="child-week"><h3>{dateLabel(weekly.from, locale)} – {dateLabel(weekly.through, locale)}</h3>
        <p>{t('සතියේ සාමාන්‍ය ලකුණු ', 'Average score this week ')}<strong>{weekly.mastery === null ? '—' : `${weekly.mastery}%`}</strong></p>
        <WorkCounts work={weekly.work} /></div>
        : <Button variant="outline" onClick={loadWeekly} disabled={busy}><Icon name="calendar" size={18} />{t(" සති වාර්තාව බලන්න", " View weekly report")}</Button>}
    </div>
  </section>
}

export function ParentSettings({ data, refresh }: ManagementProps) {
  const { t } = useLanguage()
  return <><PageTitle title={t("දැනුම්දීම් සැකසුම්", "Notification settings")} description={t("ප්‍රගති දැනුම්දීම් සඳහා ඔබේ කැමැත්ත සුරකින්න.", "Choose how you receive progress notifications.")} />
    <ActionPanel title={t("දැනුම්දීම්", "Notifications")} refresh={refresh}>{(save, busy) =>
      <form className="form-stack" onSubmit={formValues(values => save('/preferences', { inApp: values.has('inApp'), email: values.has('email') }, 'PATCH'))}>
        <label className="choice"><input type="checkbox" name="inApp" defaultChecked={data.preferences.inApp} />{t(" යෙදුම තුළ දැනුම්දීම්", " In-app notifications")}</label>
        <label className="choice"><input type="checkbox" name="email" defaultChecked={data.preferences.email} />{t(" ඊමේල් දැනුම්දීම්", " Email notifications")}</label>
        <p className="meta">{t('ඉදිරිපත් නොකළ පැවරුම් සහ සතිපතා සාරාංශය ගැන දැනුම්දීම් ලැබේ.', 'You are told about assignments that were not handed in, and get a weekly summary.')}</p>
        <Button type="submit" disabled={busy}>{t("කැමැත්ත සුරකින්න", "Save preferences")}</Button>
      </form>}</ActionPanel></>
}

export function Users({ data, refresh }: ManagementProps) {
  const { t, locale } = useLanguage()
  const guardians = data.users.filter(user => user.role === 'parent')
  const students = data.users.filter(user => user.role === 'student')
  const [revoking, setRevoking] = useState('')
  return <>
    <PageTitle title={t("ගිණුම් සහ භාරකරුවන්", "Accounts and guardians")} description={t("ආයතනයේ ගිණුම් සාදා, කැමැත්ත ලබාගත් පසු භාරකරුවන් සහ සිසුන් සම්බන්ධ කරන්න.", "Create accounts and link learners to guardians after confirming consent.")} />
    <div className="management-grid">
      <ActionPanel title={t("ගිණුමක් සාදන්න", "Create an account")} refresh={refresh}>{(save, busy) =>
        <form className="form-stack" onSubmit={formValues(values => save('/users', Object.fromEntries(values)))}>
          <Field label={t("නම", "Name")}><input name="name" required /></Field>
          <Field label={t("ඊමේල් ලිපිනය", "Email address")}><input name="email" type="email" required /></Field>
          <Field label={t("භූමිකාව", "Role")}><select name="role"><option value="student">{t("සිසුවා", "Student")}</option><option value="teacher">{t("ගුරුවරයා", "Teacher")}</option><option value="parent">{t("භාරකරු", "Guardian")}</option><option value="admin">{t("පරිපාලක", "Administrator")}</option></select></Field>
          <Field label={t("තාවකාලික මුරපදය", "Temporary password")}><input name="password" type="password" minLength={12} autoComplete="new-password" required /></Field>
          <Button type="submit" disabled={busy}>{t("ගිණුම සාදන්න", "Create account")}</Button>
        </form>}</ActionPanel>
      <ActionPanel title={t("භාරකරු සම්බන්ධ කරන්න", "Link guardian")} refresh={refresh}>{(save, busy) =>
        <form className="form-stack" onSubmit={formValues(values => save('/guardian-links', {
          guardianId: Number(values.get('guardianId')), studentId: Number(values.get('studentId')), consent: values.has('consent'),
        }))}>
          <Field label={t("භාරකරු", "Guardian")}><select name="guardianId" required><option value="">{t("භාරකරු තෝරන්න", "Choose a guardian")}</option>
            {guardians.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}</select></Field>
          <Field label={t("සිසුවා", "Student")}><select name="studentId" required><option value="">{t("සිසුවා තෝරන්න", "Choose a student")}</option>
            {students.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}</select></Field>
          <label className="choice"><input type="checkbox" name="consent" required />{t(" භාරකරුගේ අනන්‍යතාව සහ කැමැත්ත තහවුරු කර ඇත.", " The guardian's identity and consent have been confirmed.")}</label>
          <Button type="submit" disabled={busy || !guardians.length || !students.length}>{t("භාරකරු සම්බන්ධ කරන්න", "Link guardian")}</Button>
        </form>}</ActionPanel>
    </div>
    <section className="dash-section"><ActionPanel title={t("සක්‍රිය භාරකරු සම්බන්ධතා", "Active guardian links")} refresh={refresh}>{(save, busy) =>
      data.guardianLinks.length ? <div className="entry-list">{data.guardianLinks.map(link => {
        const key = `${link.guardianId}/${link.studentId}`
        return <article key={key}>
          <h3>{link.guardianName} · {link.studentName}</h3>
          <p>{t("කැමැත්ත ලබාගත් දිනය ", "Consent recorded on ")}{dateLabel(link.consentedAt, locale)}</p>
          {revoking === key ? <div className="form-actions">
            <Button variant="outline" onClick={() => setRevoking('')}>{t("අවලංගු කරන්න", "Cancel")}</Button>
            <Button onClick={async () => { await save(`/guardian-links/${key}`, undefined, 'DELETE'); setRevoking('') }} disabled={busy}>{t("සම්බන්ධතාව ඉවත් කරන්න", "Remove link")}</Button>
          </div> : <Button variant="text" onClick={() => setRevoking(key)}>{t("සම්බන්ධතාව ඉවත් කිරීම", "Remove link")}</Button>}
        </article>
      })}</div> : <Empty icon="people" title={t("සක්‍රිය භාරකරු සම්බන්ධතා නැත", "No active guardian links")} />
    }</ActionPanel></section>
    <section className="dash-section"><SectionTitle title={t("ආයතනයේ ගිණුම්", "Institution accounts")} />
      <div className="row-list">{data.users.map(user => <div className="item-row" key={user.id}>
        <div className="row-copy"><strong>{user.name}</strong><p>{user.email} · {t(...roleLabels[user.role])}</p></div><Status value={user.status} />
      </div>)}</div>
    </section>
  </>
}

export const roleLabels: Record<Role, readonly [string, string]> = {
  student: ['ශිෂ්‍ය', 'Student'], teacher: ['ගුරු', 'Teacher'],
  parent: ['භාරකරු', 'Guardian'], admin: ['පරිපාලක', 'Administrator'],
}
export function Audit({ data }: { data: Workspace }) {
  const { t, locale } = useLanguage()
  return <><PageTitle title={t("විගණන සටහන්", "Audit log")} description={t("ආයතනයේ සිදු කළ වැදගත් ක්‍රියා බලන්න.", "See important actions taken in your institution.")} />
    {data.audit.length ? <div className="row-list">{data.audit.map(event => <article className="item-row" key={event.id}>
      <span className="icon-tile blue"><Icon name="file" /></span>
      <div className="row-copy"><strong>{event.action}</strong><p>{event.actor} · {event.resource}</p></div><span className="meta">{dateLabel(event.createdAt, locale)}</span>
    </article>)}</div> : <Empty title={t("විගණන සටහන් කිසිවක් නැත", "No audit events yet")} icon="file" />}</>
}
