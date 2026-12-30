import { useMemo, useRef, useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { api, type AttemptDetail, type Workspace } from '../api'
import { useLanguage } from '../language'
import { Button, dateLabel, Empty, Field, Icon, Notice, PageTitle, SectionTitle } from '../ui'
import { GradeLessonPicker, Loading, LoadError, PdfLink, Pill, Tabs, gradeLessons, lessonName, teacherGrades, topicById, useAction, useLoad } from './common'

type Props = { data: Workspace; refresh: () => Promise<void> }

/* ====================================================================== tutes & lesson PDFs */

type Kind = 'tute' | 'quiz' | 'worksheet'
type Sheet = {
  id: number; title: string; kind: Kind; instructions: string | null; exerciseCount: number | null; grade: number; topicId: number
  topicTitle: string; className: string | null; classId: number | null; createdAt: string; updatedAt: string | null; fileUrl: string
}

export function TuteManager({ data }: Props) {
  const { t, locale } = useLanguage()
  const kindLabel: Record<Kind, string> = { tute: t('ටියුට්', 'Tute'), quiz: t('කෙටි පරීක්ෂණය', 'Quiz'), worksheet: t('ප්‍රශ්න පත්‍රය', 'Question paper') }
  const sheets = useLoad<{ worksheets: Sheet[] }>('/lesson-worksheets')
  const upload = useAction()
  const [grade, setGrade] = useState<number | ''>(teacherGrades(data).length === 1 ? teacherGrades(data)[0] : '')
  const [topicId, setTopicId] = useState<number | ''>('')
  const [kind, setKind] = useState<Kind>('tute')
  const [filterGrade, setFilterGrade] = useState<number | ''>('')
  const [filterTopic, setFilterTopic] = useState<number | ''>('')
  const [search, setSearch] = useState('')
  const [editing, setEditing] = useState<number>()

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const values = new FormData(form)
    values.set('grade', String(grade)); values.set('topicId', String(topicId)); values.set('kind', kind)
    void upload.run(async () => {
      await api('/lesson-worksheets', 'POST', values)
      form.reset()
      sheets.reload()
    }, t('PDF එක උඩුගත කර සිසුන්ට පළ කළා.', 'The PDF was uploaded and shared with students.'))
  }

  const rows = (sheets.data?.worksheets ?? []).filter(item => (filterGrade === '' || item.grade === filterGrade)
    && (filterTopic === '' || item.topicId === filterTopic) && item.title.toLowerCase().includes(search.trim().toLowerCase()))

  return <div className="hub-stack">
    <section className="panel hub-card">
      <SectionTitle title={t('ටියුට් / PDF උඩුගත කරන්න', 'Upload a tute or PDF')} />
      <form className="hub-form" onSubmit={submit}>
        <GradeLessonPicker data={data} grade={grade} topicId={topicId} onGrade={setGrade} onTopic={setTopicId} steps />
        <div className="grade-lesson with-steps">
          <Field label={t('3 · වර්ගය', '3 · Type')}>
            <select value={kind} onChange={event => setKind(event.target.value as Kind)}>
              <option value="tute">{kindLabel.tute}</option><option value="quiz">{kindLabel.quiz}</option><option value="worksheet">{kindLabel.worksheet}</option>
            </select>
          </Field>
          <Field label={t('නම', 'Title')}><input name="title" required maxLength={180} placeholder={t('උදා: භාග ටියුට් 1', 'e.g. Fractions tute 1')} /></Field>
        </div>
        {kind === 'tute' && <Field label={t('අභ්‍යාස ගණන (PDF එකේ 1 සිට අංක කරන්න)', 'Number of exercises (numbered from 1 in the PDF)')}>
          <input name="exerciseCount" type="number" min={1} max={50} required defaultValue={5} /></Field>}
        <Field label={t('උපදෙස් (අත්‍යවශ්‍ය නොවේ)', 'Instructions (optional)')}><textarea name="instructions" rows={2} maxLength={1500} /></Field>
        <Field label={t('4 · PDF ගොනුව (20 MB දක්වා)', '4 · PDF file (up to 20 MB)')}>
          <input className="file-drop" name="file" type="file" accept="application/pdf,.pdf" required /></Field>
        {upload.feedback}
        <Button type="submit" disabled={upload.busy || grade === '' || topicId === ''}><Icon name="add" size={18} /> {upload.busy ? t('උඩුගත කරමින්…', 'Uploading…') : t('උඩුගත කර පළ කරන්න', 'Upload and share')}</Button>
      </form>
    </section>

    <section className="panel hub-card">
      <SectionTitle title={t('උඩුගත කළ ගොනු', 'Uploaded files')}><span className="meta">{t(`ගොනු ${rows.length}`, `${rows.length} files`)}</span></SectionTitle>
      <div className="hub-filters">
        <GradeLessonPicker data={data} grade={filterGrade} topicId={filterTopic} onGrade={setFilterGrade} onTopic={setFilterTopic} allowAll />
        <label className="search-field compact"><Icon name="search" size={18} /><input type="search" value={search} onChange={event => setSearch(event.target.value)}
          placeholder={t('නමින් සොයන්න', 'Search by title')} aria-label={t('නමින් සොයන්න', 'Search by title')} /></label>
      </div>
      {sheets.error && <LoadError error={sheets.error} retry={sheets.reload} />}
      {sheets.loading && !sheets.data && <Loading />}
      {sheets.data && (rows.length ? <div className="table-scroll"><table className="hub-table">
        <thead><tr><th>{t('නම', 'Title')}</th><th>{t('ශ්‍රේණිය', 'Grade')}</th><th>{t('පාඩම', 'Lesson')}</th><th>{t('වර්ගය', 'Type')}</th>
          <th>{t('අභ්‍යාස', 'Exercises')}</th><th>{t('යාවත්කාලීන', 'Updated')}</th><th><span className="sr-only">{t('ක්‍රියා', 'Actions')}</span></th></tr></thead>
        <tbody>{rows.map(item => editing === item.id
          ? <SheetEditor key={item.id} sheet={item} data={data} kindLabel={kindLabel} close={() => setEditing(undefined)} saved={sheets.reload} />
          : <tr key={item.id}>
            <td><strong>{item.title}</strong>{item.instructions && <small className="cell-note">{item.instructions}</small>}</td>
            <td>{t(`${item.grade} ශ්‍රේ.`, `Grade ${item.grade}`)}</td>
            <td>{lessonName(topicById(data.topics, item.topicId) ?? { title: item.topicTitle }, locale)}</td>
            <td><Pill tone={item.kind === 'tute' ? 'blue' : item.kind === 'quiz' ? 'lilac' : 'gold'}>{kindLabel[item.kind]}</Pill></td>
            <td>{item.exerciseCount ?? '—'}</td>
            <td>{dateLabel(item.updatedAt ?? item.createdAt, locale)}</td>
            <td className="row-actions">
              <PdfLink href={item.fileUrl} label={t('බලන්න', 'View')} />
              <Button variant="outline" onClick={() => setEditing(item.id)}>{t('සංස්කරණය', 'Edit')}</Button>
              {item.kind === 'tute' && <Link className="button text" to={`/tutes/${item.id}/class-progress`}>{t('ප්‍රගතිය', 'Progress')}</Link>}
            </td>
          </tr>)}</tbody>
      </table></div> : <Empty icon="file" title={t('ගොනු නැත', 'No files yet')}>{t('ඉහත පෝරමයෙන් පළමු ටියුට් එක උඩුගත කරන්න.', 'Upload your first tute with the form above.')}</Empty>)}
    </section>
  </div>
}

function SheetEditor({ sheet, data, kindLabel, close, saved }: { sheet: Sheet; data: Workspace; kindLabel: Record<Kind, string>; close: () => void; saved: () => void }) {
  const { t, locale } = useLanguage()
  const action = useAction()
  const [kind, setKind] = useState<Kind>(sheet.kind)
  const file = useRef<HTMLInputElement>(null)
  const [confirmDelete, setConfirmDelete] = useState(false)
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const values = new FormData(event.currentTarget)
    void action.run(async () => {
      await api(`/lesson-worksheets/${sheet.id}`, 'PATCH', {
        topicId: Number(values.get('topicId')), title: values.get('title'), kind, instructions: values.get('instructions') || null,
        exerciseCount: kind === 'tute' ? Number(values.get('exerciseCount')) : null,
      })
      const replacement = file.current?.files?.[0]
      if (replacement) {
        const payload = new FormData()
        payload.set('file', replacement)
        await api(`/lesson-worksheets/${sheet.id}/file`, 'POST', payload)
      }
      saved(); close()
    })
  }
  return <tr className="editing-row"><td colSpan={7}>
    <form className="hub-form inline-editor" onSubmit={submit}>
      <div className="grade-lesson">
        <Field label={t('නම', 'Title')}><input name="title" defaultValue={sheet.title} required maxLength={180} /></Field>
        <Field label={t('පාඩම', 'Lesson')}><select name="topicId" defaultValue={sheet.topicId} required>
          {gradeLessons(data, sheet.grade).map(topic => <option key={topic.id} value={topic.id}>{lessonName(topic, locale)}</option>)}</select></Field>
        <Field label={t('වර්ගය', 'Type')}><select value={kind} onChange={event => setKind(event.target.value as Kind)}>
          {(Object.keys(kindLabel) as Kind[]).map(key => <option key={key} value={key}>{kindLabel[key]}</option>)}</select></Field>
        {kind === 'tute' && <Field label={t('අභ්‍යාස', 'Exercises')}><input name="exerciseCount" type="number" min={1} max={50} defaultValue={sheet.exerciseCount ?? 5} required /></Field>}
      </div>
      <Field label={t('උපදෙස්', 'Instructions')}><textarea name="instructions" rows={2} maxLength={1500} defaultValue={sheet.instructions ?? ''} /></Field>
      <Field label={t('PDF එක වෙනස් කරන්න (අත්‍යවශ්‍ය නොවේ)', 'Replace the PDF (optional)')}><input ref={file} type="file" accept="application/pdf,.pdf" /></Field>
      {action.feedback}
      <div className="form-actions">
        <Button type="submit" disabled={action.busy}>{t('සුරකින්න', 'Save')}</Button>
        <Button variant="outline" onClick={close}>{t('අවලංගු කරන්න', 'Cancel')}</Button>
        <span className="spacer" />
        {confirmDelete
          ? <><span className="meta">{t('ස්ථිරවම මකන්නද?', 'Delete for good?')}</span>
            <Button variant="outline" className="danger" disabled={action.busy} onClick={() => void action.run(async () => { await api(`/lesson-worksheets/${sheet.id}`, 'DELETE'); saved(); close() })}>{t('ඔව්, මකන්න', 'Yes, delete')}</Button></>
          : <Button variant="text" className="danger" onClick={() => setConfirmDelete(true)}>{t('මකන්න', 'Delete')}</Button>}
      </div>
    </form>
  </td></tr>
}

/* ====================================================================== question bank */

type QType = 'choice' | 'text' | 'number'
type BankQuestion = {
  id: number; grade: number; topicId: number; topicTitle: string; type: QType; prompt: string; promptEn: string | null; options: string[]
  answer: string; explanation: string | null; marks: number; status: string; source: 'teacher' | 'textbook'; mine: boolean
}

export function QuestionBankHub({ data }: Props) {
  const { t } = useLanguage()
  const [tab, setTab] = useState<'add' | 'browse'>('add')
  return <>
    <PageTitle title={t('ප්‍රශ්න බැංකුව', 'Question bank')} description={t('ශ්‍රේණිය → පාඩම → ප්‍රශ්න වර්ගය තෝරා ප්‍රශ්න එකින් එක එක් කරන්න. සිසුන්ට ඒවා පුහුණුවේදී පෙනේ.', 'Choose grade → lesson → question type and add questions one by one. Students see them in Practice.')} />
    <Tabs label={t('ප්‍රශ්න බැංකුව', 'Question bank')} value={tab} onChange={setTab}
      options={[['add', t('ප්‍රශ්න එක් කරන්න', 'Add questions')], ['browse', t('සියලු ප්‍රශ්න බලන්න / සංස්කරණය', 'View and edit all questions')]]} />
    {tab === 'add' ? <QuestionComposer data={data} /> : <QuestionBrowser data={data} />}
  </>
}

function QuestionComposer({ data }: { data: Workspace }) {
  const { t, locale } = useLanguage()
  const grades = teacherGrades(data)
  const [grade, setGrade] = useState<number | ''>(grades.length === 1 ? grades[0] : '')
  const [topicId, setTopicId] = useState<number | ''>('')
  const [type, setType] = useState<'choice' | 'text'>('choice')
  const [added, setAdded] = useState<BankQuestion[]>([])
  const ready = grade !== '' && topicId !== ''
  return <div className="hub-split">
    <section className="panel hub-card">
      <GradeLessonPicker data={data} grade={grade} topicId={topicId} onGrade={setGrade} onTopic={value => { setTopicId(value); setAdded([]) }} steps />
      <fieldset className="type-switch" disabled={!ready}>
        <legend>{t('3 · ප්‍රශ්න වර්ගය', '3 · Question type')}</legend>
        <button type="button" className={type === 'choice' ? 'active' : ''} onClick={() => setType('choice')}>
          <Icon name="list" size={22} /><strong>{t('බහුවරණ (MCQ)', 'Multiple choice (MCQ)')}</strong><small>{t('විකල්ප 2–6, එකක් නිවැරදියි', '2–6 choices, one correct')}</small></button>
        <button type="button" className={type === 'text' ? 'active' : ''} onClick={() => setType('text')}>
          <Icon name="file" size={22} /><strong>{t('කෙටි ප්‍රශ්නය', 'Short question')}</strong><small>{t('ලිඛිත පිළිතුර', 'Written answer')}</small></button>
      </fieldset>
      {ready ? <QuestionForm key={`${topicId}-${type}`} grade={grade} topicId={topicId} type={type} onSaved={question => setAdded(current => [question, ...current])} />
        : <Notice tone="info">{t('ප්‍රශ්න ලිවීම ආරම්භ කිරීමට ශ්‍රේණිය සහ පාඩම තෝරන්න.', 'Choose a grade and lesson to start writing questions.')}</Notice>}
    </section>
    <aside className="panel hub-card">
      <SectionTitle title={t('මෙම පාඩමට දැන් එක් කළ', 'Just added to this lesson')} />
      {ready && <p className="meta">{lessonName(topicById(data.topics, topicId), locale)}</p>}
      {added.length ? <ol className="added-list">{added.map(question => <li key={question.id}>
        <Pill tone={question.type === 'choice' ? 'blue' : 'lilac'}>{question.type === 'choice' ? 'MCQ' : t('කෙටි', 'Short')}</Pill>
        <span>{question.prompt}</span><small>{t('පිළිතුර: ', 'Answer: ')}{question.answer}</small></li>)}</ol>
        : <Empty icon="calculator" title={t('තවම කිසිවක් නැත', 'Nothing yet')}>{t('සුරකින සෑම ප්‍රශ්නයක්ම මෙහි පෙනේ.', 'Each question you save appears here.')}</Empty>}
    </aside>
  </div>
}

/** Create (or, with `question`, edit) one question. After saving a new one the form clears for the next. */
function QuestionForm({ grade, topicId, type, question, onSaved, onCancel }: {
  grade: number; topicId: number; type: QType; question?: BankQuestion; onSaved: (question: BankQuestion) => void; onCancel?: () => void
}) {
  const { t } = useLanguage()
  const action = useAction()
  const [prompt, setPrompt] = useState(question?.prompt ?? '')
  const [options, setOptions] = useState<string[]>(question?.options.length ? question.options : ['', '', '', ''])
  const [correct, setCorrect] = useState(question ? Math.max(0, question.options.indexOf(question.answer)) : 0)
  const [answer, setAnswer] = useState(question && type !== 'choice' ? question.answer : '')
  const [explanation, setExplanation] = useState(question?.explanation ?? '')
  const [marks, setMarks] = useState(question?.marks ?? 1)
  function submit(event: FormEvent) {
    event.preventDefault()
    const filled = options.map(option => option.trim())
    const body = {
      grade, topicId, type, prompt: prompt.trim(), marks, explanation: explanation.trim() || null,
      options: type === 'choice' ? filled.filter(Boolean) : [],
      answer: type === 'choice' ? filled[correct] : answer.trim(),
    }
    void action.run(async () => {
      const saved = await api<BankQuestion>(question ? `/question-bank/${question.id}` : '/question-bank', question ? 'PUT' : 'POST', body)
      onSaved(saved)
      if (!question) { setPrompt(''); setOptions(['', '', '', '']); setCorrect(0); setAnswer(''); setExplanation('') }
    }, question ? t('ප්‍රශ්නය යාවත්කාලීන කළා.', 'Question updated.') : t('සුරැකුණා! ඊළඟ ප්‍රශ්නය ලියන්න.', 'Saved! Write the next question.'))
  }
  return <form className="hub-form question-form" onSubmit={submit}>
    <Field label={question ? t('ප්‍රශ්නය', 'Question') : t('4 · ප්‍රශ්නය ලියන්න', '4 · Write the question')}>
      <textarea value={prompt} onChange={event => setPrompt(event.target.value)} rows={3} required maxLength={1800} /></Field>
    {type === 'choice' ? <fieldset className="option-editor">
      <legend>{t('විකල්ප · නිවැරදි පිළිතුර තෝරන්න', 'Choices · mark the correct one')}</legend>
      {options.map((option, index) => <div className={`option-row ${correct === index ? 'correct' : ''}`} key={index}>
        <input type="radio" name="correct" checked={correct === index} onChange={() => setCorrect(index)} aria-label={t(`විකල්පය ${index + 1} නිවැරදියි`, `Choice ${index + 1} is correct`)} />
        <span className="option-letter">{String.fromCharCode(65 + index)}</span>
        <input value={option} onChange={event => setOptions(options.map((item, i) => i === index ? event.target.value : item))}
          required={index < 2} maxLength={300} placeholder={t(`විකල්පය ${index + 1}`, `Choice ${index + 1}`)} />
        {options.length > 2 && <Button variant="text" aria-label={t('ඉවත් කරන්න', 'Remove')} onClick={() => {
          setOptions(options.filter((_, i) => i !== index)); setCorrect(current => current === index ? 0 : current > index ? current - 1 : current)
        }}><Icon name="close" size={16} /></Button>}
      </div>)}
      {options.length < 6 && <Button variant="text" onClick={() => setOptions([...options, ''])}><Icon name="add" size={16} /> {t('විකල්පයක් එක් කරන්න', 'Add a choice')}</Button>}
    </fieldset> : <Field label={t('පිළිතුර', 'Answer')}><textarea value={answer} onChange={event => setAnswer(event.target.value)} rows={2} required maxLength={1500} /></Field>}
    <div className="grade-lesson">
      <Field label={t('පැහැදිලි කිරීම (අත්‍යවශ්‍ය නොවේ)', 'Explanation (optional)')}><input value={explanation} onChange={event => setExplanation(event.target.value)} maxLength={2500} /></Field>
      <Field label={t('ලකුණු', 'Marks')}><input type="number" min={1} max={50} value={marks} onChange={event => setMarks(Number(event.target.value))} required /></Field>
    </div>
    {action.feedback}
    <div className="form-actions">
      <Button type="submit" disabled={action.busy}><Icon name={question ? 'check' : 'add'} size={18} /> {question ? t('වෙනස්කම් සුරකින්න', 'Save changes') : t('ප්‍රශ්නය සුරකින්න', 'Save question')}</Button>
      {onCancel && <Button variant="outline" onClick={onCancel}>{t('වසන්න', 'Close')}</Button>}
    </div>
  </form>
}

function QuestionBrowser({ data }: { data: Workspace }) {
  const { t, locale } = useLanguage()
  const [grade, setGrade] = useState<number | ''>('')
  const [topicId, setTopicId] = useState<number | ''>('')
  const [type, setType] = useState('')
  const [source, setSource] = useState('teacher')
  const [query, setQuery] = useState('')
  const [page, setPage] = useState(1)
  const [editing, setEditing] = useState<number>()
  const params = new URLSearchParams(Object.entries({ grade: String(grade), topicId: String(topicId), type, source, q: query.trim(), page: String(page) }).filter(([, value]) => value))
  const bank = useLoad<{ questions: BankQuestion[]; total: number; page: number; perPage: number }>(`/question-bank?${params}`)
  const del = useAction()
  const pages = bank.data ? Math.max(1, Math.ceil(bank.data.total / bank.data.perPage)) : 1
  const typeLabel = (value: QType) => value === 'choice' ? 'MCQ' : value === 'text' ? t('කෙටි', 'Short') : t('සංඛ්‍යා', 'Number')
  return <section className="panel hub-card">
    <div className="hub-filters">
      <GradeLessonPicker data={data} grade={grade} topicId={topicId} onGrade={value => { setGrade(value); setPage(1) }} onTopic={value => { setTopicId(value); setPage(1) }} allowAll />
      <Field label={t('වර්ගය', 'Type')}><select value={type} onChange={event => { setType(event.target.value); setPage(1) }}>
        <option value="">{t('සියල්ල', 'All')}</option><option value="choice">MCQ</option><option value="text">{t('කෙටි ප්‍රශ්න', 'Short questions')}</option><option value="number">{t('සංඛ්‍යා', 'Number')}</option></select></Field>
      <Field label={t('මූලාශ්‍රය', 'Source')}><select value={source} onChange={event => { setSource(event.target.value); setPage(1) }}>
        <option value="teacher">{t('ගුරුවරුන්ගේ', 'Teachers')}</option><option value="mine">{t('මගේ', 'Mine')}</option>
        <option value="textbook">{t('පෙළපොත', 'Textbook')}</option><option value="">{t('සියල්ල', 'All')}</option></select></Field>
      <label className="search-field compact"><Icon name="search" size={18} /><input type="search" value={query} onChange={event => { setQuery(event.target.value); setPage(1) }}
        placeholder={t('ප්‍රශ්නයක් සොයන්න', 'Search questions')} aria-label={t('ප්‍රශ්නයක් සොයන්න', 'Search questions')} /></label>
    </div>
    {del.feedback}
    {bank.error && <LoadError error={bank.error} retry={bank.reload} />}
    {bank.loading && !bank.data && <Loading />}
    {bank.data && <>
      <p className="meta">{t(`ප්‍රශ්න ${bank.data.total}`, `${bank.data.total} questions`)}</p>
      {bank.data.questions.length ? <div className="table-scroll"><table className="hub-table">
        <thead><tr><th>{t('ප්‍රශ්නය', 'Question')}</th><th>{t('වර්ගය', 'Type')}</th><th>{t('පිළිතුර', 'Answer')}</th><th>{t('පාඩම', 'Lesson')}</th><th>{t('ලකුණු', 'Marks')}</th><th /></tr></thead>
        <tbody>{bank.data.questions.map(question => editing === question.id
          ? <tr key={question.id} className="editing-row"><td colSpan={6}>
            <QuestionForm grade={question.grade} topicId={question.topicId} type={question.type} question={question}
              onSaved={() => { bank.reload() }} onCancel={() => setEditing(undefined)} /></td></tr>
          : <tr key={question.id}>
            <td><strong className="clamp">{locale === 'en' && question.promptEn ? question.promptEn : question.prompt}</strong>
              {question.options.length > 0 && <small className="cell-note">{question.options.join(' · ')}</small>}</td>
            <td><Pill tone={question.type === 'choice' ? 'blue' : question.type === 'text' ? 'lilac' : 'gold'}>{typeLabel(question.type)}</Pill>
              {question.source === 'textbook' && <Pill>{t('පෙළපොත', 'Textbook')}</Pill>}</td>
            <td>{question.answer}</td>
            <td>{t(`${question.grade} ශ්‍රේ.`, `G${question.grade}`)} · {lessonName(topicById(data.topics, question.topicId) ?? { title: question.topicTitle }, locale)}</td>
            <td>{question.marks}</td>
            <td className="row-actions"><Button variant="outline" onClick={() => setEditing(question.id)}>{t('සංස්කරණය', 'Edit')}</Button>
              {question.mine && <Button variant="text" className="danger" disabled={del.busy} onClick={() => void del.run(async () => {
                await api(`/question-bank/${question.id}`, 'DELETE'); bank.reload()
              }, t('ප්‍රශ්නය ඉවත් කළා.', 'Question removed.'))}>{t('මකන්න', 'Delete')}</Button>}</td>
          </tr>)}</tbody>
      </table></div> : <Empty icon="calculator" title={t('ගැළපෙන ප්‍රශ්න නැත', 'No matching questions')} />}
      {pages > 1 && <div className="pager">
        <Button variant="outline" disabled={page <= 1} onClick={() => setPage(page - 1)}>{t('පෙර', 'Previous')}</Button>
        <span className="meta">{page} / {pages}</span>
        <Button variant="outline" disabled={page >= pages} onClick={() => setPage(page + 1)}>{t('ඊළඟ', 'Next')}</Button>
      </div>}
    </>}
  </section>
}

/* ====================================================================== lesson assignments */

export type HubSubmission = {
  id: number; note: string | null; submittedAt: string; late: boolean; fileUrl: string | null; fileName: string | null
  score: number | null; feedback: string | null; reviewedAt: string | null; status: 'submitted' | 'reviewed'
}
export type HubAssignment = {
  id: number; grade: number; topicId: number; topicTitle: string; topicTitleEn: string | null; chapter: string | null; title: string
  details: string | null; totalMarks: number | null; dueDate: string; overdue: boolean; guideUrl: string | null; guideName: string | null
  students?: number; submitted?: number; reviewed?: number; submission?: HubSubmission | null
}

export function LessonAssignmentsHub({ data }: Props) {
  const { t, locale } = useLanguage()
  const list = useLoad<{ assignments: HubAssignment[] }>('/lesson-assignments')
  const create = useAction()
  const grades = teacherGrades(data)
  const [grade, setGrade] = useState<number | ''>(grades.length === 1 ? grades[0] : '')
  const [topicId, setTopicId] = useState<number | ''>('')
  const [viewGrade, setViewGrade] = useState<number | ''>('')
  const [editing, setEditing] = useState<HubAssignment>()
  const [open, setOpen] = useState<HubAssignment>()

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const values = new FormData(form)
    values.set('grade', String(grade)); values.set('topicId', String(topicId))
    if (!(values.get('guide') as File)?.size) values.delete('guide')
    if (!values.get('totalMarks')) values.delete('totalMarks')
    void create.run(async () => { await api('/lesson-assignments', 'POST', values); form.reset(); list.reload() },
      t('පැවරුම පළ කළා. සිසුන්ට දැනුම් දුන්නා.', 'Assignment published and students notified.'))
  }

  const assignments = (list.data?.assignments ?? []).filter(item => viewGrade === '' || item.grade === viewGrade)
  const grouped = useMemo(() => {
    const map = new Map<number, Map<number, HubAssignment[]>>()
    for (const item of assignments) {
      if (!map.has(item.grade)) map.set(item.grade, new Map())
      const lessons = map.get(item.grade)!
      lessons.set(item.topicId, [...(lessons.get(item.topicId) ?? []), item])
    }
    return [...map.entries()].sort(([a], [b]) => a - b)
  }, [assignments])

  if (open) return <SubmissionsView assignment={open} back={() => { setOpen(undefined); list.reload() }} />

  return <>
    <PageTitle title={t('පැවරුම්', 'Assignments')} description={t('ශ්‍රේණිය සහ පාඩම තෝරා පැවරුමක් සහ උපදෙස් PDF එකක් පළ කරන්න. සිසුන් යවන වැඩ ශ්‍රේණිය හා පාඩම අනුව බලන්න.', 'Pick a grade and lesson, then publish an assignment with a guide PDF. See student work by grade and lesson.')} />
    <div className="hub-stack">
      <section className="panel hub-card">
        <SectionTitle title={editing ? t('පැවරුම සංස්කරණය කරන්න', 'Edit assignment') : t('නව පැවරුමක්', 'New assignment')} />
        {editing ? <AssignmentEditor assignment={editing} data={data} done={() => { setEditing(undefined); list.reload() }} />
          : <form className="hub-form" onSubmit={submit}>
            <GradeLessonPicker data={data} grade={grade} topicId={topicId} onGrade={setGrade} onTopic={setTopicId} steps />
            <div className="grade-lesson with-steps">
              <Field label={t('3 · පැවරුමේ නම', '3 · Assignment name')}><input name="title" required maxLength={180} /></Field>
              <Field label={t('4 · අවසන් ඉදිරිපත් කිරීමේ දිනය', '4 · Last submission date')}><input name="dueDate" type="date" required min={new Date().toISOString().slice(0, 10)} /></Field>
            </div>
            <Field label={t('විස්තර / උපදෙස්', 'Details / instructions')}><textarea name="details" rows={3} maxLength={3000} /></Field>
            <div className="grade-lesson">
              <Field label={t('මුළු ලකුණු (අත්‍යවශ්‍ය නොවේ)', 'Total marks (optional)')}><input name="totalMarks" type="number" min={1} max={500} /></Field>
              <Field label={t('5 · උපදෙස් PDF (අත්‍යවශ්‍ය නොවේ)', '5 · Guide PDF (optional)')}><input className="file-drop" name="guide" type="file" accept="application/pdf,.pdf" /></Field>
            </div>
            {create.feedback}
            <Button type="submit" disabled={create.busy || grade === '' || topicId === ''}><Icon name="add" size={18} /> {t('පැවරුම පළ කරන්න', 'Publish assignment')}</Button>
          </form>}
      </section>

      <section className="panel hub-card">
        <SectionTitle title={t('පැවරුම් සහ ඉදිරිපත් කිරීම්', 'Assignments and submissions')}>
          <select className="compact-select" value={viewGrade} onChange={event => setViewGrade(event.target.value ? Number(event.target.value) : '')} aria-label={t('ශ්‍රේණිය', 'Grade')}>
            <option value="">{t('සියලු ශ්‍රේණි', 'All grades')}</option>{grades.map(item => <option key={item} value={item}>{t(`${item} ශ්‍රේණිය`, `Grade ${item}`)}</option>)}
          </select>
        </SectionTitle>
        {list.error && <LoadError error={list.error} retry={list.reload} />}
        {list.loading && !list.data && <Loading />}
        {list.data && !grouped.length && <Empty icon="file" title={t('තවම පැවරුම් නැත', 'No assignments yet')} />}
        {grouped.map(([gradeNumber, lessons]) => <div className="grade-group" key={gradeNumber}>
          <h3 className="grade-heading"><Icon name="school" size={18} /> {t(`${gradeNumber} ශ්‍රේණිය`, `Grade ${gradeNumber}`)}</h3>
          {[...lessons.entries()].map(([lessonId, items]) => <div className="lesson-group" key={lessonId}>
            <h4>{lessonName(topicById(data.topics, lessonId) ?? { title: items[0].topicTitle }, locale)}</h4>
            <div className="assignment-cards">{items.map(item => <article className="assignment-card" key={item.id}>
              <div className="entry-heading"><strong>{item.title}</strong>{item.overdue ? <Pill tone="red">{t('කල් ඉකුත්', 'Closed')}</Pill> : <Pill tone="green">{t('විවෘතයි', 'Open')}</Pill>}</div>
              <p className="meta"><Icon name="calendar" size={15} /> {t('අවසන් දිනය ', 'Due ')}{dateLabel(item.dueDate, locale)}{item.totalMarks ? t(` · ලකුණු ${item.totalMarks}`, ` · ${item.totalMarks} marks`) : ''}</p>
              <div className="submission-meter" aria-label={t(`ඉදිරිපත් කළ ${item.submitted}/${item.students}`, `${item.submitted} of ${item.students} submitted`)}>
                <span style={{ width: `${item.students ? 100 * (item.submitted ?? 0) / item.students : 0}%` }} /></div>
              <p className="meta">{t(`ඉදිරිපත් කළ ${item.submitted}/${item.students} · සමාලෝචනය ${item.reviewed}`, `${item.submitted}/${item.students} submitted · ${item.reviewed} reviewed`)}</p>
              <div className="form-actions">
                <Button onClick={() => setOpen(item)}>{t('ඉදිරිපත් කිරීම් බලන්න', 'View submissions')}</Button>
                <Button variant="outline" onClick={() => { setEditing(item); window.scrollTo({ top: 0, behavior: 'smooth' }) }}>{t('සංස්කරණය', 'Edit')}</Button>
                {item.guideUrl && <PdfLink href={item.guideUrl} label={t('උපදෙස් PDF', 'Guide PDF')} />}
              </div>
            </article>)}</div>
          </div>)}
        </div>)}
      </section>
    </div>
  </>
}

function AssignmentEditor({ assignment, data, done }: { assignment: HubAssignment; data: Workspace; done: () => void }) {
  const { t, locale } = useLanguage()
  const action = useAction()
  const [confirm, setConfirm] = useState(false)
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const values = new FormData(event.currentTarget)
    if (!(values.get('guide') as File)?.size) values.delete('guide')
    if (!values.get('totalMarks')) values.delete('totalMarks')
    values.set('removeGuide', values.get('removeGuide') ? '1' : '0')
    void action.run(async () => { await api(`/lesson-assignments/${assignment.id}`, 'POST', values); done() })
  }
  return <form className="hub-form" onSubmit={submit}>
    <p className="meta">{t(`${assignment.grade} ශ්‍රේණිය`, `Grade ${assignment.grade}`)}</p>
    <div className="grade-lesson">
      <Field label={t('පාඩම', 'Lesson')}><select name="topicId" defaultValue={assignment.topicId}>
        {gradeLessons(data, assignment.grade).map(topic => <option key={topic.id} value={topic.id}>{lessonName(topic, locale)}</option>)}</select></Field>
      <Field label={t('පැවරුමේ නම', 'Assignment name')}><input name="title" defaultValue={assignment.title} required maxLength={180} /></Field>
    </div>
    <Field label={t('විස්තර', 'Details')}><textarea name="details" rows={3} defaultValue={assignment.details ?? ''} maxLength={3000} /></Field>
    <div className="grade-lesson">
      <Field label={t('අවසන් දිනය', 'Last submission date')}><input name="dueDate" type="date" defaultValue={assignment.dueDate} required /></Field>
      <Field label={t('මුළු ලකුණු', 'Total marks')}><input name="totalMarks" type="number" min={1} max={500} defaultValue={assignment.totalMarks ?? ''} /></Field>
    </div>
    <Field label={assignment.guideUrl ? t('නව උපදෙස් PDF එකක් (පැරණි එක වෙනුවට)', 'New guide PDF (replaces the current one)') : t('උපදෙස් PDF', 'Guide PDF')}>
      <input name="guide" type="file" accept="application/pdf,.pdf" /></Field>
    {assignment.guideUrl && <label className="choice"><input type="checkbox" name="removeGuide" value="1" /> {t('වත්මන් PDF එක ඉවත් කරන්න', 'Remove the current PDF')}</label>}
    {action.feedback}
    <div className="form-actions">
      <Button type="submit" disabled={action.busy}>{t('සුරකින්න', 'Save')}</Button>
      <Button variant="outline" onClick={done}>{t('අවලංගු කරන්න', 'Cancel')}</Button>
      <span className="spacer" />
      {confirm ? <Button variant="outline" className="danger" disabled={action.busy} onClick={() => void action.run(async () => { await api(`/lesson-assignments/${assignment.id}`, 'DELETE'); done() })}>{t('ඔව්, මකන්න', 'Yes, delete')}</Button>
        : <Button variant="text" className="danger" onClick={() => setConfirm(true)}>{t('මකන්න', 'Delete')}</Button>}
    </div>
  </form>
}

type SubmissionRow = { id: number; name: string; email: string; submission: HubSubmission | null }

function SubmissionsView({ assignment, back }: { assignment: HubAssignment; back: () => void }) {
  const { t, locale } = useLanguage()
  const detail = useLoad<{ assignment: HubAssignment; students: SubmissionRow[] }>(`/lesson-assignments/${assignment.id}/submissions`)
  const [filter, setFilter] = useState<'all' | 'pending' | 'missing' | 'reviewed'>('all')
  const [reviewing, setReviewing] = useState<number>()
  const rows = (detail.data?.students ?? []).filter(row => filter === 'all' || (filter === 'missing' ? !row.submission
    : filter === 'pending' ? row.submission?.status === 'submitted' : row.submission?.status === 'reviewed'))
  const count = (key: typeof filter) => (detail.data?.students ?? []).filter(row => key === 'all' || (key === 'missing' ? !row.submission
    : key === 'pending' ? row.submission?.status === 'submitted' : row.submission?.status === 'reviewed')).length
  return <>
    <button type="button" className="text-link back-link" onClick={back}><Icon name="back" size={18} /> {t('පැවරුම්', 'Assignments')}</button>
    <PageTitle title={assignment.title} description={`${t(`${assignment.grade} ශ්‍රේණිය`, `Grade ${assignment.grade}`)} · ${locale === 'en' ? assignment.topicTitleEn || assignment.topicTitle : assignment.topicTitle} · ${t('අවසන් දිනය ', 'Due ')}${dateLabel(assignment.dueDate, locale)}`}>
      {assignment.guideUrl && <PdfLink href={assignment.guideUrl} label={t('උපදෙස් PDF', 'Guide PDF')} />}
    </PageTitle>
    <section className="panel hub-card">
      <Tabs label={t('පෙරහන', 'Filter')} value={filter} onChange={setFilter} options={[
        ['all', t('සියලු සිසුන්', 'All students'), count('all')], ['pending', t('සමාලෝචනයට', 'To review'), count('pending')],
        ['reviewed', t('සමාලෝචනය කළ', 'Reviewed'), count('reviewed')], ['missing', t('තවම නොයැවූ', 'Not submitted'), count('missing')]]} />
      {detail.error && <LoadError error={detail.error} retry={detail.reload} />}
      {detail.loading && !detail.data && <Loading />}
      {detail.data && (rows.length ? <div className="table-scroll"><table className="hub-table">
        <thead><tr><th>{t('සිසුවා', 'Student')}</th><th>{t('තත්ත්වය', 'Status')}</th><th>{t('යැවූ දිනය', 'Submitted')}</th><th>{t('වැඩ', 'Work')}</th><th>{t('ලකුණු', 'Score')}</th><th /></tr></thead>
        <tbody>{rows.map(row => <SubmissionTableRow key={row.id} row={row} assignment={assignment} open={reviewing === row.submission?.id}
          toggle={() => setReviewing(reviewing === row.submission?.id ? undefined : row.submission?.id)} saved={() => { setReviewing(undefined); detail.reload() }} />)}</tbody>
      </table></div> : <Empty icon="people" title={t('මෙහි සිසුන් නැත', 'No students here')} />)}
    </section>
  </>
}

function SubmissionStatus({ submission }: { submission: HubSubmission | null }) {
  const { t } = useLanguage()
  if (!submission) return <Pill>{t('නොයැවූ', 'Not submitted')}</Pill>
  return <>{submission.status === 'reviewed' ? <Pill tone="green">{t('සමාලෝචනය කළා', 'Reviewed')}</Pill> : <Pill tone="gold">{t('සමාලෝචනයට', 'To review')}</Pill>}
    {submission.late && <Pill tone="red">{t('ප්‍රමාදයි', 'Late')}</Pill>}</>
}

function SubmissionTableRow({ row, assignment, open, toggle, saved }: { row: SubmissionRow; assignment: HubAssignment; open: boolean; toggle: () => void; saved: () => void }) {
  const { t, locale } = useLanguage()
  const action = useAction()
  const submission = row.submission
  return <>
    <tr className={open ? 'open-row' : ''}>
      <td><strong>{row.name}</strong><small className="cell-note">{row.email}</small></td>
      <td><SubmissionStatus submission={submission} /></td>
      <td>{submission ? dateLabel(submission.submittedAt, locale) : '—'}</td>
      <td>{submission?.fileUrl ? <PdfLink href={submission.fileUrl} label={submission.fileName ?? t('ගොනුව', 'File')} /> : submission?.note ? t('සටහන', 'Note') : '—'}</td>
      <td>{submission?.score != null ? `${submission.score}${assignment.totalMarks ? ` / ${assignment.totalMarks}` : ''}` : '—'}</td>
      <td className="row-actions">{submission && <Button variant={submission.status === 'reviewed' ? 'outline' : 'primary'} onClick={toggle}>
        {open ? t('වසන්න', 'Close') : submission.status === 'reviewed' ? t('විස්තර', 'Details') : t('සමාලෝචනය', 'Review')}</Button>}</td>
    </tr>
    {open && submission && <tr className="detail-row"><td colSpan={6}>
      <div className="review-detail">
        <div><h4>{t('සිසුවාගේ සටහන', 'Student note')}</h4><p className="preserve">{submission.note || t('සටහනක් නැත.', 'No note.')}</p>
          {submission.fileUrl && <PdfLink href={submission.fileUrl} label={t('යැවූ ගොනුව විවෘත කරන්න', 'Open the submitted file')} />}</div>
        <form className="hub-form" onSubmit={event => {
          event.preventDefault()
          const values = new FormData(event.currentTarget)
          void action.run(async () => {
            await api(`/lesson-assignment-submissions/${submission.id}/review`, 'POST', { score: values.get('score') === '' ? null : Number(values.get('score')), feedback: values.get('feedback') })
            saved()
          })
        }}>
          <Field label={assignment.totalMarks ? t(`ලකුණු (උපරිම ${assignment.totalMarks})`, `Score (out of ${assignment.totalMarks})`) : t('ලකුණු (අත්‍යවශ්‍ය නොවේ)', 'Score (optional)')}>
            <input name="score" type="number" min={0} max={assignment.totalMarks ?? 100} step="0.5" defaultValue={submission.score ?? ''} /></Field>
          <Field label={t('ප්‍රතිචාරය', 'Feedback')}><textarea name="feedback" rows={3} required maxLength={3000} defaultValue={submission.feedback ?? ''} /></Field>
          {action.feedback}
          <Button type="submit" disabled={action.busy}>{submission.status === 'reviewed' ? t('සමාලෝචනය යාවත්කාලීන කරන්න', 'Update review') : t('සමාලෝචනය සුරකින්න', 'Save review')}</Button>
        </form>
      </div>
    </td></tr>}
  </>
}

/* ====================================================================== review answers */

type QueueItem = HubSubmission & { studentId: number; studentName: string; assignmentId: number; assignmentTitle: string; grade: number; totalMarks: number | null; topicId: number; topicTitle: string; topicTitleEn: string | null }

export function ReviewsHub({ data, refresh }: Props) {
  const { t, locale } = useLanguage()
  const [tab, setTab] = useState<'assignments' | 'papers'>('assignments')
  const queue = useLoad<{ submissions: QueueItem[] }>('/lesson-assignment-submissions')
  const [status, setStatus] = useState<'pending' | 'reviewed' | 'all'>('pending')
  const [grade, setGrade] = useState<number | ''>('')
  const [search, setSearch] = useState('')
  const [open, setOpen] = useState<number>()
  const items = (queue.data?.submissions ?? []).filter(item => (status === 'all' || (status === 'pending' ? item.status === 'submitted' : item.status === 'reviewed'))
    && (grade === '' || item.grade === grade) && `${item.studentName} ${item.assignmentTitle}`.toLowerCase().includes(search.trim().toLowerCase()))
  const papers = data.attempts.filter(attempt => !['in_progress', 'draft', 'started'].includes(attempt.status))
  const pendingCount = (queue.data?.submissions ?? []).filter(item => item.status === 'submitted').length
  return <>
    <PageTitle title={t('පිළිතුරු සමාලෝචනය', 'Review answers')} description={t('සිසුන් යැවූ වැඩ එක් වගුවක. විස්තර බලා ලකුණු සහ ප්‍රතිචාර දෙන්න.', 'Student work in one table. Open the details to give a score and feedback.')} />
    <Tabs label={t('සමාලෝචන වර්ග', 'Review types')} value={tab} onChange={setTab} options={[
      ['assignments', t('පැවරුම් ඉදිරිපත් කිරීම්', 'Assignment submissions'), pendingCount],
      ['papers', t('පුහුණු පත්‍ර පිළිතුරු', 'Practice paper answers'), papers.filter(item => item.status === 'needs_review').length]]} />
    {tab === 'assignments' ? <section className="panel hub-card">
      <div className="hub-filters">
        <Field label={t('තත්ත්වය', 'Status')}><select value={status} onChange={event => setStatus(event.target.value as typeof status)}>
          <option value="pending">{t('සමාලෝචනයට', 'To review')}</option><option value="reviewed">{t('සමාලෝචනය කළ', 'Reviewed')}</option><option value="all">{t('සියල්ල', 'All')}</option></select></Field>
        <Field label={t('ශ්‍රේණිය', 'Grade')}><select value={grade} onChange={event => setGrade(event.target.value ? Number(event.target.value) : '')}>
          <option value="">{t('සියල්ල', 'All')}</option>{teacherGrades(data).map(item => <option key={item} value={item}>{t(`${item} ශ්‍රේණිය`, `Grade ${item}`)}</option>)}</select></Field>
        <label className="search-field compact"><Icon name="search" size={18} /><input type="search" value={search} onChange={event => setSearch(event.target.value)}
          placeholder={t('සිසුවා හෝ පැවරුම', 'Student or assignment')} aria-label={t('සිසුවා හෝ පැවරුම සොයන්න', 'Search student or assignment')} /></label>
      </div>
      {queue.error && <LoadError error={queue.error} retry={queue.reload} />}
      {queue.loading && !queue.data && <Loading />}
      {queue.data && (items.length ? <div className="table-scroll"><table className="hub-table">
        <thead><tr><th>{t('සිසුවා', 'Student')}</th><th>{t('පැවරුම', 'Assignment')}</th><th>{t('ශ්‍රේණිය · පාඩම', 'Grade · lesson')}</th><th>{t('යැවූ දිනය', 'Submitted')}</th><th>{t('තත්ත්වය', 'Status')}</th><th>{t('ලකුණු', 'Score')}</th><th /></tr></thead>
        <tbody>{items.map(item => <QueueRow key={item.id} item={item} locale={locale} open={open === item.id} toggle={() => setOpen(open === item.id ? undefined : item.id)}
          saved={() => { setOpen(undefined); queue.reload() }} />)}</tbody>
      </table></div> : <Empty icon="check" title={status === 'pending' ? t('සමාලෝචනය කිරීමට කිසිවක් නැත', 'Nothing waiting for review') : t('ගැළපෙන ඉදිරිපත් කිරීම් නැත', 'No matching submissions')} />)}
    </section> : <PaperReviews data={data} refresh={refresh} />}
  </>
}

function QueueRow({ item, locale, open, toggle, saved }: { item: QueueItem; locale: 'si' | 'en'; open: boolean; toggle: () => void; saved: () => void }) {
  const { t } = useLanguage()
  const assignment = { totalMarks: item.totalMarks } as HubAssignment
  return <>
    <tr className={open ? 'open-row' : ''}>
      <td><strong>{item.studentName}</strong></td>
      <td>{item.assignmentTitle}</td>
      <td>{t(`${item.grade} ශ්‍රේ.`, `G${item.grade}`)} · {locale === 'en' ? item.topicTitleEn || item.topicTitle : item.topicTitle}</td>
      <td>{dateLabel(item.submittedAt, locale)}</td>
      <td><SubmissionStatus submission={item} /></td>
      <td>{item.score != null ? `${item.score}${item.totalMarks ? ` / ${item.totalMarks}` : ''}` : '—'}</td>
      <td className="row-actions"><Button variant={open ? 'outline' : 'primary'} onClick={toggle}>{open ? t('වසන්න', 'Close') : t('විස්තර බලන්න', 'See details')}</Button></td>
    </tr>
    {open && <ReviewDetailRow submission={item} assignment={assignment} saved={saved} />}
  </>
}

function ReviewDetailRow({ submission, assignment, saved }: { submission: HubSubmission; assignment: HubAssignment; saved: () => void }) {
  const { t } = useLanguage()
  const action = useAction()
  return <tr className="detail-row"><td colSpan={7}>
    <div className="review-detail">
      <div><h4>{t('සිසුවාගේ සටහන', 'Student note')}</h4><p className="preserve">{submission.note || t('සටහනක් නැත.', 'No note.')}</p>
        {submission.fileUrl && <PdfLink href={submission.fileUrl} label={t('යැවූ ගොනුව විවෘත කරන්න', 'Open the submitted file')} />}</div>
      <form className="hub-form" onSubmit={event => {
        event.preventDefault()
        const values = new FormData(event.currentTarget)
        void action.run(async () => {
          await api(`/lesson-assignment-submissions/${submission.id}/review`, 'POST', { score: values.get('score') === '' ? null : Number(values.get('score')), feedback: values.get('feedback') })
          saved()
        })
      }}>
        <Field label={assignment.totalMarks ? t(`ලකුණු (උපරිම ${assignment.totalMarks})`, `Score (out of ${assignment.totalMarks})`) : t('ලකුණු (අත්‍යවශ්‍ය නොවේ)', 'Score (optional)')}>
          <input name="score" type="number" min={0} max={assignment.totalMarks ?? 100} step="0.5" defaultValue={submission.score ?? ''} /></Field>
        <Field label={t('ප්‍රතිචාරය', 'Feedback')}><textarea name="feedback" rows={3} required maxLength={3000} defaultValue={submission.feedback ?? ''} /></Field>
        {action.feedback}
        <Button type="submit" disabled={action.busy}>{t('සමාලෝචනය සුරකින්න', 'Save review')}</Button>
      </form>
    </div>
  </td></tr>
}

/** Practice papers (question-based assignments) answers, as a table with an expandable detail row. */
function PaperReviews({ data, refresh }: Props) {
  const { t, locale } = useLanguage()
  const [open, setOpen] = useState<AttemptDetail>()
  const [loading, setLoading] = useState<number>()
  const action = useAction()
  const attempts = data.attempts.filter(attempt => !['in_progress', 'draft', 'started'].includes(attempt.status))
  async function show(id: number) {
    if (open?.id === id) { setOpen(undefined); return }
    setLoading(id)
    try { setOpen(await api<AttemptDetail>(`/attempts/${id}`)) } finally { setLoading(undefined) }
  }
  return <section className="panel hub-card">
    {attempts.length ? <div className="table-scroll"><table className="hub-table">
      <thead><tr><th>{t('සිසුවා', 'Student')}</th><th>{t('පුහුණු පත්‍රය', 'Practice paper')}</th><th>{t('යැවූ දිනය', 'Submitted')}</th><th>{t('තත්ත්වය', 'Status')}</th><th>{t('ලකුණු', 'Score')}</th><th /></tr></thead>
      <tbody>{attempts.map(attempt => <PaperRow key={attempt.id} attempt={attempt} open={open?.id === attempt.id ? open : undefined} loading={loading === attempt.id}
        show={() => void show(attempt.id)} locale={locale} action={action} saved={async () => { await refresh(); setOpen(await api<AttemptDetail>(`/attempts/${attempt.id}`)) }} />)}</tbody>
    </table></div> : <Empty icon="check" title={t('තවම පිළිතුරු නැත', 'No answers yet')} />}
  </section>
}

function PaperRow({ attempt, open, loading, show, locale, action, saved }: {
  attempt: Workspace['attempts'][number]; open?: AttemptDetail; loading: boolean; show: () => void; locale: 'si' | 'en'; action: ReturnType<typeof useAction>; saved: () => Promise<void>
}) {
  const { t } = useLanguage()
  const tone = attempt.status === 'needs_review' ? 'gold' : ['reviewed', 'completed', 'graded'].includes(attempt.status) ? 'green' : 'blue'
  return <>
    <tr className={open ? 'open-row' : ''}>
      <td><strong>{attempt.studentName}</strong></td><td>{attempt.title}</td><td>{dateLabel(attempt.submittedAt, locale)}</td>
      <td><Pill tone={tone}>{attempt.status === 'needs_review' ? t('සමාලෝචනයට', 'To review') : t('ලකුණු කළා', 'Marked')}</Pill></td>
      <td>{attempt.score !== null ? `${attempt.score} / ${attempt.total}` : '—'}</td>
      <td className="row-actions"><Button variant={open ? 'outline' : 'primary'} disabled={loading} onClick={show}>{open ? t('වසන්න', 'Close') : t('විස්තර බලන්න', 'See details')}</Button></td>
    </tr>
    {open && <tr className="detail-row"><td colSpan={6}>
      <ol className="answer-review">{open.questions.map(question => <li key={question.id}>
        <strong>{question.prompt}</strong>
        <p>{question.response || t('ලිඛිත පිළිතුරක් නැත', 'No written answer')} {question.correct === true && <Pill tone="green">✓</Pill>}{question.correct === false && <Pill tone="red">✗</Pill>}</p>
        {typeof question.attachment === 'string' && question.attachment.startsWith('/api/') && <a className="text-link" href={question.attachment} target="_blank" rel="noreferrer">{t('ඡායාරූපය බලන්න', 'View photo')}</a>}
      </li>)}</ol>
      {open.status === 'needs_review' ? <form className="hub-form" onSubmit={event => {
        event.preventDefault()
        const values = new FormData(event.currentTarget)
        void action.run(async () => { await api(`/attempts/${open.id}/review`, 'POST', { score: Number(values.get('score')), feedback: values.get('feedback') }); await saved() })
      }}>
        <div className="grade-lesson">
          <Field label={t(`ලකුණු (උපරිම ${open.total})`, `Score (out of ${open.total})`)}><input name="score" type="number" min={0} max={open.total} step="0.01" defaultValue={open.score ?? ''} required /></Field>
          <Field label={t('ප්‍රතිචාරය', 'Feedback')}><input name="feedback" defaultValue={open.feedback ?? ''} required /></Field>
        </div>
        {action.feedback}
        <Button type="submit" disabled={action.busy}>{t('සමාලෝචනය සුරකින්න', 'Save review')}</Button>
      </form> : open.feedback && <Notice tone="info">{open.feedback}</Notice>}
    </td></tr>}
  </>
}
