import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { api } from '../api'
import { useLanguage } from '../language'
import { dateLabel, Empty, Field, Icon, Notice, PageTitle } from '../ui'
import type { GameReport } from './api'
import './game.css'

const percent = (value: number | null | undefined) => value === null || value === undefined ? '—' : `${Math.round(value)}%`

/** Teacher/admin Game Mode report for one grade world (report §17). */
export function GameReports() {
  const { t, locale } = useLanguage()
  const [params, setParams] = useSearchParams()
  const [data, setData] = useState<GameReport>()
  const [error, setError] = useState('')
  const worldId = params.get('world')
  useEffect(() => {
    setData(undefined)
    api<GameReport>(`/teacher/game/reports${worldId ? `?worldId=${Number(worldId)}` : ''}`).then(setData).catch(reason => setError(reason.message))
  }, [worldId])

  if (error) return <Notice>{error}</Notice>
  if (!data) return <p role="status">{t('පූරණය වෙමින්…', 'Loading…')}</p>
  return <>
    <Link className="text-link back-link" to="/game/manage"><Icon name="back" size={18} />{t(' ක්‍රීඩා කළමනාකරණය', ' Game management')}</Link>
    <PageTitle title={t('ක්‍රීඩා වාර්තා', 'Game reports')} description={t('ඔබේ පන්තිවල සිසුන්ගේ ප්‍රගතිය, මට්ටම් සමත් අනුපාත සහ මාතෘකා හිඩැස්.', 'Progress, pass rates and topic gaps for students in your classes.')}>
      {data.worlds.length > 1 && <Field label={t('ලෝකය', 'World')}><select value={data.world?.id ?? ''} onChange={event => setParams({ world: event.target.value })}>
        {data.worlds.map(world => <option key={world.id} value={world.id}>{t(`${world.grade} ශ්‍රේණිය`, `Grade ${world.grade}`)} · {world.name}</option>)}</select></Field>}
    </PageTitle>
    {!data.world || !data.summary ? <Empty icon="chart" title={t('වාර්තා කිරීමට ලෝකයක් නැත', 'No world to report on yet')} /> : <>
      <div className="metric-grid report-metrics">
        <div className="panel metric"><strong>{data.summary.started}/{data.summary.students}</strong><p>{t('ක්‍රීඩා ප්‍රකාරය ආරම්භ කළ සිසුන්', 'Students who have started')}</p></div>
        <div className="panel metric"><strong>{data.summary.averageLevelsCompleted}</strong><p>{t(`සාමාන්‍ය සම්පූර්ණ මට්ටම් (පළ කළ ${data.summary.publishedLevels})`, `Average levels completed (of ${data.summary.publishedLevels} published)`)}</p></div>
        <div className="panel metric"><strong>{data.summary.quizAttempts}</strong><p>{t(`ප්‍රශ්නාවලි උත්සාහ · ප්‍රසාද ${data.summary.bonusCompleted} සම්පූර්ණ, ${data.summary.bonusSkipped} මඟ හැරි`, `Quiz attempts · bonus ${data.summary.bonusCompleted} done, ${data.summary.bonusSkipped} skipped`)}</p></div>
      </div>

      <section className="panel table-wrap report-section">
        <h2 className="panel-heading">{t('සිසුන්', 'Students')}</h2>
        <table className="level-table">
          <thead><tr><th scope="col">{t('නම', 'Name')}</th><th scope="col">{t('සම්පූර්ණ', 'Completed')}</th><th scope="col">{t('වත්මන්', 'Current')}</th>
            <th scope="col">{t('සාමාන්‍ය හොඳම', 'Avg best')}</th><th scope="col">{t('උත්සාහ', 'Attempts')}</th><th scope="col">{t('ප්‍රසාද', 'Bonus')}</th><th scope="col">XP</th><th scope="col">{t('අවසන් ක්‍රියාව', 'Last active')}</th></tr></thead>
          <tbody>{data.students!.map(student => student.started
            ? <tr key={student.id}><td>{student.name}</td><td>{student.levelsCompleted}</td><td>{student.currentLevel ?? '—'}</td><td>{percent(student.averageBest)}</td>
              <td>{student.attempts}</td><td>{student.bonusCompleted} / {t(`මඟ හැරි ${student.bonusSkipped}`, `${student.bonusSkipped} skipped`)}</td><td>{student.xp}</td><td>{student.lastActive ? dateLabel(student.lastActive, locale) : '—'}</td></tr>
            : <tr key={student.id} className="muted-row"><td>{student.name}</td><td colSpan={7}>{t('තවම ආරම්භ කර නැත', 'Not started yet')}</td></tr>)}</tbody>
        </table>
      </section>

      <div className="management-grid report-section">
        <section className="panel table-wrap">
          <h2 className="panel-heading">{t('මට්ටම්', 'Levels')}</h2>
          {data.levels!.length === 0 ? <p className="meta">{t('පළ කළ මට්ටම් නැත.', 'No published levels.')}</p> : <table className="level-table">
            <thead><tr><th scope="col">#</th><th scope="col">{t('උත්සාහ', 'Attempts')}</th><th scope="col">{t('සමත් අනුපාතය', 'Pass rate')}</th><th scope="col">{t('සාමාන්‍යය', 'Average')}</th><th scope="col">{t('සම්පූර්ණ කළ', 'Completed')}</th></tr></thead>
            <tbody>{data.levels!.map(level => <tr key={level.id}><td>{level.number} · {level.title}</td><td>{level.attempts}</td><td>{percent(level.passRate)}</td><td>{percent(level.averagePercentage)}</td><td>{level.studentsCompleted}</td></tr>)}</tbody>
          </table>}
        </section>
        <section className="panel">
          <h2 className="panel-heading">{t('මාතෘකා හිඩැස්', 'Topic gaps')}</h2>
          {data.topics!.length === 0 ? <p className="meta">{t('තවම පිළිතුරු නැත.', 'No answers yet.')}</p>
            : <ul className="topic-feedback">{data.topics!.map(topic => <li key={topic.title}>
              <div><strong>{topic.title}</strong><span>{percent(topic.correctRate)} · {t(`පිළිතුරු ${topic.answers}`, `${topic.answers} answers`)}</span></div>
              <progress className="progress" max={100} value={topic.correctRate} aria-label={topic.title} />
            </li>)}</ul>}
          <h2 className="panel-heading hardest">{t('අපහසුම ප්‍රශ්න', 'Hardest questions')}</h2>
          {data.hardestQuestions!.length === 0 ? <p className="meta">{t('ප්‍රශ්නයකට පිළිතුරු 3ක් හෝ වැඩි වූ පසු මෙහි පෙන්වයි.', 'Shown once a question has 3 or more answers.')}</p>
            : <ol className="hardest-list">{data.hardestQuestions!.map(question => <li key={question.questionId}><span className="preserve">{question.prompt}</span>
              <small>{question.topic} · {percent(question.correctRate)} {t('නිවැරදි', 'correct')} · {question.answers}</small></li>)}</ol>}
        </section>
      </div>
    </>}
  </>
}
