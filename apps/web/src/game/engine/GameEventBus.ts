/**
 * The only channel from a Phaser scene to React (report §3, §11). Scenes emit gameplay events; React decides
 * what to send to Laravel. Data flowing the other way goes through the Phaser registry. Scenes never call the
 * API and never see answer keys or balances.
 */
export type MiniGameEvents = {
  match: { pair: [string, string]; matched: number; total: number }
  miss: { mistakes: number }
  gate: { round: number; gateId: string | null; correct: boolean }
  shape: { w: number; h: number }
  complete: { evidence: Record<string, unknown>; mistakes: number }
}

type Handler<T> = (payload: T) => void

export class GameEventBus {
  private handlers = new Map<keyof MiniGameEvents, Set<Handler<never>>>()

  on<K extends keyof MiniGameEvents>(event: K, handler: Handler<MiniGameEvents[K]>) {
    if (!this.handlers.has(event)) this.handlers.set(event, new Set())
    this.handlers.get(event)!.add(handler as Handler<never>)
    return () => { this.handlers.get(event)?.delete(handler as Handler<never>) }
  }

  emit<K extends keyof MiniGameEvents>(event: K, payload: MiniGameEvents[K]) {
    this.handlers.get(event)?.forEach(handler => (handler as Handler<MiniGameEvents[K]>)(payload))
  }

  clear() {
    this.handlers.clear()
  }
}
