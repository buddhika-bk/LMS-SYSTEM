import { useEffect, useState, type FormEvent, type ReactNode } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { api, GRADES, type Textbook, type Topic, type Workspace } from './api'
import { named, useLanguage } from './language'
import { StudentLessonTute } from './tutes'
import { VideoManager } from './hub/media'
import { TuteManager } from './hub/teacher'
import { Button, Empty, Field, Icon, Notice, PageTitle, SectionTitle, Status } from './ui'

type TeacherProps = { data: Workspace; refresh: () => Promise<void> }
type TextbookPdf = { id: number; title: string; edition: string; fileUrl: string }
type WorksheetKind = 'tute' | 'quiz' | 'worksheet'
type Worksheet = {
  id: number
  title: string
  titleEn?: string | null
  kind: WorksheetKind
  instructions: string | null
  instructionsEn?: string | null
  exerciseCount: number | null
  completedExercises?: number
  grade: number
  topicId: number
  topicTitle: string
  topicSubtitle: string
  classId: number
  className: string
  fileUrl: string
}
type LessonFiles = { textbooks: TextbookPdf[]; worksheets: Worksheet[] }

function useSave() {
  const { t } = useLanguage()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [saved, setSaved] = useState(false)
  async function run(action: () => Promise<void>) {
    setBusy(true)
    setError('')
    setSaved(false)
    try {
      await action()
      setSaved(true)
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : t('වෙනස්කම් සුරැකිය නොහැකි වුණා.', 'Could not save the changes.'))
    } finally {
      setBusy(false)
    }
  }
  return { busy, run, feedback: <>{error && <Notice>{error}</Notice>}{saved && <Notice tone="success">{t('වෙනස්කම් සුරැකුණා.', 'Changes saved.')}</Notice>}</> }
}

function MaterialPanel({ title, children }: { title: string; children: ReactNode }) {
  return <section className="panel action-panel"><SectionTitle title={title} />{children}</section>
}

function PdfLink({ href, label }: { href: string; label: string }) {
  return <a href={href} target="_blank" rel="noopener noreferrer" className="text-link">
    {label} <Icon name="diagonal" size={16} />
  </a>
}

function TopicOptions({ topics }: { topics: Topic[] }) {
  const { locale } = useLanguage()
  return <>{topics.map(topic => <option key={topic.id} value={topic.id}>{locale === 'en' && topic.subtitle ? topic.subtitle : topic.title}</option>)}</>
}

function TextbookUpload({ data, refresh }: TeacherProps) {
  const { t } = useLanguage()
  const upload = useSave()
  const create = useSave()
  const defaultGrade = data.classes[0]?.grade ?? GRADES[0]
  function uploadBook(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const values = new FormData(form)
    void upload.run(async () => {
      await api('/textbooks', 'POST', values)
      form.reset()
      await refresh()
    })
  }
  function createTopic(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const fields = new FormData(form)
    void create.run(async () => {
      await api('/topics', 'POST', { ...Object.fromEntries(fields), grade: Number(fields.get('grade')) })
      form.reset()
      await refresh()
    })
  }
  return <div className="form-stack">
    <MaterialPanel title={t('පෙළපොතක් උඩුගත කරන්න', 'Upload a textbook')}>
      <form className="form-stack" onSubmit={uploadBook}>
        <Field label={t('පෙළපොතේ නම', 'Textbook title')}><input name="title" required maxLength={180} /></Field>
        <Field label={t('සංස්කරණය', 'Edition')}><input name="edition" required maxLength={100} /></Field>
        <Field label={t('ශ්‍රේණිය', 'Grade')}><select name="grade" defaultValue={defaultGrade}>{GRADES.map(item => <option key={item} value={item}>{item}</option>)}</select></Field>
        <Field label={t('පීඩීඑෆ් භාෂාව', 'PDF language')}><select name="language"><option value="si">සිංහල</option><option value="en">English</option><option value="ta">தமிழ்</option></select></Field>
        <Field label={t('පීඩීඑෆ් ගොනුව (20 මෙගාබයිට් දක්වා)', 'PDF file (up to 20 MB)')}><input name="file" type="file" accept="application/pdf,.pdf" required /></Field>
        <label className="choice"><input name="permission" type="checkbox" value="1" required /> {t('මෙම පෙළපොත බෙදාගැනීමට මට අවසර ඇත.', 'I have permission to share this textbook.')}</label>
        {upload.feedback}
        <Button type="submit" disabled={upload.busy}><Icon name="add" size={18} /> {upload.busy ? t('උඩුගත කරමින්…', 'Uploading…') : t('උඩුගත කරන්න', 'Upload')}</Button>
      </form>
    </MaterialPanel>
    <MaterialPanel title={t('පාඩම් මාතෘකාවක් සාදන්න', 'Create a lesson topic')}>
      <form className="form-stack" onSubmit={createTopic}>
        <Field label={t('මාතෘකාව', 'Topic title')}><input name="title" required maxLength={180} /></Field>
        <Field label={t('ඉංග්‍රීසි මාතෘකාව (අත්‍යවශ්‍ය නොවේ)', 'English title (optional)')}><input name="subtitle" maxLength={180} /></Field>
        <Field label={t('කෙටි යොමුව (ඉංග්‍රීසි අකුරු සහ ඉලක්කම්)', 'Short ID (English letters and numbers)')}><input name="slug" placeholder="fractions" pattern="[a-z0-9]+(-[a-z0-9]+)*" required maxLength={80} /></Field>
        <Field label={t('පරිච්ඡේදය', 'Chapter')}><input name="chapter" required maxLength={180} /></Field>
        <Field label={t('පාඩමේ විස්තරය', 'Lesson description')}><textarea name="description" rows={2} required maxLength={1800} /></Field>
        <Field label={t('ශ්‍රේණිය', 'Grade')}><select name="grade" defaultValue={defaultGrade}>{GRADES.map(item => <option key={item} value={item}>{item}</option>)}</select></Field>
        <Field label={t('පාඩමේ භාෂාව', 'Lesson language')}><select name="language"><option value="si">සිංහල</option><option value="en">English</option></select></Field>
        {create.feedback}
        <Button type="submit" variant="outline" disabled={create.busy}>{t('මාතෘකාව සුරකින්න', 'Save topic')}</Button>
      </form>
    </MaterialPanel>
  </div>
}

function ReviewForm({ textbook, topics, refresh, onClose, onSaved }: {
  textbook: Textbook; topics: Topic[]; refresh: () => Promise<void>; onClose: () => void; onSaved: () => void
}) {
  const { locale, t } = useLanguage()
  const save = useSave()
  const [pages, setPages] = useState(textbook.pages)
  const [pageGroup, setPageGroup] = useState(0)
  const reviewed = textbook.status === 'approved'
  const linkedTopic = topics.find(topic => topic.id === textbook.topicId)
  const lessonLabel = locale === 'en' ? linkedTopic?.subtitle || linkedTopic?.title : linkedTopic?.title
  const eligibleTopics = topics.filter(topic => topic.grade === textbook.grade)
  const lockedLesson = reviewed && textbook.topicId != null
  const pageLimit = 5
  const firstPage = pageGroup * pageLimit
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const fields = new FormData(event.currentTarget)
    const topic = fields.get('topicId')
    void save.run(async () => {
      await api(`/textbooks/${textbook.id}/${reviewed ? 'review' : 'approve'}`, reviewed ? 'PATCH' : 'POST', {
        topicId: topic ? Number(topic) : textbook.topicId ?? null,
        title: fields.get('title'),
        edition: fields.get('edition'),
        revision: textbook.revision,
        pages: pages.map(({ page, text }) => ({ page, text })),
      })
      await refresh()
      onSaved()
    })
  }
  return <form className="form-stack" onSubmit={submit}>
    <Field label={t('පෙළපොතේ නම', 'Textbook title')}><input name="title" defaultValue={textbook.title} required maxLength={180} /></Field>
    <Field label={t('සංස්කරණය', 'Edition')}><input name="edition" defaultValue={textbook.edition} required maxLength={100} /></Field>
    <Field label={t('අදාළ පාඩම', 'Linked lesson')}>
      {lockedLesson
        ? <input readOnly value={lessonLabel ?? '—'} />
        : <select name="topicId" defaultValue={textbook.topicId ?? ''} required>
          <option value="">{t('පාඩමක් තෝරන්න', 'Choose a lesson')}</option>
          <TopicOptions topics={eligibleTopics} />
        </select>}
    </Field>
    {!lockedLesson && !eligibleTopics.length && <Notice tone="info">{t('මෙම ශ්‍රේණියට මුලින් පාඩම් මාතෘකාවක් සාදන්න.', 'Create a lesson topic for this grade first.')}</Notice>}
    {pages.slice(firstPage, firstPage + pageLimit).map(page => <Field key={page.page}
      label={t(`පිටුව ${page.page}${page.needsReview ? ' · පෙළ තහවුරු කරන්න' : ''}`, `Page ${page.page}${page.needsReview ? ' · Verify text' : ''}`)}>
      <textarea value={page.text} rows={4} maxLength={30000} onChange={event => {
        const value = event.target.value
        setPages(current => current.map(item => item.page === page.page ? { ...item, text: value } : item))
      }} />
    </Field>)}
    {pages.length > pageLimit && <div className="entry-heading">
      <Button variant="outline" disabled={pageGroup === 0} onClick={() => setPageGroup(pageGroup - 1)}>{t('පෙර පිටු', 'Previous pages')}</Button>
      <span className="meta">{firstPage + 1}–{Math.min(firstPage + pageLimit, pages.length)} / {pages.length}</span>
      <Button variant="outline" disabled={firstPage + pageLimit >= pages.length} onClick={() => setPageGroup(pageGroup + 1)}>{t('ඊළඟ පිටු', 'Next pages')}</Button>
    </div>}
    {save.feedback}
    <div className="entry-heading">
      <Button variant="outline" onClick={onClose} disabled={save.busy}>{t('අවලංගු කරන්න', 'Cancel')}</Button>
      <Button type="submit" disabled={save.busy || (!lockedLesson && !eligibleTopics.length) || !pages.some(page => page.text.trim())}>
        {save.busy ? t('සුරකිමින්…', 'Saving…') : reviewed ? t('සංශෝධන සුරකින්න', 'Save revisions') : t('අනුමත කරන්න', 'Approve textbook')}
      </Button>
    </div>
  </form>
}

function TextbookEntry({ textbook, data, refresh }: TeacherProps & { textbook: Textbook }) {
  const { t } = useLanguage()
  const [detail, setDetail] = useState<Textbook>()
  const [pending, setPending] = useState(false)
  const [error, setError] = useState('')
  const [reviewSaved, setReviewSaved] = useState(false)
  const retry = useSave()
  async function beginReview() {
    setPending(true)
    setError('')
    setReviewSaved(false)
    try {
      setDetail(await api<Textbook>(`/textbooks/${textbook.id}`))
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : t('පිටු ලබා ගැනීමට නොහැකි වුණා.', 'Could not load the pages.'))
    } finally {
      setPending(false)
    }
  }
  const ready = textbook.canEdit && (textbook.status === 'review' || textbook.status === 'approved')
  return <MaterialPanel title={textbook.title}>
    <div className="entry-heading"><p className="meta">{t(`${textbook.edition} · පිටු ${textbook.pageCount}`, `${textbook.edition} · ${textbook.pageCount} pages`)}</p><Status value={textbook.status} /></div>
    {textbook.hasFile && <PdfLink href={`/api/v1/textbooks/${textbook.id}/file`} label={t('මුල් පීඩීඑෆ් එක බලන්න', 'View original PDF')} />}
    {textbook.status === 'failed' && textbook.canEdit && <>
      {textbook.error && <Notice>{textbook.error}</Notice>}
      {retry.feedback}
      <Button variant="outline" disabled={retry.busy} onClick={() => void retry.run(async () => {
        await api(`/textbooks/${textbook.id}/ingestion`, 'POST')
        await refresh()
      })}>{t('පිටු නැවත සකසන්න', 'Retry extraction')}</Button>
    </>}
    {error && <Notice>{error}</Notice>}
    {reviewSaved && <Notice tone="success">{t('සමාලෝචනය සුරැකුණා.', 'Review saved.')}</Notice>}
    {ready && !detail && <Button variant="outline" disabled={pending} onClick={() => void beginReview()}>
      {pending ? t('පිටු ලබා ගනිමින්…', 'Loading pages…') : textbook.status === 'approved'
        ? t('නැවත පරීක්ෂා කර සංස්කරණය කරන්න', 'Review and edit again')
        : t('පිටු පරීක්ෂා කරන්න', 'Review pages')}
    </Button>}
    {ready && detail && <ReviewForm textbook={detail} topics={data.topics} refresh={refresh}
      onClose={() => setDetail(undefined)} onSaved={() => { setDetail(undefined); setReviewSaved(true) }} />}
  </MaterialPanel>
}

function WorksheetEntry({ worksheet, includeClass = false }: { worksheet: Worksheet; includeClass?: boolean }) {
  const { locale, t } = useLanguage()
  const labels: Record<WorksheetKind, string> = {
    tute: t('ටියුට්', 'Tute'),
    quiz: t('කෙටි පරීක්ෂණය', 'Quiz'),
    worksheet: t('ප්‍රශ්න පත්‍රය', 'Question paper'),
  }
  const topic = locale === 'en' ? worksheet.topicSubtitle || worksheet.topicTitle : worksheet.topicTitle
  const grade = t(`${worksheet.grade} ශ්‍රේණිය`, `Grade ${worksheet.grade}`)
  return <article>
    <div className="entry-heading"><h3>{named(locale, worksheet.title, worksheet.titleEn)}</h3><span className="grade-pill">{labels[worksheet.kind]}</span></div>
    {includeClass && <p>{grade} · {worksheet.className} · {topic}</p>}
    {worksheet.kind === 'tute' && <p>{t(`අභ්‍යාස ${worksheet.exerciseCount}`, `${worksheet.exerciseCount} exercises`)}</p>}
    {worksheet.instructions && <p className="preserve">{named(locale, worksheet.instructions, worksheet.instructionsEn)}</p>}
    <div className="form-actions">
      <PdfLink href={worksheet.fileUrl} label={t('පීඩීඑෆ් එක බලන්න', 'View PDF')} />
      {includeClass && worksheet.kind === 'tute' && <Link className="button outline" to={`/tutes/${worksheet.id}/class-progress`}>
        {t('පන්තියේ ප්‍රගතිය බලන්න', 'View class progress')} <Icon name="right" size={16} />
      </Link>}
    </div>
  </article>
}

function TeacherWorksheets({ data, initialKind }: { data: Workspace; initialKind: WorksheetKind }) {
  const { t } = useLanguage()
  const save = useSave()
  const [kind, setKind] = useState(initialKind)
  const [gradeFilter, setGrade] = useState('')
  const [classId, setClassId] = useState('')
  const [topicId, setTopicId] = useState('')
  const [query, setQuery] = useState(0)
  const [worksheets, setWorksheets] = useState<Worksheet[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const grades = [...new Set(data.classes.map(item => item.grade))].sort((a, b) => a - b)
  const grade = gradeFilter || (grades.length === 1 ? String(grades[0]) : '')
  const classes = data.classes.filter(item => item.grade === Number(grade))
  const topics = classId ? data.topics.filter(topic => topic.grade === Number(grade)) : []
  function selectClass(value: string) {
    setClassId(value)
    setTopicId('')
  }
  useEffect(() => {
    let live = true
    setLoading(true)
    setError('')
    api<{ worksheets: Worksheet[] }>('/lesson-worksheets').then(result => {
      if (live) setWorksheets(result.worksheets)
    }).catch(reason => { if (live) setError(reason.message) })
      .finally(() => { if (live) setLoading(false) })
    return () => { live = false }
  }, [query])
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const values = new FormData(form)
    void save.run(async () => {
      const item = await api<Worksheet>('/lesson-worksheets', 'POST', values)
      setWorksheets(current => [item, ...current])
      setQuery(current => current + 1)
      form.reset()
    })
  }
  return <div className="management-grid">
    <MaterialPanel title={t('පාඩමකට පීඩීඑෆ් සම්පතක් පළ කරන්න', 'Publish a lesson PDF')}>
      <form className="form-stack" onSubmit={submit}>
        <Field label={t('සම්පත් වර්ගය', 'Resource type')}><select name="kind" value={kind} onChange={event => setKind(event.target.value as WorksheetKind)}>
          <option value="tute">{t('ටියුට්', 'Tute')}</option>
          <option value="quiz">{t('කෙටි පරීක්ෂණය', 'Quiz')}</option>
          <option value="worksheet">{t('ප්‍රශ්න පත්‍රය', 'Question paper')}</option>
        </select></Field>
        {!grades.length && <Notice tone="info">{t('පීඩීඑෆ් එකක් පළ කිරීමට පන්තියක් අවශ්‍යයි.', 'Create a class before publishing a PDF.')}</Notice>}
        <Field label={t('ශ්‍රේණිය', 'Grade')}><select value={grade} onChange={event => {
          setGrade(event.target.value)
          selectClass('')
        }} disabled={!grades.length} required>
          <option value="" disabled>{t('ශ්‍රේණිය තෝරන්න', 'Choose a grade')}</option>
          {grades.map(item => <option value={item} key={item}>{t(`${item} ශ්‍රේණිය`, `Grade ${item}`)}</option>)}
        </select></Field>
        <Field label={t('පන්තිය', 'Class')}><select name="classId" value={classId} onChange={event => selectClass(event.target.value)} disabled={!classes.length} required>
          <option value="">{t('පන්තිය තෝරන්න', 'Choose a class')}</option>
          {classes.map(item => <option value={item.id} key={item.id}>{item.name}</option>)}
        </select></Field>
        <Field label={t('පාඩම', 'Lesson')}><select name="topicId" disabled={!topics.length} value={topicId} onChange={event => setTopicId(event.target.value)} required>
          <option value="">{t('පාඩම තෝරන්න', 'Choose a lesson')}</option><TopicOptions topics={topics} />
        </select></Field>
        {classId && !topics.length && <Notice tone="info">{t('මෙම පන්තියේ ශ්‍රේණියට මුලින් පාඩම් මාතෘකාවක් සාදන්න.', 'Create a lesson topic for this grade first.')}</Notice>}
        <Field label={t('නම', 'Title')}><input name="title" maxLength={180} required /></Field>
        {kind === 'tute' && <div>
          <Field label={t('අභ්‍යාස ගණන', 'Number of exercises')}><input name="exerciseCount" type="number" min={1} max={50} step={1}
            aria-describedby="tute-exercise-count-help" required /></Field>
          <p className="meta" id="tute-exercise-count-help">{t(
            'පීඩීඑෆ් එකේ අභ්‍යාස 1 සිට අංක කරන්න. සිසුවා යවන අභ්‍යාස අනුව ප්‍රගතිය ගණනය වේ.',
            'Number the exercises in the PDF starting at 1. Progress is based on the exercises each student submits.',
          )}</p>
        </div>}
        <Field label={t('උපදෙස් (අත්‍යවශ්‍ය නොවේ)', 'Instructions (optional)')}><textarea name="instructions" maxLength={1500} rows={2} /></Field>
        <Field label={t('පීඩීඑෆ් ගොනුව (20 මෙගාබයිට් දක්වා)', 'PDF file (up to 20 MB)')}><input name="file" type="file" accept="application/pdf,.pdf" required /></Field>
        {save.feedback}
        <Button type="submit" disabled={save.busy || !topicId}><Icon name="add" size={18} /> {save.busy ? t('උඩුගත කරමින්…', 'Uploading…') : t('පන්තියට පළ කරන්න', 'Publish to class')}</Button>
      </form>
    </MaterialPanel>
    <MaterialPanel title={t('පළ කළ පාඩම් පීඩීඑෆ්', 'Published lesson PDFs')}>
      {error && <><Notice>{error}</Notice><Button variant="outline" onClick={() => setQuery(current => current + 1)}>{t('නැවත උත්සාහ කරන්න', 'Try again')}</Button></>}
      {loading && <p role="status" className="meta">{t('පත්‍ර ලබා ගනිමින්…', 'Loading published PDFs…')}</p>}
      {worksheets.length > 0 && <div className="entry-list">{worksheets.map(item => <WorksheetEntry worksheet={item} key={item.id} includeClass />)}</div>}
      {!loading && !error && !worksheets.length && <Empty title={t('තවම පාඩම් පීඩීඑෆ් පළ කර නැහැ', 'No lesson PDFs published yet')} icon="file" />}
    </MaterialPanel>
  </div>
}

export function TeacherLessonFiles({ data, refresh }: TeacherProps) {
  const { t } = useLanguage()
  const [params] = useSearchParams()
  const textbooksTab = params.get('tab') === 'textbooks'
  const videosTab = params.get('tab') === 'videos'
  const requestedKind = params.get('kind')
  const initialKind = requestedKind === 'quiz' || requestedKind === 'worksheet' ? requestedKind : 'tute'
  const processing = data.textbooks.some(book => book.status === 'queued' || book.status === 'processing')
  useEffect(() => {
    if (!processing) return
    const timer = window.setInterval(() => void refresh(), 6000)
    return () => window.clearInterval(timer)
  }, [processing, refresh])
  return <>
    <PageTitle title={t('පාඩම් ගොනු', 'Lesson files')}
      description={t('සිසුන්ට ටියුට්, වීඩියෝ සහ පෙළපොත් එක් කරන්න: ශ්‍රේණිය → පාඩම → ගොනුව හෝ සබැඳිය.', 'Add tutes, videos and textbooks for your students: grade → lesson → file or link.')} />
    <nav className="entry-heading" aria-label={t('සම්පත් වර්ග', 'Material types')}>
      <Link className={`button ${textbooksTab || videosTab ? 'outline' : 'primary'}`} to="/textbooks" aria-current={textbooksTab || videosTab ? undefined : 'page'}>
        <Icon name="file" size={18} /> {t('ටියුට් සහ පීඩීඑෆ්', 'Tutes & PDFs')}
      </Link>
      <Link className={`button ${videosTab ? 'primary' : 'outline'}`} to="/textbooks?tab=videos" aria-current={videosTab ? 'page' : undefined}>
        <Icon name="video" size={18} /> {t('වීඩියෝ', 'Videos')}
      </Link>
      <Link className={`button ${textbooksTab ? 'primary' : 'outline'}`} to="/textbooks?tab=textbooks" aria-current={textbooksTab ? 'page' : undefined}>
        <Icon name="book" size={18} /> {t('පෙළපොත්', 'Textbooks')}
      </Link>
    </nav>
    {videosTab ? <VideoManager data={data} /> : !textbooksTab ? <TuteManager data={data} refresh={refresh} /> : <div className="management-grid">
      <TextbookUpload data={data} refresh={refresh} />
      <div className="form-stack">{data.textbooks.length
        ? data.textbooks.map(book => <TextbookEntry textbook={book} data={data} refresh={refresh} key={book.id} />)
        : <Empty title={t('තවම පෙළපොත් නැහැ', 'No textbooks yet')} />}</div>
    </div>}
  </>
}

export function StudentLessonFiles({ topicId }: { topicId: number }) {
  const { t } = useLanguage()
  const [files, setFiles] = useState<LessonFiles>()
  const [error, setError] = useState('')
  const [query, setQuery] = useState(0)
  useEffect(() => {
    let live = true
    setFiles(undefined)
    setError('')
    api<LessonFiles>(`/topics/${topicId}/files`)
      .then(result => { if (live) setFiles(result) })
      .catch(reason => { if (live) setError(reason.message) })
    return () => { live = false }
  }, [topicId, query])
  return <section className="panel action-panel dash-section">
    <SectionTitle title={t('පාඩමේ පෙළපොත්, ටියුට් සහ කෙටි පරීක්ෂණ', 'Textbooks, tutes and quizzes')} />
    {error && <><Notice>{error}</Notice><Button variant="outline" onClick={() => setQuery(current => current + 1)}>{t('නැවත උත්සාහ කරන්න', 'Try again')}</Button></>}
    {!files && !error && <p role="status" className="meta">{t('ගොනු ලබා ගනිමින්…', 'Loading lesson files…')}</p>}
    {files && <div className="entry-list">
      {files.textbooks.map(book => <article key={`book-${book.id}`}>
        <div className="entry-heading"><h3>{book.title}</h3><span className="grade-pill">{t('පෙළපොත', 'Textbook')}</span></div>
        <p>{book.edition}</p>
        <PdfLink href={book.fileUrl} label={t('පීඩීඑෆ් එක බලන්න', 'View PDF')} />
      </article>)}
      {files.worksheets.map(item => item.kind === 'tute'
        ? <StudentLessonTute item={item} key={`worksheet-${item.id}`} />
        : <WorksheetEntry worksheet={item} key={`worksheet-${item.id}`} />)}
      {!files.textbooks.length && !files.worksheets.length && <p className="meta">{t('මේ පාඩමට තවම පීඩීඑෆ් ගොනු එක් කර නැහැ.', 'No PDFs have been shared for this lesson yet.')}</p>}
    </div>}
  </section>
}
