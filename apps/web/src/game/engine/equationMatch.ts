/**
 * Equation Match rules shared by the Phaser scene and the accessible HTML board. Tiles match by mathematical
 * value, not colour. This is client-side feedback only; Laravel re-checks every submitted pair.
 */
export type Tile = { id: string; label: string }

import { labelValue } from './values'

/** Reduced fraction string for a tile label such as "3 × 4", "2/6", "0.5", "7 + 5", "25% of 40" or "9²". */
export const tileValue = labelValue

export function isMatch(a: Tile, b: Tile) {
  if (a.id === b.id) return false
  const left = tileValue(a.label)
  return left !== null && left === tileValue(b.label)
}

/** Tracks pairs and mistakes for one board, independent of how it is drawn. */
export class EquationMatchBoard {
  readonly pairs: [string, string][] = []
  mistakes = 0
  private cleared = new Set<string>()

  constructor(readonly tiles: Tile[]) {}

  get total() { return this.tiles.length / 2 }
  get done() { return this.pairs.length === this.total }
  isCleared(id: string) { return this.cleared.has(id) }

  /** Returns true when the two tiles form a pair (and records it). */
  attempt(a: Tile, b: Tile) {
    if (this.cleared.has(a.id) || this.cleared.has(b.id)) return false
    if (!isMatch(a, b)) { this.mistakes += 1; return false }
    this.cleared.add(a.id)
    this.cleared.add(b.id)
    this.pairs.push([a.id, b.id])
    return true
  }
}
