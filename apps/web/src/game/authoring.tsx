import { useCallback, useEffect, useMemo, useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { api } from '../api'
import { useLanguage } from '../language'
import { Button, Field, Icon, Notice, PageTitle, Status } from '../ui'
import type { AuthoredQuestion, AuthoringGrades, AuthoringLessons, QuestionFormat } from './api'
import { FormattedInput, RichText } from './richtext'
import './game.css'

type Draft = {
  id: number | null; format: QuestionFormat; prompt: string; promptEn: string
  options: string[]; optionsEn: string[]; correct: number | null; answer: string
  explanation: string; explanationEn: string; difficulty: string; learningOutcome: string
}

const EMPTY: Draft = {
  id: null, format: 'mcq', prompt: '', promptEn: '', options: ['', '', '', ''], optionsEn: ['', '', '', ''],
  correct: null, answer: '', explanation: '', explanationEn: '', difficulty: '1', learningOutcome: '',
}
const LETTERS = ['A', 'B', 'C', 'D']

/**
 * Teachers write bilingual game questions: choose a grade, then a textbook lesson (level and chapter),
 * then enter the question in Sinhala and English with four options A–D (or True/False, or a numeric answer).
 * Questions are saved as drafts; the author approves them before students can see them.
 */
export function QuestionAuthoring() {
  const { t, locale } = useLanguage()
  const [grades, setGrades] = useState<AuthoringGrades['grades']>()
  const [grade, setGrade] = useState<number>()
  const [lessons, setLessons] = useState<AuthoringLessons>()
  const [lesson, setLesson] = useState('')
  const [topicId, setTopicId] = useState('')
  const [questions, setQuestions] = useState<AuthoredQuestion[]>([])
  const [draft, setDraft] = useState<Draft>(EMPTY)
  const [selected, setSelected] = useState<Set<number>>(new Set())
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)

  const title = useCallback((si: string, en: string | null) => locale === 'en' && en ? en : si, [locale])

  useEffect(() => {
    api<AuthoringGrades>('/teacher/game/authoring').then(result => {
      setGrades(result.grades)
      setGrade(result.grades.find(item => item.world)?.grade)
    }).catch(reason => setError(reason.message))
  }, [])

  const worldId = grades?.find(item => item.grade === grade)?.world?.id
  const loadLessons = useCallback(async () => {
    if (!worldId) { setLessons(undefined); return }
    const result = await api<AuthoringLessons>(`/teacher/game/authoring/worlds/${worldId}`)
    setLessons(result)
    setLesson(current => current && result.levels.some(level => current.startsWith(`${level.id}:`)) ? current
      : result.levels[0] ? `${result.levels[0].id}:${result.levels[0].chapters[0]?.topicId ?? 0}` : '')
  }, [worldId])
  useEffect(() => { loadLessons().catch(reason => setError(reason.message)) }, [loadLessons])

  const [levelId, chapterId] = lesson.split(':').map(Number)
  const level = lessons?.levels.find(item => item.id === levelId)
  const chapter = level?.chapters.find(item => item.topicId === chapterId)
  const activeTopic = chapter ? chapter.topicId : Number(topicId) || 0

  const loadQuestions = useCallback(async () => {
    if (!levelId) { setQuestions([]); return }
    const query = chapterId ? `?topicId=${chapterId}` : ''
    const result = await api<{ questions: AuthoredQuestion[] }>(`/teacher/game/authoring/levels/${levelId}/questions${query}`)
    setQuestions(result.questions)
    setSelected(new Set())
  }, [levelId, chapterId])
  useEffect(() => { loadQuestions().catch(reason => setError(reason.message)) }, [loadQuestions])
  useEffect(() => { setDraft(EMPTY); setNotice('') }, [lesson])

  const myDrafts = useMemo(() => questions.filter(question => question.mine && question.status === 'draft'), [questions])

  function update<K extends keyof Draft>(key: K, value: Draft[K]) {
    setDraft(current => ({ ...current, [key]: value }))
  }
  function setOption(list: 'options' | 'optionsEn', index: number, value: string) {
    setDraft(current => ({ ...current, [list]: current[list].map((item, i) => i === index ? value : item) }))
  }
  function edit(question: AuthoredQuestion) {
    setDraft({
      id: question.id, format: question.format, prompt: question.prompt, promptEn: question.promptEn ?? '',
      options: question.format === 'mcq' ? [...question.options] : ['', '', '', ''],
      optionsEn: question.format === 'mcq' ? [...question.optionsEn] : ['', '', '', ''],
      correct: question.correct, answer: question.format === 'numeric' ? question.answer : '',
      explanation: question.explanation ?? '', explanationEn: question.explanationEn ?? '',
      difficulty: question.difficulty ? String(question.difficulty) : '', learningOutcome: question.learningOutcome ?? '',
    })
    setNotice('')
    document.getElementById('question-form')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }

  async function save(event: FormEvent) {
    event.preventDefault()
    if (!level) return
    setBusy(true)
    setError('')
    setNotice('')
    const body = {
      topicId: activeTopic, format: draft.format, prompt: draft.prompt, promptEn: draft.promptEn,
      options: draft.options, optionsEn: draft.optionsEn, correct: draft.correct, answer: draft.answer,
      explanation: draft.explanation, explanationEn: draft.explanationEn,
      difficulty: draft.difficulty || null, learningOutcome: draft.learningOutcome,
    }
    try {
      const path = `/teacher/game/authoring/levels/${level.id}/questions`
      const result = draft.id
        ? await api<{ questions: AuthoredQuestion[] }>(`${path}/${draft.id}`, 'PUT', body)
        : await api<{ questions: AuthoredQuestion[] }>(path, 'POST', body)
      setQuestions(result.questions)
      setNotice(draft.id ? t('ප්‍රශ්නය යාවත්කාලීන කළා.', 'Question updated.') : t('ප්‍රශ්නය කෙටුම්පතක් ලෙස සුරැකිණි. සිසුන්ට පෙන්වීමට පෙර එය අනුමත කරන්න.', 'Question saved as a draft. Approve it before students can see it.'))
      setDraft(current => ({ ...EMPTY, format: current.format, difficulty: current.difficulty }))
      await loadLessons()
    } catch (reason) { setError((reason as Error).message) } finally { setBusy(false) }
  }

  async function approve(ids: number[]) {
    setBusy(true)
    setError('')
    try {
      const result = await api<{ approved: number[]; skipped: number[] }>('/teacher/game/question-imports/approve', 'POST', { questionIds: ids })
      setNotice(t(`ප්‍රශ්න ${result.approved.length} ක් අනුමත කළා.`, `Approved ${result.approved.length} question${result.approved.length === 1 ? '' : 's'}.`))
      await Promise.all([loadQuestions(), loadLessons()])
    } catch (reason) { setError((reason as Error).message) } finally { setBusy(false) }
  }

  function toggle(id: number) {
    const next = new Set(selected)
    if (next.has(id)) next.delete(id)
    else next.add(id)
    setSelected(next)
  }

  if (!grades) return error ? <Notice>{error}</Notice> : <p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p>
  const formatLabel = (format: QuestionFormat) => format === 'mcq' ? t('බහුවරණ', 'Multiple choice') : format === 'true_false' ? t('සත්‍ය / අසත්‍ය', 'True / False') : t('සංඛ්‍යාත්මක පිළිතුර', 'Numeric answer')
  const difficultyLabel = (value: number | null) => value === 1 ? t('පහසු', 'Easy') : value === 2 ? t('මධ්‍යම', 'Medium') : value === 3 ? t('අසීරු', 'Hard') : ''
  const correctText = (question: AuthoredQuestion) => question.format === 'numeric' ? question.answer
    : question.correct === null ? '—'
      : `${question.format === 'mcq' ? LETTERS[question.correct] + ' · ' : ''}${locale === 'en' && question.optionsEn[question.correct] ? question.optionsEn[question.correct] : question.options[question.correct]}`

  return <>
    <Link className="text-link back-link" to="/game/manage"><Icon name="back" size={18} /> {t('ක්‍රීඩා කළමනාකරණය', 'Game management')}</Link>
    <PageTitle title={t('ක්‍රීඩා ප්‍රශ්න ලියන්න', 'Write game questions')}
      description={t('ශ්‍රේණිය හා පාඩම තෝරා, ප්‍රශ්නය සිංහලෙන් හා ඉංග්‍රීසියෙන් ඇතුළත් කරන්න.', 'Choose a grade and lesson, then enter the question in Sinhala and English.')} />
    {error && <Notice>{error}</Notice>}
    {notice && <Notice tone="success">{notice}</Notice>}

    <section className="panel authoring-pickers" aria-label={t('ශ්‍රේණිය හා පාඩම', 'Grade and lesson')}>
      <Field label={t('ශ්‍රේණිය', 'Grade')}>
        <select value={grade ?? ''} onChange={event => { setGrade(Number(event.target.value)); setLesson('') }}>
          {grades.map(item => <option key={item.grade} value={item.grade} disabled={!item.world}>
            {t(`${item.grade} ශ්‍රේණිය`, `Grade ${item.grade}`)}{item.world ? '' : t(' (ලෝකයක් නැත)', ' (no world yet)')}</option>)}
        </select>
      </Field>
      <Field label={t('පාඩම (මට්ටම)', 'Lesson (level)')}>
        <select value={lesson} onChange={event => setLesson(event.target.value)} disabled={!lessons?.levels.length}>
          {lessons?.levels.flatMap(item => item.chapters.length
            ? item.chapters.map(part => <option key={`${item.id}:${part.topicId}`} value={`${item.id}:${part.topicId}`}>
              {t(`මට්ටම ${item.number} · පාඩම ${part.chapterNumber ?? ''}: ${part.title}`, `Level ${item.number} · Chapter ${part.chapterNumber ?? ''}: ${part.titleEn ?? part.title}`)}</option>)
            : [<option key={`${item.id}:0`} value={`${item.id}:0`}>{t(`මට්ටම ${item.number} · ${item.title}`, `Level ${item.number} · ${title(item.title, item.titleEn)}`)}</option>])}
        </select>
      </Field>
      {level && !level.chapters.length && <Field label={t('මාතෘකාව', 'Topic')}>
        <select value={topicId} onChange={event => setTopicId(event.target.value)}>
          <option value="">{t('මාතෘකාවක් තෝරන්න', 'Choose a topic')}</option>
          {lessons?.topics.map(item => <option key={item.id} value={item.id}>{title(item.title, item.titleEn)}</option>)}
        </select>
      </Field>}
      {level && <p className="meta authoring-pool">
        <Status value={level.status} /> {t(`සක්‍රිය අනුමත ප්‍රශ්න ${level.poolSize} / අවශ්‍ය ${level.questionCount} · අනුමත නොකළ කෙටුම්පත් ${level.drafts}`,
          `${level.poolSize} approved of ${level.questionCount} needed · ${level.drafts} draft${level.drafts === 1 ? '' : 's'} awaiting approval`)}
        {' · '}<Link className="text-link" to={`/game/manage/levels/${level.id}`}>{t('මට්ටමේ ප්‍රශ්න සංචිතය', 'Level question pool')}</Link>
      </p>}
      {!worldId && <Notice tone="info">{t('මෙම ශ්‍රේණියට ක්‍රීඩා ලෝකයක් තවම නැත. පරිපාලකයෙකුට එය සෑදිය හැක.', 'There is no game world for this grade yet. An administrator can create it.')}</Notice>}
    </section>

    {level && <div className="management-grid authoring-grid">
      <form id="question-form" className="panel action-panel authoring-form" onSubmit={event => void save(event)}>
        <div className="section-title"><h2>{draft.id ? t('ප්‍රශ්නය සංස්කරණය', 'Edit question') : t('නව ප්‍රශ්නයක්', 'New question')}</h2>
          {draft.id && <Button type="button" variant="text" onClick={() => setDraft(EMPTY)}>{t('අවලංගු කරන්න', 'Cancel')}</Button>}</div>

        <fieldset className="format-choice"><legend>{t('ප්‍රශ්න වර්ගය', 'Question type')}</legend>
          {(['mcq', 'true_false', 'numeric'] as QuestionFormat[]).map(format => <label key={format} className={draft.format === format ? 'selected' : ''}>
            <input type="radio" name="format" checked={draft.format === format} onChange={() => setDraft(current => ({ ...current, format, correct: null }))} />{formatLabel(format)}
          </label>)}
        </fieldset>

        <FormattedInput label={t('ප්‍රශ්නය (සිංහල)', 'Question (Sinhala)')} lang="si" required value={draft.prompt} onChange={value => update('prompt', value)} />
        <FormattedInput label={t('ප්‍රශ්නය (ඉංග්‍රීසි)', 'Question (English)')} lang="en" required value={draft.promptEn} onChange={value => update('promptEn', value)} />
        {(draft.prompt || draft.promptEn) && <div className="authoring-preview" aria-label={t('පෙරදසුන', 'Preview')}>
          <span className="meta">{t('සිසුන්ට පෙනෙන ආකාරය', 'How students see it')}</span>
          {draft.prompt && <RichText as="p" text={draft.prompt} />}{draft.promptEn && <RichText as="p" text={draft.promptEn} />}
        </div>}

        {draft.format === 'mcq' && <fieldset className="answer-options"><legend>{t('පිළිතුරු විකල්ප — නිවැරදි පිළිතුර තෝරන්න', 'Answer options — select the correct one')}</legend>
          {LETTERS.map((letter, index) => <div key={letter} className={`answer-option ${draft.correct === index ? 'correct' : ''}`}>
            <label className="correct-pick"><input type="radio" name="correct" checked={draft.correct === index} onChange={() => update('correct', index)} />
              <span>{t(`විකල්පය ${letter}`, `Answer Option ${letter}`)}</span>{draft.correct === index && <small>{t('නිවැරදියි', 'Correct')}</small>}</label>
            <input lang="si" aria-label={t(`විකල්පය ${letter} (සිංහල)`, `Option ${letter} (Sinhala)`)} placeholder={t('සිංහල', 'Sinhala')} maxLength={300} value={draft.options[index]} onChange={event => setOption('options', index, event.target.value)} />
            <input lang="en" aria-label={t(`විකල්පය ${letter} (ඉංග්‍රීසි)`, `Option ${letter} (English)`)} placeholder={t('ඉංග්‍රීසි', 'English')} maxLength={300} value={draft.optionsEn[index]} onChange={event => setOption('optionsEn', index, event.target.value)} />
          </div>)}
          <small className="meta">{t('සිසුන්ට විකල්ප අහඹු පිළිවෙළකට පෙන්වයි.', 'Students see the options in a random order.')}</small>
        </fieldset>}

        {draft.format === 'true_false' && <fieldset className="answer-options"><legend>{t('නිවැරදි පිළිතුර', 'Correct answer')}</legend>
          <div className="tf-choice">{[t('සත්‍යයි', 'True'), t('අසත්‍යයි', 'False')].map((label, index) => <label key={index} className={draft.correct === index ? 'selected' : ''}>
            <input type="radio" name="correct" checked={draft.correct === index} onChange={() => update('correct', index)} />{label}</label>)}</div>
        </fieldset>}

        {draft.format === 'numeric' && <Field label={t('නිවැරදි පිළිතුර', 'Correct answer')}>
          <input inputMode="decimal" maxLength={60} value={draft.answer} onChange={event => update('answer', event.target.value)} placeholder="12, 0.75, 3/4, -4" />
          <small className="meta">{t('සමාන අගයන් (උදා. 0.5 හා 1/2) නිවැරදි ලෙස ගැනේ.', 'Equivalent values (for example 0.5 and 1/2) are marked correct.')}</small>
        </Field>}

        <details className="authoring-more">
          <summary>{t('පැහැදිලි කිරීම හා අමතර තොරතුරු (විකල්ප)', 'Explanation and extra details (optional)')}</summary>
          <FormattedInput label={t('පැහැදිලි කිරීම (සිංහල)', 'Explanation (Sinhala)')} lang="si" rows={2} maxLength={2500} value={draft.explanation} onChange={value => update('explanation', value)} />
          <FormattedInput label={t('පැහැදිලි කිරීම (ඉංග්‍රීසි)', 'Explanation (English)')} lang="en" rows={2} maxLength={2500} value={draft.explanationEn} onChange={value => update('explanationEn', value)} />
          <div className="authoring-row">
            <Field label={t('අපහසුතාව', 'Difficulty')}><select value={draft.difficulty} onChange={event => update('difficulty', event.target.value)}>
              <option value="">{t('සඳහන් කර නැත', 'Not set')}</option><option value="1">{t('පහසු', 'Easy')}</option><option value="2">{t('මධ්‍යම', 'Medium')}</option><option value="3">{t('අසීරු', 'Hard')}</option></select></Field>
            <Field label={t('ඉගෙනුම් ඵලය', 'Learning outcome')}><input maxLength={255} value={draft.learningOutcome} onChange={event => update('learningOutcome', event.target.value)} /></Field>
          </div>
        </details>

        <Button type="submit" disabled={busy || (!chapter && !activeTopic)}>{draft.id ? t('වෙනස්කම් සුරකින්න', 'Save changes') : t('කෙටුම්පතක් ලෙස සුරකින්න', 'Save as draft')}</Button>
      </form>

      <section className="panel action-panel">
        <div className="section-title"><h2>{t(`මෙම පාඩමේ ප්‍රශ්න (${questions.length})`, `Questions in this lesson (${questions.length})`)}</h2></div>
        {myDrafts.length > 0 && <div className="mapping-toolbar">
          <Button variant="outline" disabled={busy} onClick={() => setSelected(new Set(myDrafts.map(item => item.id)))}>{t(`මගේ කෙටුම්පත් ${myDrafts.length} ම තෝරන්න`, `Select my ${myDrafts.length} drafts`)}</Button>
          <Button disabled={busy || !selected.size} onClick={() => void approve([...selected])}>{t(`තෝරාගත් ${selected.size} අනුමත කරන්න`, `Approve ${selected.size} selected`)}</Button>
        </div>}
        {myDrafts.length > 0 && <p className="meta">{t('අනුමත කිරීමට පෙර එක් එක් ප්‍රශ්නය, පිළිතුර හා පරිවර්තනය පරීක්ෂා කරන්න.', 'Check each question, its answer and its translation before approving.')}</p>}
        {questions.length === 0 ? <p className="meta">{t('තවම ප්‍රශ්න නැත. වම් පසින් පළමු ප්‍රශ්නය ලියන්න.', 'No questions yet. Write the first one in the form.')}</p>
          : <ol className="authored-list">{questions.map(question => <li key={question.id} className={question.active ? '' : 'inactive'}>
            {question.mine && question.status === 'draft' && <input type="checkbox" aria-label={t('අනුමත කිරීමට තෝරන්න', 'Select to approve')} checked={selected.has(question.id)} onChange={() => toggle(question.id)} />}
            <div className="row-copy">
              <RichText as="strong" text={locale === 'en' && question.promptEn ? question.promptEn : question.prompt} />
              {question.promptEn && <RichText as="p" className="meta authored-alt" text={locale === 'en' ? question.prompt : question.promptEn} />}
              <p className="meta">{formatLabel(question.format)}{question.difficulty ? ` · ${difficultyLabel(question.difficulty)}` : ''} · {t('නිවැරදි', 'Correct')}: <strong>{correctText(question)}</strong>
                {question.authorName && !question.mine ? ` · ${question.authorName}` : ''}</p>
            </div>
            <div className="authored-actions"><Status value={question.status} />
              {question.mine && question.status === 'draft' && <Button variant="text" onClick={() => edit(question)}>{t('සංස්කරණය', 'Edit')}</Button>}</div>
          </li>)}</ol>}
      </section>
    </div>}
  </>
}
