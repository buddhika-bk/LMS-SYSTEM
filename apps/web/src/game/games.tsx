import { useEffect, useMemo, useState, type FormEvent } from 'react'
import { useLanguage, type Translate } from '../language'
import { Button, Field, Notice } from '../ui'
import { applyCard, moveProblem, samePoint, type ArenaConfig, type Card, type Point } from './engine/arena'
import type { AudioSystem } from './engine/AudioSystem'
import { EquationMatchBoard, type Tile } from './engine/equationMatch'
import { GameCanvas } from './engine/GameCanvas'
import type { GameEventBus } from './engine/GameEventBus'
import { labelValue } from './engine/values'

export type GameProps = {
  config: Record<string, unknown>
  bus: GameEventBus
  audio: AudioSystem
  paused: boolean
  reducedMotion: boolean
  accessible: boolean
  mature: boolean
  onProgress: (text: string) => void
  onComplete: (evidence: Record<string, unknown>, mistakes: number) => void
  onRestart: () => void
}

function useCanvasLabels(t: Translate) {
  return { failedText: t('ක්‍රීඩාව පූරණය කළ නොහැකි විය. ප්‍රවේශ්‍ය පුවරුව භාවිත කරන්න.', 'The game could not load. Use the accessible board instead.') }
}

/* ---------------------------------- Equation Match ---------------------------------- */

export function EquationMatchGame({ config, bus, audio, paused, reducedMotion, accessible, mature, onProgress, onComplete }: GameProps) {
  const { t } = useLanguage()
  const tiles = config.tiles as Tile[]
  const total = Number(config.pairsRequired)
  const setup = useMemo(() => ({ tiles, mature }), [tiles, mature])
  const live = useMemo(() => ({ reducedMotion }), [reducedMotion])
  useEffect(() => {
    onProgress(t(`යුගල 0/${total}`, `Pairs 0/${total}`))
    const offMatch = bus.on('match', event => onProgress(t(`යුගල ${event.matched}/${total}`, `Pairs ${event.matched}/${total}`)))
    const offComplete = bus.on('complete', event => onComplete(event.evidence, event.mistakes))
    return () => { offMatch(); offComplete() }
  }, [bus, total, accessible]) // eslint-disable-line react-hooks/exhaustive-deps
  if (accessible) return <AccessiblePairs tiles={tiles} bus={bus} audio={audio} />
  return <GameCanvas scene="equation_match" setup={setup} live={live} bus={bus} audio={audio} paused={paused}
    label={t('සමීකරණ ගැළපීමේ ක්‍රීඩා පුවරුව', 'Equation Match game board')} {...useCanvasLabels(t)} />
}

function AccessiblePairs({ tiles, bus, audio }: { tiles: Tile[]; bus: GameEventBus; audio: AudioSystem }) {
  const { t } = useLanguage()
  const board = useMemo(() => new EquationMatchBoard(tiles), [tiles])
  const [selected, setSelected] = useState<Tile>()
  const [message, setMessage] = useState('')
  const [, redraw] = useState(0)

  function pick(tile: Tile) {
    if (!selected) { setSelected(tile); audio.select(); return }
    if (selected.id === tile.id) { setSelected(undefined); return }
    const first = selected
    setSelected(undefined)
    if (board.attempt(first, tile)) {
      audio.match()
      setMessage(t(`${first.label} සහ ${tile.label} ගැළපේ!`, `${first.label} and ${tile.label} match!`))
      bus.emit('match', { pair: [first.id, tile.id], matched: board.pairs.length, total: board.total })
      if (board.done) { audio.win(); bus.emit('complete', { evidence: { pairs: [...board.pairs] }, mistakes: board.mistakes }) }
    } else {
      audio.miss()
      setMessage(t(`${first.label} සහ ${tile.label} සමාන නැත. නැවත උත්සාහ කරන්න.`, `${first.label} and ${tile.label} are not equal. Try again.`))
      bus.emit('miss', { mistakes: board.mistakes })
    }
    redraw(value => value + 1)
  }

  return <div>
    <ul className="access-board">{tiles.map(tile => {
      const cleared = board.isCleared(tile.id)
      return <li key={tile.id}><button type="button" disabled={cleared} aria-pressed={selected?.id === tile.id} className={selected?.id === tile.id ? 'selected' : ''} onClick={() => pick(tile)}>
        {cleared ? <span className="sr-only">{t('ගැළපූ', 'Matched')} </span> : null}{tile.label}{cleared ? ' ✓' : ''}</button></li>
    })}</ul>
    <p className="meta" role="status" aria-live="polite">{message}</p>
  </div>
}

/* ---------------------------------- Number Runner ---------------------------------- */

type RunnerRound = { target: string; gates: Tile[] }

export function NumberRunnerGame({ config, bus, audio, paused, reducedMotion, accessible, mature, onProgress, onComplete, onRestart }: GameProps) {
  const { t } = useLanguage()
  const rounds = config.rounds as RunnerRound[]
  const required = Number(config.requiredCorrect)
  const [correct, setCorrect] = useState(0)
  const [failed, setFailed] = useState<number | null>(null)
  const setup = useMemo(() => ({ rounds, mature }), [rounds, mature])
  const live = useMemo(() => ({ reducedMotion }), [reducedMotion])

  useEffect(() => {
    let right = 0
    setCorrect(0)
    onProgress(t(`නිවැරදි 0 · අවශ්‍ය ${required}`, `Correct 0 · need ${required}`))
    const offGate = bus.on('gate', event => {
      if (event.correct) right += 1
      setCorrect(right)
      onProgress(t(`නිවැරදි ${right} · අවශ්‍ය ${required}`, `Correct ${right} · need ${required}`))
    })
    const offComplete = bus.on('complete', event => {
      if (right >= required) { audio.win(); onComplete(event.evidence, event.mistakes) }
      else setFailed(right)
    })
    return () => { offGate(); offComplete() }
  }, [bus, required, accessible]) // eslint-disable-line react-hooks/exhaustive-deps

  if (failed !== null) return <div className="panel-inner">
    <Notice tone="info">{t(`ඔබට නිවැරදි ගේට්ටු ${failed}ක් ලැබුණා. අවසන් කිරීමට ${required}ක් අවශ්‍යයි.`, `You reached ${failed} correct gates. You need ${required} to finish.`)}</Notice>
    <Button onClick={onRestart}>{t('නැවත ධාවනය කරන්න', 'Run again')}</Button>
  </div>
  if (accessible) return <AccessibleRunner rounds={rounds} bus={bus} audio={audio} correct={correct} />
  return <>
    <p className="meta">{t('ඉලක්කයට සමාන ගේට්ටුව හරහා යන්න. ← → යතුරු හෝ පාර මත තට්ටු කරන්න.', 'Run through the gate equal to the target. Use ← → keys or tap a lane.')}</p>
    <GameCanvas scene="number_runner" setup={setup} live={live} bus={bus} audio={audio} paused={paused}
      label={t('අංක ධාවකයාගේ මාර්ගය', 'Number Runner course')} {...useCanvasLabels(t)} />
  </>
}

function AccessibleRunner({ rounds, bus, audio, correct }: { rounds: RunnerRound[]; bus: GameEventBus; audio: AudioSystem; correct: number }) {
  const { t } = useLanguage()
  const [index, setIndex] = useState(0)
  const [choices, setChoices] = useState<string[]>([])
  const [message, setMessage] = useState('')
  const round = rounds[index]
  if (!round) return <p role="status">{t(`නිවැරදි ${correct}/${rounds.length}`, `${correct} of ${rounds.length} correct`)}</p>

  function choose(gate: Tile) {
    const right = labelValue(gate.label) === labelValue(round.target)
    if (right) audio.match()
    else audio.miss()
    setMessage(right ? t(`${gate.label} = ${round.target} ✓`, `${gate.label} = ${round.target} ✓`) : t(`${gate.label} ≠ ${round.target}`, `${gate.label} ≠ ${round.target}`))
    const next = [...choices, gate.id]
    setChoices(next)
    bus.emit('gate', { round: index, gateId: gate.id, correct: right })
    if (index + 1 === rounds.length) bus.emit('complete', { evidence: { choices: next }, mistakes: next.length - correct - (right ? 1 : 0) })
    setIndex(index + 1)
  }

  return <div className="runner-access">
    <p className="runner-target" aria-live="polite">{t(`ගේට්ටුව ${index + 1}/${rounds.length}`, `Gate ${index + 1} of ${rounds.length}`)}: <strong>= {round.target}</strong></p>
    <ul className="access-board three">{round.gates.map(gate => <li key={gate.id}><button type="button" onClick={() => choose(gate)}>{gate.label}</button></li>)}</ul>
    <p className="meta" role="status" aria-live="polite">{message}</p>
  </div>
}

/* ---------------------------------- Shape Builder ---------------------------------- */

type ShapeRound = { shape: 'rectangle' | 'square' | 'triangle'; area: number; perimeter?: number }

export function meetsShape(round: ShapeRound, w: number, h: number) {
  if (round.shape === 'square') return w === h && w * h === round.area
  if (round.shape === 'triangle') return w * h === 2 * round.area
  return w * h === round.area && (round.perimeter === undefined || 2 * (w + h) === round.perimeter)
}

function shapePrompt(t: Translate, round: ShapeRound) {
  if (round.shape === 'square') return t(`වර්ගඵලය ${round.area} වන සමචතුරස්‍රයක් අඳින්න.`, `Draw a square with area ${round.area}.`)
  if (round.shape === 'triangle') return t(`වර්ගඵලය ${round.area} වන සෘජුකෝණී ත්‍රිකෝණයක් අඳින්න.`, `Draw a right-angled triangle with area ${round.area}.`)
  return round.perimeter
    ? t(`වර්ගඵලය ${round.area} සහ පරිමිතිය ${round.perimeter} වන සෘජුකෝණාස්‍රයක් අඳින්න.`, `Draw a rectangle with area ${round.area} and perimeter ${round.perimeter}.`)
    : t(`වර්ගඵලය ${round.area} වන සෘජුකෝණාස්‍රයක් අඳින්න.`, `Draw a rectangle with area ${round.area}.`)
}

export function ShapeBuilderGame({ config, bus, audio, paused, reducedMotion, accessible, mature, onProgress, onComplete }: GameProps) {
  const { t } = useLanguage()
  const rounds = config.rounds as ShapeRound[]
  const grid = config.grid as { width: number; height: number }
  const [index, setIndex] = useState(0)
  const [shapes, setShapes] = useState<{ w: number; h: number }[]>([])
  const [mistakes, setMistakes] = useState(0)
  const [message, setMessage] = useState('')
  const round = rounds[Math.min(index, rounds.length - 1)]
  const setup = useMemo(() => ({ grid, mature }), [grid, mature])
  const live = useMemo(() => ({ round, reducedMotion }), [round, reducedMotion])

  useEffect(() => { onProgress(t(`හැඩය ${Math.min(index + 1, rounds.length)}/${rounds.length}`, `Shape ${Math.min(index + 1, rounds.length)} of ${rounds.length}`)) }, [index]) // eslint-disable-line react-hooks/exhaustive-deps

  function check(w: number, h: number) {
    if (index >= rounds.length) return
    const area = round.shape === 'triangle' ? (w * h) / 2 : w * h
    if (meetsShape(round, w, h)) {
      audio.match()
      const next = [...shapes, { w, h }]
      setShapes(next)
      setMessage(t(`නියමයි! ${w} × ${h}${round.shape === 'triangle' ? ' ÷ 2' : ''} = ${area}`, `Great! ${w} × ${h}${round.shape === 'triangle' ? ' ÷ 2' : ''} = ${area}`))
      if (next.length === rounds.length) { audio.win(); onComplete({ shapes: next }, mistakes) }
      setIndex(index + 1)
      return
    }
    audio.miss()
    setMistakes(mistakes + 1)
    const perimeter = round.perimeter ? t(`, පරිමිතිය ${2 * (w + h)}`, `, perimeter ${2 * (w + h)}`) : ''
    setMessage(round.shape === 'square' && w !== h
      ? t('සමචතුරස්‍රයක පැති සමාන විය යුතුය.', 'A square needs equal sides.')
      : t(`ඔබේ හැඩයේ වර්ගඵලය ${area}${perimeter}. නැවත උත්සාහ කරන්න.`, `Your shape has area ${area}${perimeter}. Try again.`))
  }

  useEffect(() => bus.on('shape', ({ w, h }) => check(w, h)))

  return <div className="shape-game">
    <p className="shape-prompt" aria-live="polite"><strong>{shapePrompt(t, round)}</strong></p>
    {accessible
      ? <ShapeInputs grid={grid} triangle={round.shape === 'triangle'} onCheck={check} />
      : <>
        <p className="meta">{round.shape === 'triangle'
          ? t('ජාලය මත අදින්න. ඔබ ඇදීම ආරම්භ කළ කොටුවේ සෘජු කෝණය පිහිටයි.', 'Drag across the grid. The right angle sits where you start dragging.')
          : t('ජාලය මත එක් කොනක සිට ප්‍රතිවිරුද්ධ කොනට අදින්න.', 'Drag from one corner to the opposite corner on the grid.')}</p>
        <GameCanvas scene="shape_builder" setup={setup} live={live} bus={bus} audio={audio} paused={paused}
          label={t('හැඩ සාදන ජාලය', 'Shape Builder grid')} {...useCanvasLabels(t)} />
      </>}
    <p className="meta" role="status" aria-live="polite">{message}</p>
  </div>
}

function ShapeInputs({ grid, triangle, onCheck }: { grid: { width: number; height: number }; triangle: boolean; onCheck: (w: number, h: number) => void }) {
  const { t } = useLanguage()
  const [w, setW] = useState('')
  const [h, setH] = useState('')
  function submit(event: FormEvent) {
    event.preventDefault()
    onCheck(Number(w), Number(h))
  }
  return <form className="shape-inputs" onSubmit={submit}>
    <Field label={triangle ? t('පාදය (කොටු)', 'Base (squares)') : t('පළල (කොටු)', 'Width (squares)')}><input required type="number" min={1} max={grid.width} value={w} onChange={event => setW(event.target.value)} /></Field>
    <Field label={t('උස (කොටු)', 'Height (squares)')}><input required type="number" min={1} max={grid.height} value={h} onChange={event => setH(event.target.value)} /></Field>
    <Button type="submit">{t('පරීක්ෂා කරන්න', 'Check')}</Button>
  </form>
}

/* ---------------------------------- Strategy Arena ---------------------------------- */

function cardLabel(t: Translate, card: Card) {
  const sign = (n: number) => (n > 0 ? `+${n}` : n < 0 ? `−${Math.abs(n)}` : '0')
  switch (card.kind) {
    case 'translate': return t(`චලනය (${sign(card.dx ?? 0)}, ${sign(card.dy ?? 0)})`, `Translate (${sign(card.dx ?? 0)}, ${sign(card.dy ?? 0)})`)
    case 'reflect_x': return t('x-අක්ෂයේ පරාවර්තනය', 'Reflect in the x-axis')
    case 'reflect_y': return t('y-අක්ෂයේ පරාවර්තනය', 'Reflect in the y-axis')
    case 'rotate_90': return t('O වටා 90° දක්ෂිණාවර්ත භ්‍රමණය', 'Rotate 90° clockwise about O')
    case 'rotate_180': return t('O වටා 180° භ්‍රමණය', 'Rotate 180° about O')
    case 'reflect_yx': return t('y = x රේඛාවේ පරාවර්තනය', 'Reflect in the line y = x')
  }
}

const pointText = ([x, y]: Point) => `(${x < 0 ? `−${-x}` : x}, ${y < 0 ? `−${-y}` : y})`

export function StrategyArenaGame({ config, bus, audio, paused, reducedMotion, accessible, onProgress, onComplete }: GameProps) {
  const { t } = useLanguage()
  const arena = config as unknown as ArenaConfig
  const [trail, setTrail] = useState<Point[]>([arena.start])
  const [moves, setMoves] = useState<string[]>([])
  const [mistakes, setMistakes] = useState(0)
  const [message, setMessage] = useState('')
  const position = trail[trail.length - 1]
  const done = samePoint(position, arena.target)
  const setup = useMemo(() => ({ arena }), [arena])
  const live = useMemo(() => ({ position, trail, reducedMotion }), [position, trail, reducedMotion])

  useEffect(() => { onProgress(t(`චලන ${moves.length}/${arena.maxMoves}`, `Moves ${moves.length}/${arena.maxMoves}`)) }, [moves.length]) // eslint-disable-line react-hooks/exhaustive-deps

  function play(card: Card) {
    const problem = moveProblem(arena, card, position)
    if (problem) {
      audio.miss()
      setMistakes(mistakes + 1)
      setMessage(problem === 'outside' ? t('එම චලනය පුවරුවෙන් පිටතට යයි.', 'That move leaves the board.') : t('එම ලක්ෂ්‍යය අවහිරයි.', 'That point is blocked.'))
      return
    }
    const next = applyCard(card, position)
    const nextMoves = [...moves, card.id]
    setTrail([...trail, next])
    setMoves(nextMoves)
    setMessage(t(`ටෝකනය දැන් ${pointText(next)} හි.`, `Token is now at ${pointText(next)}.`))
    if (samePoint(next, arena.target)) { audio.win(); onComplete({ moves: nextMoves }, mistakes) }
    else audio.select()
  }

  const outOfMoves = moves.length >= arena.maxMoves && !done
  return <div className="arena-game">
    <p className="shape-prompt"><strong>{t(`${pointText(arena.start)} සිට ${pointText(arena.target)} ★ වෙත චලන ${arena.maxMoves}කින් හෝ අඩුවෙන් යන්න.`, `Move from ${pointText(arena.start)} to ★ ${pointText(arena.target)} in ${arena.maxMoves} moves or fewer.`)}</strong></p>
    <div className="arena-layout">
      {accessible ? <ArenaGrid arena={arena} position={position} /> : <GameCanvas scene="strategy_arena" setup={setup} live={live} bus={bus} audio={audio} paused={paused}
        label={t(`ඛණ්ඩාංක පුවරුව. ටෝකනය ${pointText(position)} හි.`, `Coordinate board. Token at ${pointText(position)}.`)} failedText={t('පුවරුව පූරණය කළ නොහැකි විය. ප්‍රවේශ්‍ය පුවරුව භාවිත කරන්න.', 'The board could not load. Use the accessible board instead.')} />}
      <div className="arena-cards">
        <h3>{t('කාඩ්පත්', 'Cards')}</h3>
        <ul>{arena.cards.map(card => <li key={card.id}><Button variant="outline" className="full" disabled={done || outOfMoves} onClick={() => play(card)}>{cardLabel(t, card)}</Button></li>)}</ul>
        <div className="form-actions">
          <Button variant="text" disabled={!moves.length || done} onClick={() => { setTrail(trail.slice(0, -1)); setMoves(moves.slice(0, -1)) }}>{t('අහෝසි කරන්න', 'Undo')}</Button>
          <Button variant="text" disabled={!moves.length || done} onClick={() => { setTrail([arena.start]); setMoves([]); setMessage('') }}>{t('යළි අරඹන්න', 'Reset')}</Button>
        </div>
        {outOfMoves && <Notice tone="info">{t('චලන අවසන්. අහෝසි කරන්න හෝ යළි අරඹන්න.', 'Out of moves. Undo or reset to try another route.')}</Notice>}
        <p className="meta" role="status" aria-live="polite">{message}</p>
      </div>
    </div>
  </div>
}

function ArenaGrid({ arena, position }: { arena: ArenaConfig; position: Point }) {
  const { t } = useLanguage()
  const values = Array.from({ length: arena.limit * 2 + 1 }, (_, i) => i - arena.limit)
  return <table className="arena-grid" aria-label={t('ඛණ්ඩාංක පුවරුව', 'Coordinate board')}>
    <tbody>{[...values].reverse().map(y => <tr key={y}><th scope="row">{y}</th>{values.map(x => {
      const point: Point = [x, y]
      const isToken = samePoint(point, position)
      const isTarget = samePoint(point, arena.target)
      const blocked = arena.blocked.some(cell => samePoint(cell, point))
      const label = isToken ? t('ටෝකනය', 'token') : isTarget ? t('ඉලක්කය', 'target') : blocked ? t('අවහිරයි', 'blocked') : ''
      return <td key={x} className={`${blocked ? 'blocked' : ''} ${isTarget ? 'target' : ''}`} aria-label={label ? `${pointText(point)} ${label}` : undefined}>
        {isToken ? '●' : isTarget ? '★' : blocked ? '✕' : ''}</td>
    })}</tr>)}
    <tr><th scope="col" aria-hidden="true" />{values.map(x => <th key={x} scope="col">{x}</th>)}</tr></tbody>
  </table>
}
