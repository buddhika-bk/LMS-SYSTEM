import { useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { api, type Workspace } from '../api'
import { classLabel, named, useLanguage, type Locale } from '../language'
import { Button, dateLabel, Empty, Field, Icon, PageTitle, SectionTitle, timeLabel } from '../ui'
import { GradeLessonPicker, Loading, LoadError, PdfLink, Pill, lessonName, teacherGrades, useAction, useLoad } from './common'

/* ====================================================================== lesson videos */

type Video = {
  id: number; grade: number; topicId: number; topicTitle: string; topicTitleEn: string | null; title: string; description: string | null
  youtubeId: string | null; fileUrl: string | null; createdAt: string
}
type Videos = { videos: Video[]; maxMegabytes: number }

function VideoPlayer({ video }: { video: Video }) {
  return <div className="video-frame">{video.youtubeId
    ? <iframe src={`https://www.youtube-nocookie.com/embed/${video.youtubeId}?rel=0`} title={video.title} loading="lazy" allowFullScreen
      allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" referrerPolicy="strict-origin-when-cross-origin" />
    : <video src={video.fileUrl ?? undefined} controls preload="metadata" playsInline controlsList="nodownload" aria-label={video.title} />}</div>
}

export function LessonVideos({ topicId }: { topicId: number }) {
  const { t } = useLanguage()
  const list = useLoad<Videos>(`/lesson-videos?topicId=${topicId}`)
  if (list.error) return <LoadError error={list.error} retry={list.reload} />
  if (!list.data) return <Loading />
  return <section className="panel hub-card">
    {list.data.videos.length ? <div className="video-grid">{list.data.videos.map(video => <article key={video.id}>
      <VideoPlayer video={video} /><h3>{video.title}</h3>{video.description && <p className="preserve">{video.description}</p>}</article>)}</div>
      : <Empty icon="video" title={t('මෙම පාඩමට තවම වීඩියෝ නැත', 'No videos for this lesson yet')} />}
  </section>
}

export function VideoManager({ data }: { data: Workspace }) {
  const { t, locale } = useLanguage()
  const list = useLoad<Videos>('/lesson-videos')
  const grades = teacherGrades(data)
  const [grade, setGrade] = useState<number | ''>(grades[0] ?? '')
  const [topic, setTopic] = useState<number | ''>('')
  const [source, setSource] = useState<'youtube' | 'file'>('youtube')
  const [open, setOpen] = useState<number>()
  const action = useAction()
  const limit = list.data?.maxMegabytes
  function publish(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const values = new FormData(form)
    values.set('grade', String(grade))
    values.set('topicId', String(topic))
    void action.run(async () => {
      const file = values.get('file')
      if (file instanceof File && limit && file.size > limit * 1024 * 1024) {
        throw new Error(t(`වීඩියෝව මෙගාබයිට් ${limit}ට වඩා විශාලයි. එය යූටියුබ් වෙත දමා සබැඳිය යොදන්න.`, `The video is larger than ${limit} MB. Put it on YouTube and paste the link instead.`))
      }
      await api('/lesson-videos', 'POST', values)
      form.reset()
      list.reload()
    }, t('වීඩියෝව පළ කළා. සිසුන්ට දැනුම් දුන්නා.', 'Video published. Students were notified.'))
  }
  function remove(video: Video) {
    if (!window.confirm(t(`"${video.title}" වීඩියෝව මකන්නද? මෙය ආපසු හැරවිය නොහැක.`, `Delete the video "${video.title}"? This cannot be undone.`))) return
    void action.run(async () => { await api(`/lesson-videos/${video.id}`, 'DELETE'); list.reload() }, t('වීඩියෝව මකා දැමුවා.', 'Video deleted.'))
  }
  return <div className="hub-stack">
    <section className="panel hub-card">
      <SectionTitle title={t('පාඩම් වීඩියෝවක් එක් කරන්න', 'Add a lesson video')} />
      <form className="hub-form" onSubmit={publish}>
        <GradeLessonPicker data={data} grade={grade} topicId={topic} onGrade={setGrade} onTopic={setTopic} steps />
        <Field label={t('වීඩියෝවේ නම', 'Video title')}><input name="title" required maxLength={180} /></Field>
        <Field label={t('වීඩියෝ වර්ගය', 'Video type')}><select value={source} onChange={event => setSource(event.target.value as typeof source)}>
          <option value="youtube">{t('යූටියුබ් සබැඳියක්', 'YouTube link')}</option><option value="file">{t('පරිගණකයෙන් උඩුගත කරන්න', 'Upload from this device')}</option></select></Field>
        {source === 'youtube'
          ? <Field key="youtube" label={t('යූටියුබ් සබැඳිය', 'YouTube link')}><input name="youtubeUrl" type="url" required maxLength={500} placeholder="https://www.youtube.com/watch?v=…" /></Field>
          : <Field key="file" label={t(`වීඩියෝ ගොනුව (MP4 හෝ WebM${limit ? `, මෙගාබයිට් ${limit} දක්වා` : ''})`, `Video file (MP4 or WebM${limit ? `, up to ${limit} MB` : ''})`)}>
            <input className="file-drop" name="file" type="file" accept="video/mp4,video/webm,.mp4,.m4v,.webm" required /></Field>}
        <Field label={t('විස්තරය (අත්‍යවශ්‍ය නොවේ)', 'Description (optional)')}><textarea name="description" rows={2} maxLength={1500} /></Field>
        {action.feedback}
        <div className="form-actions"><Button type="submit" disabled={action.busy || topic === ''}><Icon name="add" size={18} /> {action.busy ? t('සුරකිමින්…', 'Saving…') : t('වීඩියෝව පළ කරන්න', 'Publish video')}</Button></div>
      </form>
    </section>
    <section className="panel hub-card">
      <SectionTitle title={t('පළ කළ වීඩියෝ', 'Published videos')} />
      {list.error && <LoadError error={list.error} retry={list.reload} />}
      {!list.data ? !list.error && <Loading /> : list.data.videos.length ? <div className="hub-stack">{list.data.videos.map(video => <article className="media-row" key={video.id}>
        <div className="entry-heading"><div><h3>{video.title}</h3>
          <p className="meta">{t(`${video.grade} ශ්‍රේණිය`, `Grade ${video.grade}`)} · {named(locale, video.topicTitle, video.topicTitleEn)} · {dateLabel(video.createdAt, locale)}</p></div>
          <Pill tone={video.youtubeId ? 'red' : 'blue'}>{video.youtubeId ? t('යූටියුබ්', 'YouTube') : t('ගොනුව', 'File')}</Pill></div>
        <div className="form-actions"><Button variant="outline" onClick={() => setOpen(open === video.id ? undefined : video.id)}>{open === video.id ? t('වසන්න', 'Close') : t('බලන්න', 'Watch')}</Button>
          <Button variant="outline" disabled={action.busy} onClick={() => remove(video)}>{t('මකන්න', 'Delete')}</Button></div>
        {open === video.id && <VideoPlayer video={video} />}
      </article>)}</div> : <Empty icon="video" title={t('තවම වීඩියෝ නැත', 'No videos yet')} />}
    </section>
  </div>
}

/* ====================================================================== online classes */

type OnlineClass = {
  id: number; grade: number; className: string | null; topicId: number | null; topicTitle: string | null; topicTitleEn: string | null
  title: string; note: string | null; url: string; minutes: number; startsAt: string; endsAt: string; status: 'live' | 'upcoming' | 'ended'
}

function ClassCard({ item, onDelete, locale }: { item: OnlineClass; onDelete?: () => void; locale: Locale }) {
  const { t } = useLanguage()
  return <article className={`media-row ${item.status}`}>
    <div className="entry-heading"><div><h3>{item.title}</h3>
      <p className="meta"><Icon name="calendar" size={15} /> {dateLabel(item.startsAt, locale)} · {timeLabel(item.startsAt, locale)} – {timeLabel(item.endsAt, locale)}</p>
      <p className="meta">{item.className ? classLabel(locale, item.className) : t(`${item.grade} ශ්‍රේණියේ සියලු පන්ති`, `Every Grade ${item.grade} class`)}
        {item.topicTitle && <> · {named(locale, item.topicTitle, item.topicTitleEn)}</>}</p></div>
      {item.status === 'live' ? <Pill tone="green">{t('දැන් සම්බන්ධ විය හැක', 'Open now')}</Pill> : item.status === 'upcoming' ? <Pill tone="blue">{t('ඉදිරියට', 'Upcoming')}</Pill>
        : <Pill>{t('අවසන්', 'Ended')}</Pill>}</div>
    {item.note && <p className="preserve">{item.note}</p>}
    <div className="form-actions">
      {item.status !== 'ended' && <a className={`button ${item.status === 'live' ? 'primary' : 'outline'}`} href={item.url} target="_blank" rel="noopener noreferrer">
        <Icon name="video" size={18} /> {t('පන්තියට සම්බන්ධ වන්න', 'Join the class')}</a>}
      {onDelete && <Button variant="outline" onClick={onDelete}>{t('මකන්න', 'Delete')}</Button>}</div>
  </article>
}

/** Home page: the next online classes, shown only when there is one. */
export function NextOnlineClasses() {
  const { t, locale } = useLanguage()
  const list = useLoad<{ classes: OnlineClass[] }>('/online-classes')
  if (!list.data?.classes.length) return null
  return <section className="dash-section">
    <SectionTitle title={t('මාර්ගගත පන්ති', 'Online classes')}><Link className="text-link" to="/online-classes">{t('සියල්ල බලන්න ', 'View all ')}<Icon name="right" size={17} /></Link></SectionTitle>
    <div className="hub-stack">{list.data.classes.slice(0, 2).map(item => <ClassCard key={item.id} item={item} locale={locale} />)}</div>
  </section>
}

export function OnlineClassesStudent() {
  const { t, locale } = useLanguage()
  const list = useLoad<{ classes: OnlineClass[] }>('/online-classes')
  return <>
    <PageTitle title={t('මාර්ගගත පන්ති', 'Online classes')} description={t('ඔබේ පන්තියේ ඉදිරි පන්ති සහ සම්බන්ධ වීමේ සබැඳි.', 'Your class’s coming online lessons and the links to join.')} />
    {list.error && <LoadError error={list.error} retry={list.reload} />}
    {!list.data ? !list.error && <Loading /> : <section className="panel hub-card">{list.data.classes.length
      ? <div className="hub-stack">{list.data.classes.map(item => <ClassCard key={item.id} item={item} locale={locale} />)}</div>
      : <Empty icon="video" title={t('ඉදිරි පන්ති නැත', 'No online classes coming up')}>{t('ගුරුවරයා පන්තියක් එක් කළ විට එය මෙහි පෙන්වයි.', 'Classes appear here when your teacher adds one.')}</Empty>}</section>}
  </>
}

export function OnlineClassesTeacher({ data }: { data: Workspace }) {
  const { t, locale } = useLanguage()
  const list = useLoad<{ classes: OnlineClass[] }>('/online-classes')
  const [grade, setGrade] = useState<number | ''>(teacherGrades(data)[0] ?? '')
  const [topic, setTopic] = useState<number | ''>('')
  const action = useAction()
  const items = list.data?.classes ?? []
  const past = items.filter(item => item.status === 'ended').reverse()
  function create(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const values = new FormData(form)
    void action.run(async () => {
      await api('/online-classes', 'POST', {
        grade, topicId: topic || null, classId: Number(values.get('classId')) || null, title: values.get('title'), url: values.get('url'),
        note: values.get('note') || null, startsAt: String(values.get('startsAt')).slice(0, 16), minutes: Number(values.get('minutes')),
      })
      form.reset()
      setTopic('')
      list.reload()
    }, t('පන්තිය එක් කළා. සිසුන්ට දැනුම් දුන්නා.', 'Class added. Students were notified.'))
  }
  function remove(item: OnlineClass) {
    if (!window.confirm(t(`"${item.title}" පන්තිය මකන්නද?`, `Delete the class "${item.title}"?`))) return
    void action.run(async () => { await api(`/online-classes/${item.id}`, 'DELETE'); list.reload() }, t('පන්තිය මකා දැමුවා.', 'Class deleted.'))
  }
  return <>
    <PageTitle title={t('මාර්ගගත පන්ති', 'Online classes')} description={t('සූම් හෝ ගූගල් මීට් සබැඳියක් එක් කරන්න. එය අදාළ සිසුන්ට පමණක් පෙන්වයි.', 'Add a Zoom or Google Meet link. Only the students it is for can see it.')} />
    <div className="hub-stack">
      <section className="panel hub-card">
        <SectionTitle title={t('පන්තියක් එක් කරන්න', 'Add a class')} />
        <form className="hub-form" onSubmit={create}>
          <Field label={t('ශ්‍රේණිය', 'Grade')}><select value={grade} required onChange={event => { setGrade(Number(event.target.value)); setTopic('') }}>
            {teacherGrades(data).map(item => <option key={item} value={item}>{t(`${item} ශ්‍රේණිය`, `Grade ${item}`)}</option>)}</select></Field>
          <Field label={t('පන්තිය', 'Class')}><select name="classId" key={grade}><option value="">{t('ශ්‍රේණියේ සියලු පන්ති', 'Every class of the grade')}</option>
            {data.classes.filter(item => item.grade === grade).map(item => <option key={item.id} value={item.id}>{classLabel(locale, item.name)}</option>)}</select></Field>
          <Field label={t('පාඩම (අත්‍යවශ්‍ය නොවේ)', 'Lesson (optional)')}><select value={topic} onChange={event => setTopic(event.target.value ? Number(event.target.value) : '')}>
            <option value="">{t('පාඩමක් නැත', 'No lesson')}</option>{data.topics.filter(item => item.grade === grade).map(item => <option key={item.id} value={item.id}>{lessonName(item, locale)}</option>)}</select></Field>
          <Field label={t('මාතෘකාව', 'Title')}><input name="title" required maxLength={180} /></Field>
          <Field label={t('පන්තියේ සබැඳිය', 'Class link')}><input name="url" type="url" required maxLength={500} pattern="https://.*" placeholder="https://" /></Field>
          <Field label={t('ආරම්භක දිනය සහ වේලාව', 'Start date and time')}><input name="startsAt" type="datetime-local" required /></Field>
          <Field label={t('කාලය (මිනිත්තු)', 'Length (minutes)')}><input name="minutes" type="number" min={10} max={600} defaultValue={60} required /></Field>
          <Field label={t('සටහන (අත්‍යවශ්‍ය නොවේ)', 'Note (optional)')}><textarea name="note" rows={2} maxLength={1500} /></Field>
          {action.feedback}
          <div className="form-actions"><Button type="submit" disabled={action.busy || grade === ''}><Icon name="add" size={18} /> {t('පන්තිය එක් කරන්න', 'Add class')}</Button></div>
        </form>
      </section>
      <section className="panel hub-card">
        <SectionTitle title={t('ඉදිරි පන්ති', 'Coming classes')} />
        {list.error && <LoadError error={list.error} retry={list.reload} />}
        {!list.data ? !list.error && <Loading /> : items.length > past.length
          ? <div className="hub-stack">{items.filter(item => item.status !== 'ended').map(item => <ClassCard key={item.id} item={item} locale={locale} onDelete={() => remove(item)} />)}</div>
          : <Empty icon="video" title={t('ඉදිරි පන්ති නැත', 'No online classes coming up')} />}
      </section>
      {past.length > 0 && <section className="panel hub-card"><SectionTitle title={t('අවසන් වූ පන්ති', 'Past classes')} />
        <div className="hub-stack">{past.map(item => <ClassCard key={item.id} item={item} locale={locale} onDelete={() => remove(item)} />)}</div></section>}
    </div>
  </>
}

/* ====================================================================== students' files by class */

type StudentFile = {
  key: string; kind: 'assignment' | 'tute'; studentId: number; studentName: string; groupId: string; title: string; titleEn: string | null; exercise: number | null
  topicTitle: string; topicTitleEn: string | null; chapterNumber: number | null; fileName: string; isPdf: boolean; submittedAt: string; late: boolean; reviewed: boolean | null; fileUrl: string
}

export function StudentFiles({ data }: { data: Workspace }) {
  const { t, locale } = useLanguage()
  const [classId, setClassId] = useState(data.classes[0]?.id)
  const [groupBy, setGroupBy] = useState<'work' | 'student'>('work')
  const [kind, setKind] = useState<'all' | StudentFile['kind']>('all')
  const [pdfOnly, setPdfOnly] = useState(false)
  const [search, setSearch] = useState('')
  const list = useLoad<{ class: { id: number }; files: StudentFile[] }>(classId ? `/classes/${classId}/student-files` : null)
  const current = list.data?.class.id === classId ? list.data : undefined // not the previous class's files while loading
  const files = (current?.files ?? []).filter(file => (kind === 'all' || file.kind === kind) && (!pdfOnly || file.isPdf)
    && `${file.studentName} ${file.title} ${file.titleEn ?? ''} ${file.fileName}`.toLowerCase().includes(search.trim().toLowerCase()))
  const groups = new Map<string, StudentFile[]>()
  for (const file of files) {
    const key = groupBy === 'work' ? file.groupId : String(file.studentId)
    groups.set(key, [...(groups.get(key) ?? []), file])
  }
  const work = (file: StudentFile) => `${named(locale, file.title, file.titleEn)}${file.exercise ? t(` · අභ්‍යාසය ${file.exercise}`, ` · Exercise ${file.exercise}`) : ''}`
  return <>
    <PageTitle title={t('සිසුන්ගේ ලේඛන', 'Student documents')} description={t('සිසුන් උඩුගත කළ පැවරුම් සහ ටියුට් ගොනු, පන්තිය අනුව.', 'Assignment and tute files students uploaded, class by class.')} />
    <div className="class-folders" role="group" aria-label={t('පන්තිය', 'Class')}>{[...data.classes].sort((a, b) => a.grade - b.grade).map(item =>
      <button type="button" key={item.id} aria-pressed={item.id === classId} className={item.id === classId ? 'active' : ''} onClick={() => setClassId(item.id)}>
        <Icon name="school" size={20} /><span><strong>{classLabel(locale, item.name)}</strong><small>{t(`සිසුන් ${item.studentCount}`, `${item.studentCount} student(s)`)}</small></span></button>)}</div>
    <section className="panel hub-card">
      <div className="hub-filters">
        <Field label={t('පෙළගැස්ම', 'Group by')}><select value={groupBy} onChange={event => setGroupBy(event.target.value as typeof groupBy)}>
          <option value="work">{t('පැවරුම / ටියුට් එක', 'Assignment or tute')}</option><option value="student">{t('සිසුවා', 'Student')}</option></select></Field>
        <Field label={t('වර්ගය', 'Type')}><select value={kind} onChange={event => setKind(event.target.value as typeof kind)}>
          <option value="all">{t('සියල්ල', 'All')}</option><option value="assignment">{t('පැවරුම්', 'Assignments')}</option><option value="tute">{t('ටියුට්', 'Tutes')}</option></select></Field>
        <label className="choice"><input type="checkbox" checked={pdfOnly} onChange={event => setPdfOnly(event.target.checked)} /> {t('පීඩීඑෆ් පමණක්', 'PDF only')}</label>
        <label className="search-field compact"><Icon name="search" size={18} /><input type="search" value={search} onChange={event => setSearch(event.target.value)}
          placeholder={t('සිසුවා හෝ පැවරුම', 'Student or assignment')} aria-label={t('සිසුවා හෝ පැවරුම සොයන්න', 'Search student or assignment')} /></label>
      </div>
      {list.error && <LoadError error={list.error} retry={list.reload} />}
      {!current ? !list.error && classId && <Loading /> : groups.size ? <div className="hub-stack">{[...groups].map(([key, rows]) => <details className="media-row" key={key} open>
        <summary><strong>{groupBy === 'student' ? rows[0].studentName : named(locale, rows[0].title, rows[0].titleEn)}</strong>
          <span className="meta">{groupBy === 'work' && <>{lessonName({ title: rows[0].topicTitle, titleEn: rows[0].topicTitleEn, chapterNumber: rows[0].chapterNumber }, locale)} · </>}{t(`ගොනු ${rows.length}`, `${rows.length} file(s)`)}</span></summary>
        <div className="table-scroll"><table className="hub-table"><thead><tr><th>{groupBy === 'student' ? t('පැවරුම / ටියුට් එක', 'Assignment or tute') : t('සිසුවා', 'Student')}</th>
          <th>{t('ගොනුව', 'File')}</th><th>{t('යැවූ දිනය', 'Submitted')}</th><th>{t('තත්ත්වය', 'Status')}</th></tr></thead>
          <tbody>{rows.map(file => <tr key={file.key}><td>{groupBy === 'student' ? work(file) : <><strong>{file.studentName}</strong>{file.exercise && <div className="meta">{t(`අභ්‍යාසය ${file.exercise}`, `Exercise ${file.exercise}`)}</div>}</>}</td>
            <td><PdfLink href={file.fileUrl} label={file.fileName} /></td><td>{dateLabel(file.submittedAt, locale)}</td>
            <td>{file.reviewed === null ? <Pill tone="blue">{t('ටියුට්', 'Tute')}</Pill> : file.reviewed ? <Pill tone="green">{t('සමාලෝචනය කළා', 'Reviewed')}</Pill> : <Link to="/reviews"><Pill tone="gold">{t('සමාලෝචනයට', 'To review')}</Pill></Link>}
              {file.late && <> <Pill tone="red">{t('ප්‍රමාදයි', 'Late')}</Pill></>}</td></tr>)}</tbody></table></div>
      </details>)}</div> : <Empty icon="file" title={t('මෙම පන්තියේ ගොනු නැත', 'No files for this class')}>{t('සිසුන් පීඩීඑෆ් හෝ ඡායාරූප යැවූ විට ඒවා මෙහි පෙන්වයි.', 'PDFs and photos appear here when students send them.')}</Empty>}
    </section>
  </>
}
