import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { api } from '../api'
import { useLanguage, type Translate } from '../language'
import { Button, Empty, Icon, Notice, PageTitle, Progress, SectionTitle, type IconName } from '../ui'
import { isMatureGrade, type GameDashboard, type LevelBriefing, type LevelState, type MapNode, type WorldMap } from './api'
import { Avatar } from './Avatar'
import { useStartQuiz } from './quiz'
import { achievementName } from './rewards'
import './game.css'

function useLoad<T>(path: string) {
  const [data, setData] = useState<T>()
  const [error, setError] = useState('')
  useEffect(() => {
    let active = true
    setData(undefined)
    setError('')
    api<T>(path).then(result => { if (active) setData(result) }).catch(reason => { if (active) setError(reason.message) })
    return () => { active = false }
  }, [path])
  return { data, error }
}

function Loading() {
  const { t } = useLanguage()
  return <p role="status" className="game-loading">{t('පූරණය වෙමින්…', 'Loading…')}</p>
}

export function stateLabel(t: Translate, state: LevelState, reason: MapNode['reason'] = null) {
  if (state === 'locked') return reason === 'not_published' ? t('ඉක්මනින්', 'Coming soon') : t('අගුළු දමා ඇත', 'Locked')
  return { available: t('ලබා ගත හැක', 'Available'), in_progress: t('කරමින් පවතී', 'In progress'), completed: t('සම්පූර්ණයි', 'Completed') }[state]
}

const stateIcons: Record<LevelState, IconName> = { locked: 'lock', available: 'star', in_progress: 'clock', completed: 'check' }

export function GameHome() {
  const { t } = useLanguage()
  const { data, error } = useLoad<GameDashboard>('/game/dashboard')
  if (error) return <Notice>{error}</Notice>
  if (!data) return <Loading />
  if (!data.world || !data.profile || !data.levels) {
    return <><PageTitle title={t('ක්‍රීඩා ප්‍රකාරය', 'Game Mode')} />
      <Empty icon="game" title={t('ඔබේ ශ්‍රේණියට තවම ලෝකයක් නැත', 'No world is ready for your grade yet')}>
        {t('ඔබේ ගුරුවරයා ලෝකය සකස් කළ පසු මෙහි දිස් වේ.', 'It will appear here once your teacher sets it up.')}</Empty></>
  }
  const { world, profile, levels } = data
  return <div className={`game-page world-g${world.grade}`}>
    <PageTitle title={t('ක්‍රීඩා ප්‍රකාරය', 'Game Mode')} description={t(`${world.grade} ශ්‍රේණිය · ${world.name}`, `Grade ${world.grade} · ${world.name}`)}>
      <Link className="button primary" to={`/game/worlds/${world.id}`}><Icon name="map" size={18} />{t(' සිතියම විවෘත කරන්න', ' Open map')}</Link>
    </PageTitle>
    <div className="game-dashboard">
      <section className={`panel game-hero ${isMatureGrade(world.grade) ? 'mature' : 'playful'}`}>
        <span className="hero-tag"><Icon name="game" size={16} /> {world.name}</span>
        {levels.current ? <>
          <h2>{t(`මට්ටම ${levels.current.number}`, `Level ${levels.current.number}`)} · {levels.current.title}</h2>
          <p>{levels.current.state === 'in_progress' ? t('ඔබ නතර කළ තැනින් දිගටම කරගෙන යන්න.', 'Pick up where you left off.') : t('ඊළඟ අභියෝගය සූදානම්.', 'Your next challenge is ready.')}</p>
          <Link className="button gold" to={`/game/levels/${levels.current.id}`}>{t('දිගටම යන්න ', 'Continue adventure ')}<Icon name="right" size={18} /></Link>
        </> : <>
          <h2>{levels.published ? t('සියලු මට්ටම් සම්පූර්ණයි!', 'Every level is complete!') : t('මට්ටම් ඉක්මනින් විවෘත වේ', 'Levels open soon')}</h2>
          <p>{levels.published ? t('ඔබේ ගුරුවරයා තවත් මට්ටම් එක් කරනු ඇත.', 'Your teacher may add more levels.') : t('ඔබේ ගුරුවරයා ප්‍රශ්න සකස් කරමින් සිටී.', 'Your teacher is preparing the questions.')}</p>
        </>}
      </section>
      <aside className="game-aside">
        <section className="panel character-card">
          <SectionTitle title={t('මගේ චරිතය', 'My character')} />
          {profile.characterReady ? <>
            <Avatar base={profile.basePresentation} equipped={profile.equipped} size={120} label={t(`${profile.characterName} චරිතය`, `${profile.characterName}'s character`)} />
            <strong>{profile.characterName}</strong>
            <Link className="button outline full" to="/game/wardrobe">{t('ඇඳුම් කබඩය', 'Wardrobe')}</Link>
          </> : <>
            <div className="character-placeholder" aria-hidden="true"><Icon name="profile" size={44} /></div>
            <p>{t('මෙම ශ්‍රේණියේ ලෝකය සඳහා ඔබේ චරිතය සාදන්න.', 'Create your character for this grade world.')}</p>
            <Link className="button gold full" to="/game/character">{t('චරිතය සාදන්න', 'Create character')}</Link>
          </>}
        </section>
        <section className="panel">
          <ul className="stat-list">
            <li><span className="icon-tile small lilac"><Icon name="star" size={18} /></span><span>XP</span><strong>{profile.totalXp}</strong></li>
            <li><span className="icon-tile small gold"><Icon name="coins" size={18} /></span><span>{t('කාසි', 'Coins')}</span><strong>{profile.coins}</strong></li>
            <li><span className="icon-tile small mint"><Icon name="check" size={18} /></span><span>{t('සම්පූර්ණ මට්ටම්', 'Levels completed')}</span><strong>{levels.completed}/{levels.total}</strong></li>
          </ul>
          <Progress value={levels.total ? levels.completed / levels.total * 100 : 0} label={t('ලෝකයේ ප්‍රගතිය', 'World progress')} />
        </section>
        <section className="panel">
          <SectionTitle title={t('මෑත ජයග්‍රහණ', 'Recent achievements')}><Link className="text-link" to="/game/achievements">{t('සියල්ල', 'All')}</Link></SectionTitle>
          {data.recentAchievements?.length
            ? <ul className="chip-list">{data.recentAchievements.map(item => <li key={item.code}><Icon name="award" size={14} /> {achievementName(t, item.code, item.title)}</li>)}</ul>
            : <p className="meta">{t('මට්ටමක් සමත් වී ඔබේ පළමු පදක්කම උපයන්න.', 'Pass a level to earn your first badge.')}</p>}
        </section>
      </aside>
    </div>
  </div>
}

/** Position of node i (0-based) on a 5×4 serpentine route, in percent of the map. */
function nodePosition(index: number) {
  const row = Math.floor(index / 5)
  const column = row % 2 === 0 ? index % 5 : 4 - (index % 5)
  return { x: 10 + column * 20, y: 15 + row * 23.3 }
}

export function GameWorldMap() {
  const { t } = useLanguage()
  const { id } = useParams()
  const { data, error } = useLoad<WorldMap>(`/game/worlds/${Number(id)}/map`)
  const [view, setView] = useState<'map' | 'list'>('map')
  const [zoom, setZoom] = useState(1)
  const [selected, setSelected] = useState<MapNode>()
  if (error) return <Notice>{error}</Notice>
  if (!data) return <Loading />
  const { world, nodes } = data
  const points = nodes.map((_, index) => nodePosition(index))
  const route = points.map((point, index) => `${index ? 'L' : 'M'} ${point.x * 10} ${point.y * 6.4}`).join(' ')
  const current = nodes.find(node => node.state === 'available' || node.state === 'in_progress')

  return <div className={`game-page world-g${world.grade}`}>
    <Link className="text-link back-link" to="/game"><Icon name="back" size={18} />{t(' ක්‍රීඩා ප්‍රකාරය', ' Game Mode')}</Link>
    <PageTitle title={world.name} description={t(`${world.grade} ශ්‍රේණිය · මට්ටම් ${nodes.length}`, `Grade ${world.grade} · ${nodes.length} levels`)}>
      <div className="segmented" role="group" aria-label={t('දර්ශනය', 'View')}>
        <Button variant={view === 'map' ? 'primary' : 'outline'} aria-pressed={view === 'map'} onClick={() => setView('map')}><Icon name="map" size={17} />{t(' සිතියම', ' Map')}</Button>
        <Button variant={view === 'list' ? 'primary' : 'outline'} aria-pressed={view === 'list'} onClick={() => setView('list')}><Icon name="list" size={17} />{t(' ලැයිස්තුව', ' List')}</Button>
      </div>
    </PageTitle>

    {view === 'map' ? <div className="map-layout">
      <div className="map-frame">
        <div className="map-scroll" tabIndex={0} aria-label={t('ලෝක සිතියම', 'World map')}>
          <div className={`world-map ${isMatureGrade(world.grade) ? 'mature' : 'playful'}`} style={{ width: `${zoom * 100}%` }}>
            <svg viewBox="0 0 1000 640" preserveAspectRatio="none" aria-hidden="true" className="map-art">
              {isMatureGrade(world.grade) && <g className="map-grid">{Array.from({ length: 9 }, (_, i) => <line key={`v${i}`} x1={(i + 1) * 100} y1="0" x2={(i + 1) * 100} y2="640" />)}
                {Array.from({ length: 6 }, (_, i) => <line key={`h${i}`} x1="0" y1={(i + 1) * 91} x2="1000" y2={(i + 1) * 91} />)}</g>}
              {!isMatureGrade(world.grade) && <g className="map-decor">{[[60, 560], [930, 90], [480, 330], [880, 590], [150, 70]].map(([x, y]) => <circle key={`${x}-${y}`} cx={x} cy={y} r="34" />)}</g>}
              <path d={route} className="map-route" />
            </svg>
            {nodes.map((node, index) => <button key={node.id} type="button"
              className={`level-node ${node.state} ${node.reason === 'not_published' ? 'soon' : ''} ${selected?.id === node.id ? 'selected' : ''} ${current?.id === node.id ? 'current' : ''}`}
              style={{ left: `${points[index].x}%`, top: `${points[index].y}%` }}
              aria-label={`${t('මට්ටම', 'Level')} ${node.number}: ${stateLabel(t, node.state, node.reason)}${node.miniGame ? t(', ප්‍රසාද ක්‍රීඩාව සහිතයි', ', has a bonus game') : ''}`}
              onClick={() => setSelected(node)}>
              <span className="node-number">{node.number}</span>
              <span className="node-icon"><Icon name={stateIcons[node.state]} size={14} /></span>
              {node.miniGame && <span className="node-bonus" aria-hidden="true">◆</span>}
            </button>)}
          </div>
        </div>
        <div className="map-toolbar">
          <MapLegend />
          <div className="map-zoom" role="group" aria-label={t('විශාලනය', 'Zoom')}>
            <Button variant="outline" className="icon-button" aria-label={t('කුඩා කරන්න', 'Zoom out')} disabled={zoom <= 1} onClick={() => setZoom(Math.max(1, zoom - 0.25))}>−</Button>
            <Button variant="outline" className="icon-button" aria-label={t('විශාල කරන්න', 'Zoom in')} disabled={zoom >= 2} onClick={() => setZoom(Math.min(2, zoom + 0.25))}>+</Button>
          </div>
        </div>
      </div>
      <LevelSheet node={selected} close={() => setSelected(undefined)} />
    </div> : <LevelList nodes={nodes} />}
  </div>
}

function MapLegend() {
  const { t } = useLanguage()
  const items: [string, IconName, string][] = [
    ['completed', 'check', t('සම්පූර්ණයි', 'Completed')], ['available current', 'star', t('වත්මන්', 'Current')],
    ['available', 'star', t('ලබා ගත හැක', 'Available')], ['locked', 'lock', t('අගුළු දමා ඇත', 'Locked')],
  ]
  return <ul className="map-legend" aria-label={t('සිතියම් සංකේත', 'Map legend')}>
    {items.map(([state, icon, label]) => <li key={state}><span className={`legend-node level-node ${state}`} aria-hidden="true"><Icon name={icon} size={12} /></span>{label}</li>)}
    <li><span className="legend-bonus" aria-hidden="true">◆</span>{t('විකල්ප ප්‍රසාද ක්‍රීඩාව', 'Optional bonus game')}</li>
  </ul>
}

function LevelSheet({ node, close }: { node?: MapNode; close: () => void }) {
  const { t } = useLanguage()
  if (!node) return <aside className="panel level-sheet empty-sheet"><p>{t('විස්තර බැලීමට මට්ටමක් තෝරන්න.', 'Choose a level to see its details.')}</p></aside>
  const open = node.state !== 'locked'
  return <aside className="panel level-sheet" aria-label={t(`මට්ටම ${node.number}`, `Level ${node.number}`)}>
    <div className="sheet-head"><h2>{t(`මට්ටම ${node.number}`, `Level ${node.number}`)}</h2>
      <Button variant="text" className="icon-button" aria-label={t('වසන්න', 'Close')} onClick={close}><Icon name="close" size={18} /></Button></div>
    {node.title && <p className="sheet-title">{node.title}</p>}
    <p className={`state-chip ${node.state}`}><Icon name={stateIcons[node.state]} size={15} /> {stateLabel(t, node.state, node.reason)}</p>
    {node.questionCount && <p className="meta">{t(`ප්‍රශ්න ${node.questionCount}`, `${node.questionCount} questions`)}</p>}
    {node.bestPercentage !== null && <p className="meta">{t(`හොඳම ලකුණ ${Math.round(node.bestPercentage)}%`, `Best score ${Math.round(node.bestPercentage)}%`)}</p>}
    {node.reason === 'previous_incomplete' && <p className="meta">{t('පෙර මට්ටමේ ප්‍රශ්නාවලිය සමත් වී මෙය විවෘත කරන්න.', 'Pass the previous level’s quiz to unlock this level.')}</p>}
    {open && <Link className="button primary full" to={`/game/levels/${node.id}`}>{t('මට්ටම විවෘත කරන්න ', 'Open level ')}<Icon name="right" size={17} /></Link>}
  </aside>
}

function LevelList({ nodes }: { nodes: MapNode[] }) {
  const { t } = useLanguage()
  return <ol className="row-list level-list">{nodes.map(node => {
    const content = <>
      <span className={`legend-node level-node ${node.state}`} aria-hidden="true"><Icon name={stateIcons[node.state]} size={14} /></span>
      <div className="row-copy"><strong>{t(`මට්ටම ${node.number}`, `Level ${node.number}`)}{node.title ? ` · ${node.title}` : ''}</strong>
        <p>{stateLabel(t, node.state, node.reason)}{node.questionCount ? ` · ${t(`ප්‍රශ්න ${node.questionCount}`, `${node.questionCount} questions`)}` : ''}
          {node.bestPercentage !== null ? ` · ${t('හොඳම', 'Best')} ${Math.round(node.bestPercentage)}%` : ''}{node.miniGame ? ` · ${t('ප්‍රසාද ක්‍රීඩාව', 'Bonus game')}` : ''}</p></div>
      {node.state !== 'locked' && <Icon name="right" size={18} />}
    </>
    return <li key={node.id}>{node.state !== 'locked'
      ? <Link className="item-row" to={`/game/levels/${node.id}`}>{content}</Link>
      : <div className="item-row locked-row">{content}</div>}</li>
  })}</ol>
}

export function GameLevelBriefing() {
  const { t } = useLanguage()
  const { id } = useParams()
  const { data, error } = useLoad<LevelBriefing>(`/game/levels/${Number(id)}`)
  const quiz = useStartQuiz()
  if (error) return <Notice>{error}</Notice>
  if (!data) return <Loading />
  const { world, level } = data
  const outOfAttempts = level.maxAttempts !== null && level.attemptsUsed >= level.maxAttempts && level.state !== 'completed'
  return <div className={`game-page world-g${world.grade}`}>
    <Link className="text-link back-link" to={`/game/worlds/${world.id}`}><Icon name="back" size={18} /> {world.name}</Link>
    <PageTitle title={`${t(`මට්ටම ${level.number}`, `Level ${level.number}`)} · ${level.title}`} description={level.topicSummary ?? undefined}>
      <span className={`state-chip ${level.state}`}><Icon name={stateIcons[level.state]} size={15} /> {stateLabel(t, level.state, level.reason)}</span>
    </PageTitle>
    <div className="reading-layout">
      <section className="panel briefing">
        <h2>{t('මෙම මට්ටමේ අඩංගු දේ', 'What this level covers')}</h2>
        {level.topics.length ? <ul className="chip-list">{level.topics.map(topic => <li key={topic}>{topic}</li>)}</ul> : null}
        {level.objectives.length > 0 && <><h3>{t('ඉගෙනුම් අරමුණු', 'Learning objectives')}</h3><ul>{level.objectives.map(item => <li key={item}>{item}</li>)}</ul></>}
        <Notice tone="info">{t('ප්‍රශ්නාවලිය අනිවාර්යයි. ඊළඟ මට්ටම විවෘත කිරීමට එය සමත් විය යුතුය. ප්‍රසාද ක්‍රීඩාව විකල්පයි.', 'The quiz is required — pass it to unlock the next level. The bonus game is optional.')}</Notice>
      </section>
      <aside className="panel start-card">
        <ul className="stat-list">
          <li><span className="icon-tile small blue"><Icon name="calculator" size={18} /></span><span>{t('ප්‍රශ්න', 'Questions')}</span><strong>{level.questionCount}</strong></li>
          <li><span className="icon-tile small mint"><Icon name="clock" size={18} /></span><span>{t('ආසන්න කාලය', 'About')}</span><strong>{t(`මිනි. ${level.estimatedMinutes}`, `${level.estimatedMinutes} min`)}</strong></li>
          <li><span className="icon-tile small gold"><Icon name="award" size={18} /></span><span>{t('සමත් ලකුණ', 'Pass mark')}</span><strong>{level.passPercentage}%</strong></li>
          <li><span className="icon-tile small lilac"><Icon name="star" size={18} /></span><span>XP</span><strong>{level.xpReward}</strong></li>
        </ul>
        {level.bestPercentage !== null && <p className="meta">{t(`ඔබේ හොඳම ලකුණ: ${Math.round(level.bestPercentage)}%`, `Your best: ${Math.round(level.bestPercentage)}%`)}</p>}
        {level.maxAttempts !== null && <p className="meta">{t(`උත්සාහ ${level.attemptsUsed}/${level.maxAttempts}`, `Attempts ${level.attemptsUsed}/${level.maxAttempts}`)}</p>}
        {quiz.error && <Notice>{quiz.error}</Notice>}
        <Button className="full" disabled={!level.canStart || quiz.busy} onClick={() => void quiz.start(level.id)}>
          {level.state === 'in_progress' ? t('ප්‍රශ්නාවලිය දිගටම කරන්න', 'Resume quiz') : level.state === 'completed' ? t('නැවත ප්‍රශ්නාවලිය කරන්න', 'Play quiz again') : t('ප්‍රශ්නාවලිය අරඹන්න', 'Start quiz')}</Button>
        {!level.canStart && <p className="meta">{outOfAttempts ? t('ඔබ උපරිම උත්සාහ ගණන භාවිත කර ඇත. ඔබේ ගුරුවරයාගෙන් විමසන්න.', 'You have used every attempt. Ask your teacher.') : t('පෙර මට්ටම සම්පූර්ණ කර මෙය විවෘත කරන්න.', 'Complete the previous level first.')}</p>}
      </aside>
    </div>
  </div>
}
