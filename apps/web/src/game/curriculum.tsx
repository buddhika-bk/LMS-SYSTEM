import { useCallback, useEffect, useState, type ChangeEvent, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { api } from '../api'
import { useLanguage, type Translate } from '../language'
import { Button, dateLabel, Field, Icon, Notice } from '../ui'
import type { ImportResult, LevelCurriculum, MappingQuestion, MappingStatus } from './api'
import './game.css'

/** Official e-Thaksalawa Mathematics course pages listed in the architecture report (§9). */
const ETHAKSALAWA: Record<number, string> = {
  6: 'https://e-thaksalawa.moe.gov.lk/lcms/course/view.php?id=288', 7: 'https://e-thaksalawa.moe.gov.lk/lcms/course/view.php?id=451',
  8: 'https://e-thaksalawa.moe.gov.lk/lcms/course/view.php?id=531', 9: 'https://e-thaksalawa.moe.gov.lk/lcms/course/view.php?id=817',
  10: 'https://e-thaksalawa.moe.gov.lk/lcms/course/view.php?id=842', 11: 'https://e-thaksalawa.moe.gov.lk/lcms/course/view.php?id=799',
}

export function mappingLabel(t: Translate, status: MappingStatus | undefined) {
  return {
    draft: t('කෙටුම්පත', 'Draft'), submitted: t('සමාලෝචනයට', 'Awaiting review'),
    approved: t('අනුමතයි', 'Signed off'), changes_requested: t('වෙනස්කම් ඉල්ලා ඇත', 'Changes requested'),
  }[status ?? 'draft']
}

export function MappingChip({ status }: { status: MappingStatus | undefined }) {
  const { t } = useLanguage()
  const tone = { draft: 'muted', submitted: 'blue', approved: 'green', changes_requested: 'gold' }[status ?? 'draft']
  return <span className={`status ${tone}`}>{mappingLabel(t, status)}</span>
}

function checklistText(t: Translate, item: LevelCurriculum['checklist']['items'][number]) {
  switch (item.code) {
    case 'version': return t('විෂය නිර්දේශ අනුවාදය ඇතුළත් කරන්න.', 'Enter the curriculum version.')
    case 'edition': return t('පෙළපොත හෝ මොඩියුල සංස්කරණය ඇතුළත් කරන්න.', 'Enter the textbook or module edition.')
    case 'chapter': return t('පරිච්ඡේදය හෝ මාතෘකාව ඇතුළත් කරන්න.', 'Enter the chapter or topic.')
    case 'outcomes': return t('අවම වශයෙන් එක් ඉගෙනුම් ඵලයක් එක් කරන්න.', 'Add at least one learning outcome.')
    case 'pool': return t(`අනුමත බහුවරණ හෝ සංඛ්‍යා ප්‍රශ්න අවම වශයෙන් ${item.need}ක් සිතියම් කරන්න (දැනට ${item.have}).`, `Map at least ${item.need} approved choice or number questions (currently ${item.have}).`)
    case 'metadata': return t(`සිතියම් කළ ප්‍රශ්න ${item.count}කට තවම අපහසුතාව සහ ඉගෙනුම් ඵලය අවශ්‍යයි.`, `${item.count} mapped question(s) still need a difficulty and learning outcome.`)
    default: return item.message
  }
}

/** Curriculum mapping and sign-off for one level (report §9). */
export function CurriculumPanel({ levelId, grade, onChange }: { levelId: number; grade: number; onChange?: () => void }) {
  const { t, locale } = useLanguage()
  const [data, setData] = useState<LevelCurriculum>()
  const [form, setForm] = useState({ curriculumVersion: '', textbookEdition: '', chapter: '', outcomes: '' })
  const [notes, setNotes] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const url = `/teacher/game/levels/${levelId}/curriculum`

  const apply = useCallback((result: LevelCurriculum) => {
    setData(result)
    setForm({
      curriculumVersion: result.mapping.curriculumVersion ?? '', textbookEdition: result.mapping.textbookEdition ?? '',
      chapter: result.mapping.chapter ?? '', outcomes: result.mapping.learningOutcomes.join('\n'),
    })
  }, [])
  useEffect(() => { api<LevelCurriculum>(url).then(apply).catch(reason => setError(reason.message)) }, [url, apply])

  async function run(action: () => Promise<LevelCurriculum>) {
    setBusy(true)
    setError('')
    try { apply(await action()); setNotes(''); onChange?.() } catch (reason) { setError((reason as Error).message) } finally { setBusy(false) }
  }

  function save(event: FormEvent) {
    event.preventDefault()
    void run(() => api<LevelCurriculum>(url, 'PUT', {
      curriculumVersion: form.curriculumVersion || null, textbookEdition: form.textbookEdition || null, chapter: form.chapter || null,
      learningOutcomes: [...new Set(form.outcomes.split('\n').map(line => line.trim()).filter(Boolean))],
    }))
  }

  if (!data) return error ? <Notice>{error}</Notice> : <p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p>
  const set = (key: keyof typeof form) => (event: ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => setForm({ ...form, [key]: event.target.value })
  const { mapping, checklist } = data
  return <section className="panel curriculum-panel">
    <div className="section-title"><h2>{t('විෂය නිර්දේශ සිතියම්කරණය', 'Curriculum mapping')}</h2><MappingChip status={mapping.status} /></div>
    {error && <Notice>{error}</Notice>}
    {mapping.status === 'changes_requested' && mapping.notes && <Notice tone="info">{t('සමාලෝචකගේ සටහන', 'Reviewer note')}: {mapping.notes}</Notice>}
    {mapping.status === 'approved' && <Notice tone="success">{t(`${mapping.reviewedBy} විසින් ${dateLabel(mapping.reviewedAt, locale)} අනුමත කළා.`, `Signed off by ${mapping.reviewedBy} on ${dateLabel(mapping.reviewedAt, locale)}.`)}{mapping.notes ? ` “${mapping.notes}”` : ''}</Notice>}
    <form className="curriculum-form" onSubmit={save}>
      <Field label={t('විෂය නිර්දේශ අනුවාදය', 'Curriculum version')}><input maxLength={100} value={form.curriculumVersion} onChange={set('curriculumVersion')} placeholder={t('උදා: 2015 සංශෝධිත', 'e.g. 2015 revised')} /></Field>
      <Field label={t('පෙළපොත / මොඩියුල සංස්කරණය', 'Textbook or module edition')}><input maxLength={200} value={form.textbookEdition} onChange={set('textbookEdition')} /></Field>
      <Field label={t('පරිච්ඡේදය / මාතෘකාව', 'Chapter or topic')}><input maxLength={180} value={form.chapter} onChange={set('chapter')} /></Field>
      <Field label={t('ඉගෙනුම් ඵල (පේළියකට එකක්)', 'Learning outcomes (one per line)')}><textarea rows={3} value={form.outcomes} onChange={set('outcomes')} /></Field>
      <div className="form-actions">
        <Button type="submit" variant="outline" disabled={busy}>{t('සුරකින්න', 'Save')}</Button>
        {ETHAKSALAWA[grade] && <a className="text-link" href={ETHAKSALAWA[grade]} target="_blank" rel="noreferrer">{t(`e-තක්සලාව ${grade} ශ්‍රේණිය ↗`, `e-Thaksalawa Grade ${grade} ↗`)}</a>}
      </div>
      {['approved', 'submitted'].includes(mapping.status) && <p className="meta">{t('සුරැකීමෙන් මෙම සිතියම්කරණය නැවත කෙටුම්පතට යවයි.', 'Saving sends this mapping back to draft for a new review.')}</p>}
    </form>
    {checklist.items.length > 0
      ? <ul className="checklist">{checklist.items.map(item => <li key={item.code}><Icon name="alert" size={15} /> {checklistText(t, item)}</li>)}</ul>
      : ['draft', 'changes_requested'].includes(mapping.status) && <p className="meta ok"><Icon name="check" size={15} /> {t('සමාලෝචනය සඳහා සූදානම්.', 'Ready for review.')}</p>}
    <div className="form-actions">
      {['draft', 'changes_requested'].includes(mapping.status) && <Button disabled={busy || checklist.problems.length > 0} onClick={() => void run(() => api<LevelCurriculum>(`${url}/submit`, 'POST', {}))}>{t('සමාලෝචනයට යවන්න', 'Submit for sign-off')}</Button>}
      {mapping.status === 'submitted' && !data.canReview && <p className="meta">{t(`${mapping.submittedBy} විසින් යවා ඇත. වෙනත් ගුරුවරයෙකු හෝ පරිපාලකයෙකු අනුමත කළ යුතුය.`, `Submitted by ${mapping.submittedBy}. Another teacher or an administrator must sign it off.`)}</p>}
    </div>
    {data.canReview && <div className="review-box">
      <Field label={t('සමාලෝචන සටහන', 'Review note')}><textarea rows={2} maxLength={2000} value={notes} onChange={event => setNotes(event.target.value)} /></Field>
      <div className="form-actions">
        <Button disabled={busy} onClick={() => void run(() => api<LevelCurriculum>(`${url}/review`, 'POST', { decision: 'approve', notes: notes || null }))}>{t('අනුමත කරන්න', 'Sign off')}</Button>
        <Button variant="outline" disabled={busy || !notes.trim()} onClick={() => void run(() => api<LevelCurriculum>(`${url}/review`, 'POST', { decision: 'request_changes', notes }))}>{t('වෙනස්කම් ඉල්ලන්න', 'Request changes')}</Button>
      </div>
    </div>}
    {!data.signoffRequired && <p className="meta">{t('මෙම ස්ථාපනයේ අනුමැතිය නොමැතිව පළ කිරීමට ඉඩ දී ඇත.', 'This installation allows publishing without sign-off.')}</p>}
    {data.history.length > 0 && <details className="history"><summary>{t('ඉතිහාසය', 'History')}</summary>
      <ul>{data.history.map((row, index) => <li key={index}>{row.action.replace('_', ' ')} · {row.actor ?? '—'} · {dateLabel(row.at, locale)}</li>)}</ul></details>}
  </section>
}

/** Inline difficulty / learning outcome tagging for a mapped question. */
export function QuestionTags({ question, onSaved }: { question: MappingQuestion; onSaved: () => void }) {
  const { t } = useLanguage()
  const [open, setOpen] = useState(false)
  const [difficulty, setDifficulty] = useState(String(question.difficulty ?? ''))
  const [outcome, setOutcome] = useState(question.learningOutcome ?? '')
  const [error, setError] = useState('')
  const missing = !question.difficulty || !question.learningOutcome
  async function save(event: FormEvent) {
    event.preventDefault()
    setError('')
    try { await api(`/teacher/game/questions/${question.id}/metadata`, 'PATCH', { difficulty: Number(difficulty), learningOutcome: outcome }); setOpen(false); onSaved() }
    catch (reason) { setError((reason as Error).message) }
  }
  if (!open) return <span className="tags">
    {missing ? <span className="status gold">{t('ටැග් අවශ්‍යයි', 'Needs tags')}</span>
      : <span className="tag-text">{t(`අපහසුතාව ${question.difficulty}`, `Difficulty ${question.difficulty}`)} · {question.learningOutcome}</span>}
    <Button variant="text" onClick={() => setOpen(true)}>{t('ටැග් කරන්න', 'Tag')}</Button>
  </span>
  return <form className="tag-form" onSubmit={save}>
    <select required aria-label={t('අපහසුතාව', 'Difficulty')} value={difficulty} onChange={event => setDifficulty(event.target.value)}>
      <option value="">{t('අපහසුතාව', 'Difficulty')}</option>{[1, 2, 3, 4, 5].map(value => <option key={value} value={value}>{value}</option>)}</select>
    <input required maxLength={255} aria-label={t('ඉගෙනුම් ඵලය', 'Learning outcome')} placeholder={t('ඉගෙනුම් ඵලය', 'Learning outcome')} value={outcome} onChange={event => setOutcome(event.target.value)} />
    <Button type="submit">{t('සුරකින්න', 'Save')}</Button>
    <Button variant="text" onClick={() => setOpen(false)}>{t('අවලංගු', 'Cancel')}</Button>
    {error && <span className="meta">{error}</span>}
  </form>
}

const TEMPLATE = 'topic,type,prompt,options,answer,explanation,marks,difficulty,learning_outcome\n'
  + 'numbers,number,25 + 14,,39,Add the ones then the tens,1,1,Add two-digit whole numbers\n'
  + 'geometry,choice,How many degrees in a right angle?,45|90|180,90,,1,1,Identify right angles\n'

/** CSV import of draft questions with a validating preview (roadmap phase 8). */
export function QuestionImport() {
  const { t } = useLanguage()
  const [csv, setCsv] = useState('')
  const [result, setResult] = useState<ImportResult>()
  const [approved, setApproved] = useState<number[]>([])
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  async function send(dryRun: boolean) {
    setBusy(true)
    setError('')
    setApproved([])
    try { setResult(await api<ImportResult>('/teacher/game/question-imports', 'POST', { csv, dryRun })) }
    catch (reason) { setError((reason as Error).message) } finally { setBusy(false) }
  }
  async function approveAll() {
    if (!result) return
    setBusy(true)
    try { setApproved((await api<{ approved: number[] }>('/teacher/game/question-imports/approve', 'POST', { questionIds: result.created })).approved) }
    catch (reason) { setError((reason as Error).message) } finally { setBusy(false) }
  }
  function readFile(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0]
    if (file) void file.text().then(text => { setCsv(text); setResult(undefined) })
  }
  const template = `data:text/csv;charset=utf-8,${encodeURIComponent(TEMPLATE)}`

  return <>
    <Link className="text-link back-link" to="/game/manage"><Icon name="back" size={18} />{t(' ක්‍රීඩා කළමනාකරණය', ' Game management')}</Link>
    <h1 className="import-title">{t('ප්‍රශ්න ආනයනය', 'Import questions')}</h1>
    <p className="meta">{t('CSV ගොනුවකින් කෙටුම්පත් ප්‍රශ්න එකතු කරන්න. ඒවා ක්‍රීඩාවේ භාවිත කිරීමට පෙර ඔබ අනුමත කළ යුතුය. මාතෘකාවට slug හෝ නිවැරදි මාතෘකා නාමය භාවිත කරන්න; බහුවරණ විකල්ප | මඟින් වෙන් කරන්න.', 'Add draft questions from a CSV file. You approve them before Game Mode can use them. Use the topic slug or exact title, and separate choice options with |.')}</p>
    {error && <Notice>{error}</Notice>}
    <div className="panel import-panel">
      <div className="form-actions">
        <label className="button outline upload-label">{t('CSV ගොනුව තෝරන්න', 'Choose CSV file')}<input type="file" accept=".csv,text/csv" onChange={readFile} /></label>
        <a className="text-link" href={template} download="game-questions-template.csv">{t('සැකිල්ල බාගන්න', 'Download template')}</a>
      </div>
      <Field label={t('හෝ CSV මෙහි අලවන්න', 'Or paste CSV here')}><textarea rows={8} value={csv} onChange={event => { setCsv(event.target.value); setResult(undefined) }} spellCheck={false} /></Field>
      <div className="form-actions">
        <Button variant="outline" disabled={busy || !csv.trim()} onClick={() => void send(true)}>{t('පරීක්ෂා කරන්න', 'Check file')}</Button>
        <Button disabled={busy || !result?.valid || result.created.length > 0} onClick={() => void send(false)}>{t('කෙටුම්පත් ලෙස ආනයනය කරන්න', 'Import as drafts')}</Button>
      </div>
    </div>
    {result && <div className="panel import-panel">
      {result.errors.length > 0
        ? <><Notice>{t(`දෝෂ ${result.errors.length}ක් හමු විය. කිසිවක් ආනයනය කර නැත.`, `${result.errors.length} problem(s) found. Nothing was imported.`)}</Notice>
          <ul className="checklist">{result.errors.map(item => <li key={`${item.line}${item.message}`}><strong>{t(`පේළිය ${item.line}`, `Line ${item.line}`)}</strong>: {item.message}</li>)}</ul></>
        : result.created.length > 0
          ? <><Notice tone="success">{t(`කෙටුම්පත් ප්‍රශ්න ${result.created.length}ක් එකතු කළා.`, `${result.created.length} draft question(s) added.`)}</Notice>
            {approved.length > 0 ? <Notice tone="success">{t(`ප්‍රශ්න ${approved.length}ක් අනුමත කළා. දැන් ඒවා මට්ටම්වලට සිතියම් කළ හැක.`, `${approved.length} question(s) approved. You can now map them to levels.`)}</Notice>
              : <Button disabled={busy} onClick={() => void approveAll()}>{t('මා ඒවා සමාලෝචනය කළා — සියල්ල අනුමත කරන්න', 'I have reviewed them — approve all')}</Button>}</>
          : <><Notice tone="success">{t(`පේළි ${result.rows}ම වලංගුයි.`, `All ${result.rows} row(s) are valid.`)}</Notice>
            <table className="level-table"><thead><tr><th scope="col">#</th><th scope="col">{t('මාතෘකාව', 'Topic')}</th><th scope="col">{t('ප්‍රශ්නය', 'Prompt')}</th><th scope="col">{t('පිළිතුර', 'Answer')}</th><th scope="col">{t('අපහසුතාව', 'Difficulty')}</th><th scope="col">{t('ඉගෙනුම් ඵලය', 'Outcome')}</th></tr></thead>
              <tbody>{result.preview.map(row => <tr key={row.line}><td>{row.line}</td><td>{row.topicTitle}</td><td>{row.prompt}</td><td>{row.answer}</td><td>{row.difficulty}</td><td>{row.learningOutcome}</td></tr>)}</tbody></table>
            {result.rows > result.preview.length && <p className="meta">{t(`පළමු ${result.preview.length} පෙන්වයි.`, `Showing the first ${result.preview.length}.`)}</p>}</>}
    </div>}
  </>
}
