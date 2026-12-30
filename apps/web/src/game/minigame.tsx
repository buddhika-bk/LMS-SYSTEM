import { useCallback, useEffect, useMemo, useRef, useState, type ComponentType } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { api } from '../api'
import { useLanguage, type Translate } from '../language'
import { worldName } from './names'
import { Button, Icon, Notice, PageTitle } from '../ui'
import { type EarnedAchievement, type Rewards } from './api'
import { RewardSummary } from './rewards'
import { AudioSystem } from './engine/AudioSystem'
import { GameEventBus } from './engine/GameEventBus'
import { EquationMatchGame, NumberRunnerGame, ShapeBuilderGame, StrategyArenaGame, type GameProps } from './games'
import { LessonGamePlay, lessonHowTo, type LessonConfig } from './lessongame'
import './game.css'

type Session = {
  attemptId: number; sessionToken: string; status: string
  miniGame: { code: string; title: string; titleSi?: string }
  level: { id: number; number: number; title: string }
  world: { id: number; grade: number; name: string }
  config: Record<string, unknown> & { bonusXp: number; bonusCoins: number }
}

const games: Record<string, ComponentType<GameProps>> = {
  equation_match: EquationMatchGame,
  number_runner: NumberRunnerGame,
  shape_builder: ShapeBuilderGame,
  strategy_arena: StrategyArenaGame,
}

function howToPlay(t: Translate, code: string): string[] {
  switch (code) {
    case 'number_runner': return [
      t('ඉහළින් ඉලක්ක අගය පෙන්වයි.', 'The target value is shown at the top.'),
      t('එම අගයට සමාන ප්‍රකාශනය ඇති ගේට්ටුව හරහා යන්න.', 'Run through the gate whose expression equals it.'),
      t('ගේට්ටු 8න් අවම වශයෙන් 6ක් නිවැරදි විය යුතුය.', 'Get at least 6 of the 8 gates right.'),
    ]
    case 'shape_builder': return [
      t('ඉලක්කය කියවන්න: වර්ගඵලය, පරිමිතිය හෝ හැඩය.', 'Read the target: area, perimeter or shape.'),
      t('ජාලය මත හැඩය අඳින්න.', 'Draw the shape on the grid.'),
      t('හැඩ හතරම සම්පූර්ණ කරන්න.', 'Complete all four shapes.'),
    ]
    case 'strategy_arena': return [
      t('සෑම කාඩ්පතක්ම පරිණාමනයකි: චලනය, පරාවර්තනය හෝ භ්‍රමණය.', 'Each card is a transformation: translation, reflection or rotation.'),
      t('ටෝකනය ★ වෙත ගෙන යන්න. අවහිර ලක්ෂ්‍ය සහ පුවරුවෙන් පිටත වළකින්න.', 'Move the token to ★, avoiding blocked points and the edge.'),
      t('ඔබට සීමිත චලන ගණනක් ඇත.', 'You have a limited number of moves.'),
    ]
    default: return [
      t('එකම අගයක් ඇති ටයිල් දෙකක් තෝරන්න — උදා: 3 × 4 සහ 12, හෝ 1/2 සහ 2/4.', 'Pick two tiles with the same value — like 3 × 4 and 12, or 1/2 and 2/4.'),
      t('ගැළපෙන යුගල අතුරුදහන් වේ.', 'Matching pairs disappear.'),
      t('සියලු යුගල ගැළපූ විට ක්‍රීඩාව අවසන්.', 'Match every pair to finish.'),
    ]
  }
}

/** Optional bonus game shell (report §10): instructions, pause, mute, reduced motion, accessible board and Skip Game. */
export function MiniGamePage() {
  const { t, locale } = useLanguage()
  const { id } = useParams()
  const navigate = useNavigate()
  const [session, setSession] = useState<Session>()
  const [error, setError] = useState('')
  const [progress, setProgress] = useState('')
  const [paused, setPaused] = useState(false)
  const [muted, setMuted] = useState(false)
  const [reducedMotion, setReducedMotion] = useState(() => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false)
  const [accessible, setAccessible] = useState(false)
  const [finished, setFinished] = useState<{ mistakes: number; rewards: Rewards; newAchievements: EarnedAchievement[] } | null>(null)
  const [busy, setBusy] = useState(false)
  const [run, setRun] = useState(0)
  const started = useRef(-1)
  const bus = useMemo(() => new GameEventBus(), [])
  const audio = useMemo(() => new AudioSystem(), [])

  useEffect(() => {
    // One server session per run; guards React StrictMode's double effect from opening and abandoning one.
    if (started.current === run) return
    started.current = run
    setSession(undefined)
    api<Session>(`/game/levels/${Number(id)}/mini-game-attempts`, 'POST', {}).then(setSession).catch(reason => setError(reason.message))
  }, [id, run])

  useEffect(() => { audio.muted = muted }, [audio, muted])
  useEffect(() => () => { bus.clear(); audio.destroy() }, [bus, audio])

  const complete = useCallback((evidence: Record<string, unknown>, mistakes: number) => {
    if (!session) return
    setBusy(true)
    api<{ rewards: Rewards; newAchievements: EarnedAchievement[] }>(`/game/mini-game-attempts/${session.attemptId}/complete`, 'POST', { sessionToken: session.sessionToken, evidence, mistakes })
      .then(result => setFinished({ mistakes, ...result })).catch(reason => setError(reason.message)).finally(() => setBusy(false))
  }, [session])

  async function skip() {
    setBusy(true)
    try {
      if (session) await api(`/game/mini-game-attempts/${session.attemptId}/skip`, 'POST', {})
      else await api(`/game/levels/${Number(id)}/mini-game-attempts`, 'POST', { skip: true })
    } catch { /* Skipping must never trap the student; the map reflects the server state either way. */ }
    navigate(session ? `/game/worlds/${session.world.id}` : '/game')
  }

  if (error && !session) return <><Notice>{error}</Notice><Link className="button outline" to="/game">{t('ක්‍රීඩා ප්‍රකාරයට', 'Back to Game Mode')}</Link></>
  if (!session) return <p role="status">{t('ක්‍රීඩාව සූදානම් කරමින්…', 'Getting the game ready…')}</p>
  const mapPath = `/game/worlds/${session.world.id}`
  const Game = games[session.miniGame.code]
  const lesson = session.miniGame.code === 'lesson_game' ? session.config as unknown as LessonConfig : null
  const title = t(session.miniGame.titleSi ?? session.miniGame.title, session.miniGame.title)

  if (finished) return <div className={`game-page world-g${session.world.grade}`}>
    <PageTitle title={t('නියමයි! ප්‍රසාද ක්‍රීඩාව සම්පූර්ණයි', 'Brilliant! Bonus game complete')} />
    <section className="panel result-hero passed">
      <span className="state-chip completed"><Icon name="check" size={15} /> {title}</span>
      <p>{t(`වැරදි උත්සාහ: ${finished.mistakes}`, `Mistakes: ${finished.mistakes}`)}</p>
      <RewardSummary rewards={finished.rewards} achievements={finished.newAchievements} />
      {!finished.rewards.xp && !finished.rewards.coins && <p className="meta">{t('මෙම මට්ටමේ ප්‍රසාද ත්‍යාග දැනටමත් ලැබී ඇත. නැවත ක්‍රීඩා කිරීම විනෝදය සඳහායි!', 'You already collected this level’s bonus. Replays are just for fun!')}</p>}
      <div className="form-actions"><Link className="button primary" to={mapPath}>{t('සිතියමට ', 'Back to map ')}<Icon name="right" size={17} /></Link></div>
    </section>
  </div>

  return <div className={`game-page world-g${session.world.grade}`}>
    <Link className="text-link back-link" to={mapPath}><Icon name="back" size={18} /> {worldName(locale, session.world.name)}</Link>
    <PageTitle title={`${t('ප්‍රසාද ක්‍රීඩාව', 'Bonus game')} · ${title}`}
      description={t(`මට්ටම ${session.level.number} · විකල්පයි — ඔබට ඕනෑම වේලාවක මඟ හැරිය හැක.`, `Level ${session.level.number} · Optional — you can skip at any time.`)}>
      <Button variant="outline" disabled={busy} onClick={() => void skip()}>{t('ක්‍රීඩාව මඟ හරින්න', 'Skip game')}</Button>
    </PageTitle>
    {error && <Notice>{error}</Notice>}
    <div className="minigame-layout">
      <section className="panel minigame-stage">
        <div className="minigame-toolbar" role="group" aria-label={t('ක්‍රීඩා පාලන', 'Game controls')}>
          <Button variant="outline" aria-pressed={paused} disabled={accessible} onClick={() => setPaused(!paused)}>{paused ? t('නැවත අරඹන්න', 'Resume') : t('විරාමය', 'Pause')}</Button>
          <Button variant="outline" aria-pressed={muted} onClick={() => setMuted(!muted)}>{muted ? t('ශබ්දය සක්‍රිය', 'Sound on') : t('නිහඬ', 'Mute')}</Button>
          <Button variant="outline" aria-pressed={reducedMotion} onClick={() => setReducedMotion(!reducedMotion)}>{t('අඩු චලනය', 'Reduced motion')}</Button>
          {!lesson && <Button variant="outline" aria-pressed={accessible} onClick={() => { setAccessible(!accessible); setPaused(false); setRun(run + 1) }}>{t('ප්‍රවේශ්‍ය පුවරුව', 'Accessible board')}</Button>}
          <span className="minigame-score" role="status" aria-live="polite">{progress}</span>
        </div>
        <div className="canvas-wrap">
          {lesson ? <LessonGamePlay key={session.attemptId} attemptId={session.attemptId} sessionToken={session.sessionToken} config={lesson} audio={audio}
            paused={paused} reducedMotion={reducedMotion} onProgress={setProgress} onComplete={complete} onRestart={() => setRun(run + 1)} />
            : Game ? <Game key={session.attemptId} config={session.config} bus={bus} audio={audio} paused={paused} reducedMotion={reducedMotion} accessible={accessible}
            mature={false} onProgress={setProgress} onComplete={complete} onRestart={() => setRun(run + 1)} />
            : <Notice>{t('මෙම ක්‍රීඩාව තවම ලබා ගත නොහැක.', 'This game is not available yet.')}</Notice>}
          {paused && !accessible && <div className="canvas-paused" aria-hidden="true">{t('විරාමයි', 'Paused')}</div>}
        </div>
      </section>
      <aside className="panel">
        <h2 className="panel-heading">{t('ක්‍රීඩා කරන ආකාරය', 'How to play')}</h2>
        <ol className="how-to">{(lesson ? lessonHowTo(t, lesson) : howToPlay(t, session.miniGame.code)).map(step => <li key={step}>{step}</li>)}</ol>
        <p className="meta">{t('මෙම ක්‍රීඩාව ඔබේ ප්‍රශ්නාවලි ලකුණුවලට හෝ ඊළඟ මට්ටමට බලපාන්නේ නැත.', 'This game never changes your quiz score or the next level.')}</p>
      </aside>
    </div>
  </div>
}
