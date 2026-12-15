import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import { api } from '../api'
import { useLanguage, type Translate } from '../language'
import { Button, Notice } from '../ui'
import type { AudioSystem } from './engine/AudioSystem'

/**
 * Lesson games (one per level; see LessonCatalog on the server). Every move goes to the server, which says
 * whether it was right — the answer key never reaches the browser. Built from real buttons, so it works with
 * a keyboard and screen readers without a separate accessible board.
 */
type Text = { si: string; en: string }
type Choice = { id: string; label: string }
type ChoiceConfig = { mode: 'choice'; style: 'balloons' | 'runner' | 'chests' | 'rockets'; rounds: { prompt: Text; choices: Choice[] }[]; required: number }
type MatchCard = { id: string; kind: 'prompt' | 'answer'; si?: string; en?: string; label?: string }
type MatchConfig = { mode: 'match'; style: 'match'; cards: MatchCard[]; pairs: number }
type SortConfig = { mode: 'sort'; style: 'sort'; bins: Text[]; items: Choice[]; required: number }
export type LessonConfig = (ChoiceConfig | MatchConfig | SortConfig) & { title: Text; topics: string[] }
type MoveResult = { correct: boolean; answer?: string | number; score: number; answered: number; mistakes: number }

type Props = {
  attemptId: number; sessionToken: string; config: LessonConfig; audio: AudioSystem; paused: boolean; reducedMotion: boolean
  onProgress: (text: string) => void; onComplete: (evidence: Record<string, unknown>, mistakes: number) => void; onRestart: () => void
}

/** "si|en" labels (and {si, en} objects) in the current language. */
function useLabel() {
  const { t } = useLanguage()
  return (value: string | Text | undefined) => {
    if (!value) return ''
    if (typeof value !== 'string') return t(value.si, value.en)
    const [si, en] = value.split('|')
    return en === undefined ? si : t(si, en)
  }
}

export function lessonHowTo(t: Translate, config: LessonConfig): string[] {
  if (config.mode === 'match') return [
    t('වම් පැත්තේ ප්‍රශ්නයක් තෝරන්න.', 'Pick a question card on the left.'),
    t('දකුණු පැත්තේ එහි පිළිතුර තෝරන්න.', 'Then pick its answer on the right.'),
    t(`යුගල ${config.pairs}ම ගැළපූ විට ජය!`, `Match all ${config.pairs} pairs to win!`),
  ]
  if (config.mode === 'sort') return [
    t('මැද ඇති කාඩ්පත කියවන්න.', 'Read the card in the middle.'),
    t('එය අයත් පෙට්ටිය තෝරන්න (හෝ අංක යතුර ඔබන්න).', 'Drop it in the right bin (or press its number key).'),
    t(`${config.items.length} න් ${config.required}ක් නිවැරදි විය යුතුය.`, `Get ${config.required} of ${config.items.length} right.`),
  ]
  const verb: Record<ChoiceConfig['style'], [string, string]> = {
    balloons: ['නිවැරදි බැලූනය පුපුරවන්න', 'Pop the balloon with the right answer'],
    runner: ['නිවැරදි ගේට්ටුව හරහා දුවන්න', 'Run through the gate with the right answer'],
    chests: ['නිධානය ඇති පෙට්ටිය අරින්න', 'Open the chest with the right answer'],
    rockets: ['නිවැරදි රොකට්ටුව ගුවන්ගත කරන්න', 'Launch the rocket with the right answer'],
  }
  return [
    t('ප්‍රශ්නය කියවන්න.', 'Read the question.'), t(...verb[config.style]) + '.',
    t(`වට ${config.rounds.length} න් ${config.required}ක් නිවැරදි විය යුතුය. පළමු පිළිතුර පමණක් ගණන් වේ.`, `Get ${config.required} of ${config.rounds.length} right. Only your first answer counts.`),
  ]
}

export function LessonGamePlay(props: Props) {
  const { t } = useLanguage()
  const { config, attemptId, sessionToken, audio, onProgress, onComplete, onRestart } = props
  const [failed, setFailed] = useState<{ score: number } | null>(null)
  const [error, setError] = useState('')
  const busy = useRef(false)

  async function send(move: Record<string, unknown>): Promise<MoveResult | null> {
    if (busy.current || props.paused) return null
    busy.current = true
    try {
      const result = await api<MoveResult>(`/game/mini-game-attempts/${attemptId}/moves`, 'POST', { sessionToken, ...move })
      if (result.correct) audio.match()
      else audio.miss()
      return result
    } catch (reason) { setError((reason as Error).message); return null } finally { busy.current = false }
  }

  function finish(score: number, required: number, mistakes: number) {
    if (score >= required) { audio.win(); onComplete({ done: true }, mistakes) }
    else setFailed({ score })
  }

  if (failed) {
    const need = config.mode === 'match' ? config.pairs : config.required
    return <div className="panel-inner lesson-retry">
      <Notice tone="info">{t(`ඔබට නිවැරදි ${failed.score}ක් ලැබුණා. අවසන් කිරීමට ${need}ක් අවශ්‍යයි. නැවත උත්සාහ කරන්න!`, `You got ${failed.score} right. You need ${need} to finish. Have another go!`)}</Notice>
      <Button onClick={onRestart}>{t('නැවත ක්‍රීඩා කරන්න', 'Play again')}</Button>
    </div>
  }
  return <div className={`lesson-game style-${config.style} ${props.reducedMotion ? 'calm' : ''} ${props.paused ? 'is-paused' : ''}`}>
    {error && <Notice>{error}</Notice>}
    {config.mode === 'choice' && <ChoiceBoard config={config} send={send} finish={finish} onProgress={onProgress} />}
    {config.mode === 'match' && <MatchBoard config={config} send={send} finish={finish} onProgress={onProgress} />}
    {config.mode === 'sort' && <SortBoard config={config} send={send} finish={finish} onProgress={onProgress} />}
  </div>
}

type BoardProps<C> = { config: C; send: (move: Record<string, unknown>) => Promise<MoveResult | null>; finish: (score: number, required: number, mistakes: number) => void; onProgress: (text: string) => void }

function Pips({ total, results, current }: { total: number; results: (boolean | undefined)[]; current: number }) {
  return <ol className="lesson-pips" aria-hidden="true">{Array.from({ length: total }, (_, i) =>
    <li key={i} className={results[i] === true ? 'ok' : results[i] === false ? 'miss' : i === current ? 'now' : ''} />)}</ol>
}

/* ---------- pick the answer: balloons, runner, chests, rockets ---------- */

function ChoiceBoard({ config, send, finish, onProgress }: BoardProps<ChoiceConfig>) {
  const { t } = useLanguage()
  const label = useLabel()
  const [round, setRound] = useState(0)
  const [results, setResults] = useState<(boolean | undefined)[]>([])
  const [picked, setPicked] = useState<{ id: string; correct: boolean; answer?: string } | null>(null)
  const [message, setMessage] = useState('')
  const score = results.filter(Boolean).length
  const current = config.rounds[round]
  useEffect(() => { onProgress(t(`නිවැරදි ${score} · අවශ්‍ය ${config.required}`, `Correct ${score} · need ${config.required}`)) }, [score]) // eslint-disable-line react-hooks/exhaustive-deps

  async function choose(choice: Choice) {
    if (picked) return
    const result = await send({ round, choice: choice.id })
    if (!result) return
    const answer = typeof result.answer === 'string' ? result.answer : undefined
    setPicked({ id: choice.id, correct: result.correct, answer })
    const right = config.rounds[round].choices.find(item => item.id === answer)
    setMessage(result.correct ? t('නියමයි! නිවැරදියි.', 'Brilliant! That’s right.') : t(`අහෝ! නිවැරදි පිළිතුර: ${label(right?.label)}`, `Not quite. The answer is ${label(right?.label)}.`))
    const next = [...results]
    next[round] = result.correct
    setResults(next)
    window.setTimeout(() => {
      if (round + 1 >= config.rounds.length) finish(next.filter(Boolean).length, config.required, next.filter(value => value === false).length)
      else { setRound(round + 1); setPicked(null); setMessage('') }
    }, result.correct ? 900 : 1700)
  }

  useEffect(() => {
    const keys = (event: KeyboardEvent) => {
      const index = Number(event.key) - 1
      if (index >= 0 && index < (current?.choices.length ?? 0) && !(event.target instanceof HTMLInputElement)) void choose(current.choices[index])
    }
    window.addEventListener('keydown', keys)
    return () => window.removeEventListener('keydown', keys)
  })

  if (!current) return null
  const state = (choice: Choice) => !picked ? '' : choice.id === picked.id ? (picked.correct ? 'right' : 'wrong') : choice.id === picked.answer ? 'reveal' : 'fade'
  return <div className="lesson-board choice-board">
    <Pips total={config.rounds.length} results={results} current={round} />
    <div className="lesson-scene">
      <Scenery style={config.style} />
      <div className="lesson-prompt" aria-live="polite"><span className="lesson-round">{t(`වටය ${round + 1}/${config.rounds.length}`, `Round ${round + 1} of ${config.rounds.length}`)}</span>
        <strong>{label(current.prompt)}</strong></div>
      <ul className={`lesson-choices count-${current.choices.length}`} key={round}>
        {current.choices.map((choice, index) => <li key={choice.id} style={{ ['--i' as string]: index }}>
          <button type="button" className={`lesson-choice ${state(choice)}`} disabled={!!picked} onClick={() => void choose(choice)}
            aria-label={`${index + 1}: ${label(choice.label)}`}>
            <ChoiceArt style={config.style} state={state(choice)} index={index} />
            <span className="choice-text">{label(choice.label)}</span>
          </button>
        </li>)}
      </ul>
      {config.style === 'runner' && <Runner lane={picked ? current.choices.findIndex(choice => choice.id === picked.id) : -1} lanes={current.choices.length} />}
    </div>
    <p className={`lesson-feedback ${picked ? (picked.correct ? 'ok' : 'miss') : ''}`} role="status">{message || t('අංක යතුරු 1–4 ද භාවිත කළ හැක.', 'Tip: number keys 1–4 also work.')}</p>
  </div>
}

function Scenery({ style }: { style: string }) {
  if (style === 'balloons') return <svg className="scene-art" viewBox="0 0 400 220" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
    <rect width="400" height="220" fill="#bfe9ff" /><circle cx="350" cy="40" r="22" fill="#ffe27a" />
    {[[60, 50], [250, 30], [160, 80]].map(([x, y]) => <g key={x} fill="#fff" opacity=".9"><ellipse cx={x} cy={y} rx="30" ry="11" /><ellipse cx={x + 14} cy={y - 7} rx="16" ry="11" /></g>)}
    <path d="M0 190 Q100 160 200 186 T400 178 V220 H0Z" fill="#8fd16f" /></svg>
  if (style === 'runner') return <svg className="scene-art" viewBox="0 0 400 220" preserveAspectRatio="none" aria-hidden="true">
    <rect width="400" height="220" fill="#7cc66b" /><path d="M120 0 H280 L360 220 H40 Z" fill="#d9b77e" />
    {[0, 1, 2, 3, 4, 5].map(i => <rect key={i} className="road-dash" x="196" y={i * 40} width="8" height="20" fill="#fff8" />)}</svg>
  if (style === 'chests') return <svg className="scene-art" viewBox="0 0 400 220" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
    <rect width="400" height="220" fill="#2d6a8f" /><rect y="140" width="400" height="80" fill="#f2d397" />
    <path d="M0 140 Q50 128 100 140 T200 140 T300 140 T400 140 V146 H0Z" fill="#fff4d6" />
    {[[40, 60], [330, 90], [200, 40]].map(([x, y]) => <circle key={x} cx={x} cy={y} r="4" fill="#bdf0ff" opacity=".7" />)}</svg>
  return <svg className="scene-art" viewBox="0 0 400 220" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
    <rect width="400" height="220" fill="#16204f" />
    {Array.from({ length: 30 }, (_, i) => <circle key={i} cx={(i * 53) % 400} cy={(i * 31) % 170} r={i % 5 ? 1 : 1.8} fill="#fff" opacity=".8" />)}
    <circle cx="350" cy="44" r="18" fill="#ff9f5a" /><rect y="196" width="400" height="24" fill="#3d4f99" /></svg>
}

const balloonColors = ['#ff5c7a', '#3f8cff', '#ffc53d', '#3cc47c']

function ChoiceArt({ style, state, index }: { style: string; state: string; index: number }) {
  const color = balloonColors[index % 4]
  if (style === 'balloons') return <svg className="choice-art" viewBox="0 0 80 110" aria-hidden="true">
    <path d="M40 78 Q44 92 38 108" stroke="#7a6a5a" strokeWidth="1.5" fill="none" />
    <ellipse cx="40" cy="40" rx="32" ry="38" fill={color} /><path d="M35 77 L45 77 L40 84 Z" fill={color} />
    <ellipse cx="28" cy="24" rx="7" ry="11" fill="#fff" opacity=".45" /></svg>
  if (style === 'chests') return <svg className="choice-art" viewBox="0 0 100 80" aria-hidden="true">
    {state === 'right' && <g className="coins">{[30, 50, 70].map(x => <circle key={x} cx={x} cy="22" r="8" fill="#ffd23f" stroke="#c99a00" strokeWidth="2" />)}</g>}
    <rect x="10" y="38" width="80" height="38" rx="5" fill="#9a5a2b" stroke="#5e3416" strokeWidth="3" />
    <path className="lid" d={state === 'right' || state === 'wrong' ? 'M10 38 L18 12 L90 12 L90 18 Z' : 'M10 38 Q50 14 90 38 Z'} fill="#b8733a" stroke="#5e3416" strokeWidth="3" />
    <rect x="44" y="40" width="12" height="14" rx="2" fill="#ffd23f" stroke="#5e3416" strokeWidth="2" /><path d="M10 52 H90" stroke="#5e3416" strokeWidth="3" /></svg>
  if (style === 'rockets') return <svg className="choice-art" viewBox="0 0 70 110" aria-hidden="true">
    {state === 'right' && <path className="flame" d="M26 86 Q35 112 44 86 Z" fill="#ffb02e" />}
    <path d="M35 6 Q54 30 52 80 H18 Q16 30 35 6 Z" fill="#f4f6fa" stroke="#8a8f99" strokeWidth="2.5" />
    <circle cx="35" cy="40" r="8" fill={color} stroke="#2b3142" strokeWidth="2.5" />
    <path d="M18 62 L6 86 L18 80 Z M52 62 L64 86 L52 80 Z" fill={color} /></svg>
  return <svg className="choice-art" viewBox="0 0 100 60" aria-hidden="true">
    <rect x="6" y="6" width="88" height="48" rx="10" fill={color} stroke="#ffffffaa" strokeWidth="3" />
    <path d="M6 20 H94" stroke="#ffffff55" strokeWidth="4" /></svg>
}

function Runner({ lane, lanes }: { lane: number; lanes: number }) {
  const x = lane < 0 ? 50 : ((lane + 0.5) / lanes) * 100
  return <svg className={`runner-kid ${lane >= 0 ? 'go' : ''}`} style={{ left: `${x}%` }} viewBox="0 0 40 60" aria-hidden="true">
    <circle cx="20" cy="12" r="9" fill="#c98a5f" stroke="#3a2a22" strokeWidth="2" /><path d="M11 10 Q20 0 29 10" fill="#2b2321" />
    <rect x="11" y="22" width="18" height="20" rx="6" fill="#3f7be0" stroke="#3a2a22" strokeWidth="2" />
    <path className="leg-a" d="M16 42 L12 56" stroke="#2f3b63" strokeWidth="5" strokeLinecap="round" />
    <path className="leg-b" d="M24 42 L28 56" stroke="#2f3b63" strokeWidth="5" strokeLinecap="round" /></svg>
}

/* ---------- match the pairs ---------- */

function MatchBoard({ config, send, finish, onProgress }: BoardProps<MatchConfig>) {
  const { t } = useLanguage()
  const label = useLabel()
  const prompts = useMemo(() => config.cards.filter(card => card.kind === 'prompt'), [config])
  const answers = useMemo(() => config.cards.filter(card => card.kind === 'answer'), [config])
  const [selected, setSelected] = useState<MatchCard>()
  const [matched, setMatched] = useState<string[]>([])
  const [wrong, setWrong] = useState<string[]>([])
  const [message, setMessage] = useState('')
  const [mistakes, setMistakes] = useState(0)
  useEffect(() => { onProgress(t(`යුගල ${matched.length / 2}/${config.pairs}`, `Pairs ${matched.length / 2}/${config.pairs}`)) }, [matched]) // eslint-disable-line react-hooks/exhaustive-deps

  async function pick(card: MatchCard) {
    if (matched.includes(card.id)) return
    if (!selected || selected.kind === card.kind) { setSelected(card); return }
    const pair = [selected, card]
    setSelected(undefined)
    const result = await send({ a: pair[0].id, b: pair[1].id })
    if (!result) return
    if (result.correct) {
      const next = [...matched, pair[0].id, pair[1].id]
      setMatched(next)
      setMessage(t('ගැළපේ!', 'It’s a match!'))
      if (next.length / 2 >= config.pairs) window.setTimeout(() => finish(config.pairs, config.pairs, result.mistakes), 700)
    } else {
      setMistakes(result.mistakes)
      setWrong(pair.map(item => item.id))
      setMessage(t('ඒවා ගැළපෙන්නේ නැත. නැවත උත්සාහ කරන්න.', 'Those don’t match. Try again.'))
      window.setTimeout(() => setWrong([]), 700)
    }
  }

  const card = (item: MatchCard, index: number) => <li key={item.id} style={{ ['--i' as string]: index }}>
    <button type="button" className={`match-card ${item.kind} ${selected?.id === item.id ? 'selected' : ''} ${matched.includes(item.id) ? 'done' : ''} ${wrong.includes(item.id) ? 'wrong' : ''}`}
      disabled={matched.includes(item.id)} aria-pressed={selected?.id === item.id} onClick={() => void pick(item)}>
      {item.kind === 'prompt' ? label({ si: item.si ?? '', en: item.en ?? '' }) : label(item.label)}
    </button></li>
  return <div className="lesson-board match-board">
    <div className="match-columns">
      <div><h3>{t('ප්‍රශ්න', 'Questions')}</h3><ul>{prompts.map(card)}</ul></div>
      <div><h3>{t('පිළිතුරු', 'Answers')}</h3><ul>{answers.map(card)}</ul></div>
    </div>
    <p className="lesson-feedback" role="status">{message || t(`වැරදි: ${mistakes}`, `Mistakes: ${mistakes}`)}</p>
  </div>
}

/* ---------- sort into bins ---------- */

const binColors = ['#3f8cff', '#ff7a45', '#3cc47c', '#b468f2']

function SortBoard({ config, send, finish, onProgress }: BoardProps<SortConfig>) {
  const { t } = useLanguage()
  const label = useLabel()
  const [index, setIndex] = useState(0)
  const [results, setResults] = useState<(boolean | undefined)[]>([])
  const [flash, setFlash] = useState<{ bin: number; correct: boolean; answer?: number } | null>(null)
  const [message, setMessage] = useState('')
  const [counts, setCounts] = useState<number[]>(config.bins.map(() => 0))
  const score = results.filter(Boolean).length
  const item = config.items[index]
  useEffect(() => { onProgress(t(`නිවැරදි ${score} · අවශ්‍ය ${config.required}`, `Correct ${score} · need ${config.required}`)) }, [score]) // eslint-disable-line react-hooks/exhaustive-deps

  async function drop(bin: number) {
    if (flash || !item) return
    const result = await send({ item: item.id, bin })
    if (!result) return
    const answer = typeof result.answer === 'number' ? result.answer : undefined
    setFlash({ bin, correct: result.correct, answer })
    setCounts(current => current.map((count, i) => i === (answer ?? bin) ? count + 1 : count))
    setMessage(result.correct ? t('හරියටම හරි!', 'Spot on!') : t(`මෙය අයත් වන්නේ: ${label(config.bins[answer ?? 0])}`, `That one belongs in “${label(config.bins[answer ?? 0])}”.`))
    const next = [...results]
    next[index] = result.correct
    setResults(next)
    window.setTimeout(() => {
      if (index + 1 >= config.items.length) finish(next.filter(Boolean).length, config.required, next.filter(value => value === false).length)
      else { setIndex(index + 1); setFlash(null); setMessage('') }
    }, result.correct ? 700 : 1500)
  }

  useEffect(() => {
    const keys = (event: KeyboardEvent) => { const bin = Number(event.key) - 1; if (bin >= 0 && bin < config.bins.length) void drop(bin) }
    window.addEventListener('keydown', keys)
    return () => window.removeEventListener('keydown', keys)
  })

  return <div className="lesson-board sort-board">
    <Pips total={config.items.length} results={results} current={index} />
    <div className="sort-stage">
      {item && <div key={item.id} className={`sort-item ${flash ? (flash.correct ? 'right' : 'wrong') : ''}`} aria-live="polite">
        <span className="meta">{t(`කාඩ්පත ${index + 1}/${config.items.length}`, `Card ${index + 1} of ${config.items.length}`)}</span>
        <strong>{label(item.label)}</strong></div>}
    </div>
    <ul className={`sort-bins count-${config.bins.length}`}>{config.bins.map((bin, i) => <li key={i}>
      <button type="button" className={`sort-bin ${flash?.bin === i ? (flash.correct ? 'right' : 'wrong') : ''} ${flash && !flash.correct && flash.answer === i ? 'reveal' : ''}`}
        style={{ ['--bin' as string]: binColors[i % 4] }} disabled={!!flash} onClick={() => void drop(i)} aria-label={`${i + 1}: ${label(bin)}`}>
        <BinArt count={counts[i]} />
        <span>{i + 1}. {label(bin)}</span>
      </button></li>)}</ul>
    <p className={`lesson-feedback ${flash ? (flash.correct ? 'ok' : 'miss') : ''}`} role="status">{message || t('අංක යතුර ඔබා ද තැබිය හැක.', 'Tip: press a number key to drop.')}</p>
  </div>
}

function BinArt({ count }: { count: number }): ReactNode {
  return <svg className="bin-art" viewBox="0 0 80 56" aria-hidden="true">
    {Array.from({ length: Math.min(count, 6) }, (_, i) => <rect key={i} x={14 + (i % 3) * 18} y={18 - Math.floor(i / 3) * 9} width="14" height="10" rx="2" fill="#ffffffcc" />)}
    <path d="M6 22 H74 L66 54 H14 Z" fill="currentColor" opacity=".9" /><rect x="4" y="18" width="72" height="8" rx="4" fill="currentColor" />
  </svg>
}
