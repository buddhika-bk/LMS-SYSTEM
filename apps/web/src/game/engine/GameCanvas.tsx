import { useEffect, useRef, useState } from 'react'
import { api } from '../../api'
import type { AudioSystem } from './AudioSystem'
import type { GameEventBus } from './GameEventBus'

export type SceneKey = 'equation_match' | 'number_runner' | 'shape_builder' | 'strategy_arena'

const scenes = {
  equation_match: () => import('./scenes/EquationMatchScene').then(module => module.EquationMatchScene),
  number_runner: () => import('./scenes/NumberRunnerScene').then(module => module.NumberRunnerScene),
  shape_builder: () => import('./scenes/ShapeBuilderScene').then(module => module.ShapeBuilderScene),
  strategy_arena: () => import('./scenes/StrategyArenaScene').then(module => module.StrategyArenaScene),
}

export const CANVAS_SIZE = { width: 720, height: 470 }

/** Best-effort report to the server log (report §21); never blocks or throws. */
function reportClientError(kind: 'canvas_load' | 'scene_error', scene: SceneKey, error: unknown) {
  const message = error instanceof Error ? error.message : String(error)
  void api('/game/client-errors', 'POST', { kind, scene, message: message.slice(0, 300) }).catch(() => undefined)
}

type Props = {
  scene: SceneKey
  /** Fixed data for this board, set once when the game starts. */
  setup: Record<string, unknown>
  /** Values React keeps updating (round, positions, display options); pushed into the Phaser registry. */
  live: Record<string, unknown>
  bus: GameEventBus
  audio: AudioSystem
  paused: boolean
  label: string
  failedText: string
}

/**
 * Hosts one Phaser game for the active route (report §11). Phaser and the scene are imported lazily so they
 * never enter the main bundle, and the instance is destroyed when the route unmounts or the board changes.
 */
export function GameCanvas({ scene, setup, live, bus, audio, paused, label, failedText }: Props) {
  const host = useRef<HTMLDivElement>(null)
  const game = useRef<import('phaser').Game | null>(null)
  const liveRef = useRef(live)
  liveRef.current = live
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    let cancelled = false
    void Promise.all([import('phaser'), scenes[scene]()]).then(([{ default: Phaser }, Scene]) => {
      if (cancelled || !host.current) return
      const instance = new Phaser.Game({
        type: Phaser.AUTO,
        parent: host.current,
        width: CANVAS_SIZE.width,
        height: CANVAS_SIZE.height,
        transparent: true,
        scale: { mode: Phaser.Scale.FIT, autoCenter: Phaser.Scale.CENTER_HORIZONTALLY },
        audio: { noAudio: true },
        banner: false,
        scene: [],
      })
      instance.registry.set({ ...setup, ...liveRef.current, bus, audio })
      try {
        instance.scene.add(scene, Scene, true)
      } catch (error) {
        reportClientError('scene_error', scene, error)
        throw error
      }
      game.current = instance
    }).catch(error => {
      if (cancelled) return
      setFailed(true)
      reportClientError('canvas_load', scene, error)
    })
    return () => {
      cancelled = true
      game.current?.destroy(true)
      game.current = null
    }
  }, [scene, setup]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    const registry = game.current?.registry
    if (!registry) return
    for (const [key, value] of Object.entries(live)) {
      if (registry.get(key) !== value) registry.set(key, value)
    }
  }, [live])

  useEffect(() => {
    const manager = game.current?.scene
    if (!manager) return
    if (paused) manager.pause(scene)
    else manager.resume(scene)
  }, [paused, scene])

  if (failed) return <p role="alert" className="meta">{failedText}</p>
  return <div ref={host} className="game-canvas" role="img" aria-label={label} />
}
