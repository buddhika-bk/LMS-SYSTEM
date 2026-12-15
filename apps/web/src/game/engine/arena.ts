/** Strategy Arena rules shared by React, the Phaser scene and the accessible grid. Mirrors StrategyArena.php. */
export type Point = [number, number]
export type Card = { id: string; kind: 'translate' | 'reflect_x' | 'reflect_y' | 'rotate_90' | 'rotate_180' | 'reflect_yx'; dx?: number; dy?: number }
export type ArenaConfig = { limit: number; start: Point; target: Point; blocked: Point[]; cards: Card[]; maxMoves: number }

export function applyCard(card: Card, [x, y]: Point): Point {
  switch (card.kind) {
    case 'translate': return [x + (card.dx ?? 0), y + (card.dy ?? 0)]
    case 'reflect_x': return [x, -y]
    case 'reflect_y': return [-x, y]
    case 'rotate_90': return [y, -x]
    case 'rotate_180': return [-x, -y]
    case 'reflect_yx': return [y, x]
  }
}

export const samePoint = (a: Point, b: Point) => a[0] === b[0] && a[1] === b[1]

/** Why a move is not allowed from `point`, or null if it is. */
export function moveProblem(config: ArenaConfig, card: Card, point: Point): 'outside' | 'blocked' | null {
  const [x, y] = applyCard(card, point)
  if (Math.abs(x) > config.limit || Math.abs(y) > config.limit) return 'outside'
  if (config.blocked.some(cell => samePoint(cell, [x, y]))) return 'blocked'
  return null
}
