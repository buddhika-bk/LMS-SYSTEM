import { useState } from 'react'
import { useNavigate, useParams, useSearchParams } from 'react-router-dom'
import type { Workspace } from '../api'
import { named, useLanguage } from '../language'
import { dateLabel, Empty, Field, Icon, PageTitle, Progress } from '../ui'
import { Loading, LoadError, PdfLink, Pill, Tabs, useLoad } from './common'

type ChildWorkData = {
  name: string
  assignments: { id: number; title: string; topicTitle: string; topicTitleEn: string | null; dueDate: string; totalMarks: number | null; status: 'reviewed' | 'submitted' | 'missing' | 'todo'
    submittedAt: string | null; late: boolean; score: number | null; feedback: string | null; fileName: string | null; fileUrl: string | null }[]
  tutes: { id: number; title: string; titleEn: string | null; topicTitle: string; topicTitleEn: string | null; exercises: number; completed: number
    score: number | null; total: number | null; lastAt: string | null; files: { exercise: number; name: string; url: string }[] }[]
}

function ChildPicker({ data, id, choose }: { data: Workspace; id: number; choose: (id: number) => void }) {
  const { t } = useLanguage()
  return data.children.length > 1 ? <Field label={t('දරුවා', 'Child')}><select value={id} onChange={event => choose(Number(event.target.value))}>
    {data.children.map(child => <option key={child.id} value={child.id}>{child.name}</option>)}</select></Field> : null
}

function NoChildren() {
  const { t } = useLanguage()
  return <Empty icon="people" title={t('දරුවෙකු සම්බන්ධ කර නැත', 'No learners are linked')}>{t('ඔබේ ආයතන පරිපාලකයා අමතන්න.', 'Contact your institution administrator.')}</Empty>
}

/** What a child was given and what they handed in. */
export function ChildSubmissions({ data }: { data: Workspace }) {
  const { t, locale } = useLanguage()
  const navigate = useNavigate()
  const params = useParams()
  const id = Number(params.id) || data.children[0]?.id
  const child = data.children.find(item => item.id === id)
  const [tab, setTab] = useState<'assignments' | 'tutes'>('assignments')
  const work = useLoad<ChildWorkData>(id ? `/parent/children/${id}/work` : null)
  if (!id) return <NoChildren />
  const missing = work.data?.assignments.filter(item => item.status === 'missing').length ?? 0
  return <>
    <PageTitle title={t('යැවූ වැඩ', 'Submitted work')} description={child ? t(`${child.name} ගේ පැවරුම් සහ ටියුට්.`, `${child.name}’s assignments and tutes.`) : undefined}>
      <ChildPicker data={data} id={id} choose={next => navigate(`/children/${next}/work`)} /></PageTitle>
    {work.error ? <LoadError error={work.error} retry={work.reload} /> : !work.data ? <Loading /> : <section className="panel hub-card">
      <Tabs label={t('වැඩ වර්ගය', 'Type of work')} value={tab} onChange={setTab} options={[
        ['assignments', t('පැවරුම්', 'Assignments'), work.data.assignments.length], ['tutes', t('ටියුට්', 'Tutes'), work.data.tutes.length]]} />
      {tab === 'assignments' ? work.data.assignments.length ? <div className="hub-stack">
        {missing > 0 && <p className="missing-note"><Icon name="alert" size={18} /> {t(`නියමිත දිනට ඉදිරිපත් නොකළ පැවරුම් ${missing}`, `${missing} assignment(s) not handed in by the due date`)}</p>}
        {work.data.assignments.map(item => <article className="media-row" key={item.id}>
          <div className="entry-heading"><div><h3>{item.title}</h3><p className="meta">{named(locale, item.topicTitle, item.topicTitleEn)} · {t('අවසන් දිනය ', 'Due ')}{dateLabel(item.dueDate, locale)}</p></div>
            {item.status === 'reviewed' ? <Pill tone="green">{t('සමාලෝචනය කළා', 'Reviewed')}</Pill> : item.status === 'submitted' ? <Pill tone="blue">{t('යැව්වා', 'Submitted')}</Pill>
              : item.status === 'missing' ? <Pill tone="red">{t('ඉදිරිපත් කර නැත', 'Not handed in')}</Pill> : <Pill tone="gold">{t('කළ යුතුයි', 'To do')}</Pill>}</div>
          {item.submittedAt && <p className="meta">{t('යැවූ දිනය ', 'Submitted ')}{dateLabel(item.submittedAt, locale)}{item.late && t(' (ප්‍රමාදයි)', ' (late)')}</p>}
          {item.score !== null && <p><strong>{t('ලකුණු ', 'Score ')}{item.score}{item.totalMarks ? ` / ${item.totalMarks}` : ''}</strong></p>}
          {item.feedback && <p className="preserve">{t('ගුරුවරයාගේ ප්‍රතිචාරය: ', 'Teacher feedback: ')}{item.feedback}</p>}
          {item.fileUrl && <PdfLink href={item.fileUrl} label={item.fileName ?? undefined} />}
        </article>)}</div> : <Empty icon="check" title={t('තවම පැවරුම් නැත', 'No assignments yet')} />
        : work.data.tutes.length ? <div className="hub-stack">{work.data.tutes.map(item => <article className="media-row" key={item.id}>
          <h3>{named(locale, item.title, item.titleEn)}</h3>
          <p className="meta">{named(locale, item.topicTitle, item.topicTitleEn)} · {t(`අභ්‍යාස ${item.completed}/${item.exercises}`, `Exercises ${item.completed}/${item.exercises}`)}{item.lastAt && <> · {dateLabel(item.lastAt, locale)}</>}</p>
          <Progress value={item.exercises ? 100 * item.completed / item.exercises : 0} label={t('ටියුට් ප්‍රගතිය', 'Tute progress')} />
          {item.score !== null && <p><strong>{t('ලකුණු ', 'Score ')}{item.score} / {item.total}</strong></p>}
          {item.files.map(file => <p key={file.exercise}>{t(`අභ්‍යාසය ${file.exercise}: `, `Exercise ${file.exercise}: `)}<PdfLink href={file.url} label={file.name} /></p>)}
        </article>)}</div> : <Empty icon="file" title={t('තවම ටියුට් නැත', 'No tutes yet')} />}
    </section>}
  </>
}

type GameReportData = {
  enabled: boolean; name: string
  summary: { levelsCompleted: number; levelsTotal: number; averageBest: number | null; quizzes: number; miniGames: number; xp: number; lastPlayed: string | null }
  levels: { number: number; title: string; titleEn: string | null; attempts: number; best: number | null; completed: boolean; miniGame: boolean }[]
}

/** Game Mode's own report, for the student or their parent. Learning progress never counts games. */
export function GameReport({ data }: { data: Workspace }) {
  const { t, locale } = useLanguage()
  const [params, setParams] = useSearchParams()
  const parent = data.user.role === 'parent'
  const id = parent ? Number(params.get('child')) || data.children[0]?.id : 0
  const report = useLoad<GameReportData>(parent ? id ? `/parent/children/${id}/game-report` : null : '/student/game-report')
  if (parent && !id) return <NoChildren />
  const summary = report.data?.summary
  const tiles: [string, string][] = summary ? [
    [`${summary.levelsCompleted}/${summary.levelsTotal}`, t('නිම කළ මට්ටම්', 'Levels completed')],
    [summary.averageBest === null ? '—' : `${summary.averageBest}%`, t('හොඳම ලකුණුවල සාමාන්‍යය', 'Average best score')],
    [String(summary.quizzes), t('කළ ප්‍රශ්නාවලි', 'Quizzes played')], [String(summary.miniGames), t('ප්‍රසාද ක්‍රීඩා', 'Bonus games finished')],
  ] : []
  return <>
    <PageTitle title={t('ක්‍රීඩා වාර්තාව', 'Game report')} description={t('ක්‍රීඩා අමතර පුහුණුවක් පමණි. මෙම ලකුණු ප්‍රගති වාර්තාවට එකතු නොවේ.', 'Games are extra practice. These scores do not count in the progress report.')}>
      {parent && <ChildPicker data={data} id={id} choose={next => setParams({ child: String(next) })} />}</PageTitle>
    {report.error ? <LoadError error={report.error} retry={report.reload} /> : !report.data ? <Loading />
      : !report.data.enabled ? <Empty icon="game" title={t('ක්‍රීඩා ප්‍රකාරය දැනට ලබා ගත නොහැක', 'Game Mode is not available right now')} /> : <>
        <div className="metric-grid four">{tiles.map(([value, label]) => <div className="panel metric" key={label}><strong>{value}</strong><p>{label}</p></div>)}</div>
        <section className="panel hub-card">
          {report.data.summary.lastPlayed && <p className="meta">{t('අවසන් වරට ක්‍රීඩා කළේ ', 'Last played ')}{dateLabel(report.data.summary.lastPlayed, locale)}</p>}
          {report.data.levels.length ? <div className="table-scroll"><table className="hub-table"><thead><tr><th>{t('මට්ටම', 'Level')}</th><th>{t('උත්සාහ', 'Attempts')}</th><th>{t('හොඳම ලකුණු', 'Best score')}</th>
            <th>{t('තත්ත්වය', 'Status')}</th><th>{t('ප්‍රසාද ක්‍රීඩාව', 'Bonus game')}</th></tr></thead>
            <tbody>{report.data.levels.map(level => <tr key={level.number}><td><strong>{level.number}</strong> · {named(locale, level.title, level.titleEn)}</td><td>{level.attempts}</td>
              <td>{level.best === null ? '—' : `${level.best}%`}</td><td>{level.completed ? <Pill tone="green">{t('සම්පූර්ණයි', 'Completed')}</Pill> : <Pill tone="blue">{t('කරමින් පවතී', 'In progress')}</Pill>}</td>
              <td>{level.miniGame ? t('නිමයි', 'Finished') : '—'}</td></tr>)}</tbody></table></div>
            : <Empty icon="game" title={t('තවම ක්‍රීඩා කර නැත', 'No games played yet')} />}
        </section></>}
  </>
}
