import { useCallback, useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { api } from '../api'
import { useLanguage } from '../language'
import { Button, Field, Icon, Notice, PageTitle, Status } from '../ui'
import type { LevelMapping } from './api'
import { CurriculumPanel, QuestionTags } from './curriculum'
import './game.css'

/** Map approved questions from the question bank to one level (report §7, §17). */
export function LevelQuestionMapping() {
  const { t } = useLanguage()
  const { id } = useParams()
  const [data, setData] = useState<LevelMapping>()
  const [topic, setTopic] = useState('')
  const [selected, setSelected] = useState<Set<number>>(new Set())
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const path = `/teacher/game/levels/${Number(id)}/questions`
  const load = useCallback(() => api<LevelMapping>(path + (topic ? `?topicId=${topic}` : '')).then(setData).catch(reason => setError(reason.message)), [path, topic])
  useEffect(() => { void load() }, [load])

  async function run(action: () => Promise<LevelMapping>) {
    setBusy(true)
    setError('')
    try { setData(await action()); setSelected(new Set()) } catch (reason) { setError((reason as Error).message) } finally { setBusy(false) }
  }
  function toggle(questionId: number) {
    const next = new Set(selected)
    if (next.has(questionId)) next.delete(questionId)
    else next.add(questionId)
    setSelected(next)
  }

  if (!data) return error ? <Notice>{error}</Notice> : <p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p>
  const { level, world } = data
  const enough = level.poolSize >= level.questionCount
  const typeLabel = (type: string) => type === 'choice' ? t('බහුවරණ', 'Choice') : t('සංඛ්‍යා', 'Number')
  return <>
    <Link className="text-link back-link" to={`/game/manage/${world.id}`}><Icon name="back" size={18} /> {world.name}</Link>
    <PageTitle title={`${t(`මට්ටම ${level.number}`, `Level ${level.number}`)} · ${level.title}`} description={t('ප්‍රශ්න බැංකුවෙන් අනුමත ප්‍රශ්න තෝරන්න.', 'Choose approved questions from the question bank.')}>
      <Status value={level.status} />
    </PageTitle>
    {error && <Notice>{error}</Notice>}
    {/* Remounts (and re-checks) whenever mapped questions or their tags change. */}
    <CurriculumPanel key={data.mapped.map(item => `${item.id}:${item.active}:${item.difficulty}:${item.learningOutcome}`).join('|')} levelId={level.id} grade={world.grade} />
    <Notice tone={enough ? 'success' : 'info'}>{t(
      `සක්‍රිය සංචිතය ${level.poolSize} / අවශ්‍ය ${level.questionCount} (ඉලක්කය ${level.poolTarget}+). සිසුවා ආරම්භ කරන විට ප්‍රශ්න අහඹු ලෙස තෝරා ගනී.`,
      `Active pool ${level.poolSize} of ${level.questionCount} needed (aim for ${level.poolTarget}+). Questions are drawn at random when a student starts.`)}</Notice>
    <div className="management-grid">
      <section className="panel action-panel">
        <div className="section-title"><h2>{t(`සිතියම් කළ ප්‍රශ්න (${data.mapped.length})`, `Mapped questions (${data.mapped.length})`)}</h2></div>
        {data.mapped.length === 0 ? <p className="meta">{t('තවම ප්‍රශ්න නැත.', 'No questions yet.')}</p> : <ul className="mapping-list">{data.mapped.map(question => <li key={question.id} className={question.active ? '' : 'inactive'}>
          <div className="row-copy"><strong className="preserve">{question.prompt}</strong>
            <p>{question.topicTitle} · {typeLabel(question.type)} · {t(`ලකුණු ${question.marks}`, `${question.marks} mark`)}{question.eligible ? '' : ` · ${t('සුදුසු නොවේ', 'Not eligible')}`}{question.active ? '' : ` · ${t('අක්‍රියයි', 'Inactive')}`}</p>
            <QuestionTags key={`${question.id}-${question.difficulty}-${question.learningOutcome}`} question={question} onSaved={() => void load()} /></div>
          <Button variant="text" disabled={busy} onClick={() => void run(() => api<LevelMapping>(`${path}/${question.id}`, 'PATCH', { active: !question.active }))}>
            {question.active ? t('අක්‍රිය කරන්න', 'Deactivate') : t('සක්‍රිය කරන්න', 'Activate')}</Button>
        </li>)}</ul>}
      </section>
      <section className="panel action-panel">
        <div className="section-title"><h2>{t('එක් කළ හැකි ප්‍රශ්න', 'Questions you can add')}</h2></div>
        <div className="mapping-toolbar">
          <Field label={t('මාතෘකාව', 'Topic')}><select value={topic} onChange={event => setTopic(event.target.value)}>
            <option value="">{t('සියල්ල', 'All topics')}</option>{data.topics.map(item => <option key={item.id} value={item.id}>{item.title}</option>)}</select></Field>
          <Button variant="outline" disabled={!data.candidates.length} onClick={() => setSelected(new Set(data.candidates.map(item => item.id)))}>{t('සියල්ල තෝරන්න', 'Select all')}</Button>
          <Button disabled={!selected.size || busy} onClick={() => void run(() => api<LevelMapping>(path, 'POST', { questionIds: [...selected] }))}>
            {t(`තෝරාගත් ${selected.size} එක් කරන්න`, `Add ${selected.size} selected`)}</Button>
        </div>
        {data.candidates.length === 0
          ? <p className="meta">{t(`${world.grade} ශ්‍රේණියේ අනුමත බහුවරණ හෝ සංඛ්‍යා ප්‍රශ්න තවත් නැත. ප්‍රශ්න බැංකුවෙන් එක් කර අනුමත කරන්න.`, `No more approved choice or number questions for Grade ${world.grade}. Add and approve them in the Question bank.`)}</p>
          : <ul className="mapping-list">{data.candidates.map(question => <li key={question.id}><label className="mapping-pick">
            <input type="checkbox" checked={selected.has(question.id)} onChange={() => toggle(question.id)} />
            <div className="row-copy"><strong className="preserve">{question.prompt}</strong><p>{question.topicTitle} · {typeLabel(question.type)}</p></div>
          </label></li>)}</ul>}
      </section>
    </div>
  </>
}
