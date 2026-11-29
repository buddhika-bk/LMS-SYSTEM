import Phaser from 'phaser'
import type { AudioSystem } from '../AudioSystem'
import { EquationMatchBoard, type Tile } from '../equationMatch'
import type { GameEventBus } from '../GameEventBus'

const WIDTH = 720
const HEIGHT = 470
const COLUMNS = 4
const TILE_W = 150
const TILE_H = 112
const GAP = 18

type TileView = { tile: Tile; container: Phaser.GameObjects.Container; box: Phaser.GameObjects.Graphics; x: number; y: number }

/**
 * Equation Match (original mechanic): pick two tiles with the same mathematical value to clear them.
 * Text on tiles is numbers and symbols only; instructions and feedback live in React/HTML.
 */
export class EquationMatchScene extends Phaser.Scene {
  private board!: EquationMatchBoard
  private views: TileView[] = []
  private selected: TileView | null = null
  private bus!: GameEventBus
  private audio!: AudioSystem
  private locked = false
  private pendingReset: (() => void) | null = null

  constructor() {
    super('equation_match')
  }

  create() {
    const tiles = this.registry.get('tiles') as Tile[]
    this.bus = this.registry.get('bus') as GameEventBus
    this.audio = this.registry.get('audio') as AudioSystem
    const mature = Boolean(this.registry.get('mature'))
    this.board = new EquationMatchBoard(tiles)

    const backdrop = this.add.graphics()
    backdrop.fillStyle(mature ? 0x1d2b48 : 0x2f8f5b, 1).fillRoundedRect(0, 0, WIDTH, HEIGHT, 22)
    if (!mature) {
      backdrop.fillStyle(0x3aa36b, 1)
      ;[[60, 420, 70], [660, 60, 80], [640, 430, 50]].forEach(([x, y, r]) => backdrop.fillCircle(x, y, r))
    }

    const rows = Math.ceil(tiles.length / COLUMNS)
    const offsetX = (WIDTH - (COLUMNS * TILE_W + (COLUMNS - 1) * GAP)) / 2 + TILE_W / 2
    const offsetY = (HEIGHT - (rows * TILE_H + (rows - 1) * GAP)) / 2 + TILE_H / 2
    tiles.forEach((tile, index) => {
      const x = offsetX + (index % COLUMNS) * (TILE_W + GAP)
      const y = offsetY + Math.floor(index / COLUMNS) * (TILE_H + GAP)
      const box = this.add.graphics()
      const label = this.add.text(0, 0, tile.label, {
        fontFamily: '"Manrope Variable", "Noto Sans Sinhala Variable", sans-serif', fontSize: tile.label.length > 7 ? '24px' : '30px',
        fontStyle: '800', color: '#162446', align: 'center',
      }).setOrigin(0.5)
      const container = this.add.container(x, y, [box, label]).setSize(TILE_W, TILE_H)
      container.setInteractive({ useHandCursor: true }).on('pointerdown', () => this.pick(view))
      const view: TileView = { tile, container, box, x, y }
      this.drawTile(view, 'idle')
      this.views.push(view)
    })
  }

  private drawTile(view: TileView, state: 'idle' | 'selected' | 'miss') {
    const fill = { idle: 0xffffff, selected: 0xfff2d3, miss: 0xffe1e1 }[state]
    const edge = { idle: 0xd6def0, selected: 0xf2b630, miss: 0xd9534f }[state]
    view.box.clear()
    view.box.fillStyle(0x0b1630, 0.18).fillRoundedRect(-TILE_W / 2 + 3, -TILE_H / 2 + 6, TILE_W, TILE_H, 18)
    view.box.fillStyle(fill, 1).fillRoundedRect(-TILE_W / 2, -TILE_H / 2, TILE_W, TILE_H, 18)
    view.box.lineStyle(state === 'idle' ? 2 : 5, edge, 1).strokeRoundedRect(-TILE_W / 2, -TILE_H / 2, TILE_W, TILE_H, 18)
  }

  private get reducedMotion() {
    return Boolean(this.registry.get('reducedMotion'))
  }

  private pick(view: TileView) {
    // A click during the "not equal" shake finishes it immediately instead of being swallowed.
    if (this.locked) this.pendingReset?.()
    if (this.board.isCleared(view.tile.id)) return
    if (!this.selected) {
      this.selected = view
      this.drawTile(view, 'selected')
      this.audio.select()
      return
    }
    if (this.selected === view) {
      this.drawTile(view, 'idle')
      this.selected = null
      return
    }
    const first = this.selected
    this.selected = null
    if (this.board.attempt(first.tile, view.tile)) {
      this.audio.match()
      this.clear(first)
      this.clear(view)
      this.bus.emit('match', { pair: [first.tile.id, view.tile.id], matched: this.board.pairs.length, total: this.board.total })
      if (this.board.done) {
        this.audio.win()
        this.bus.emit('complete', { evidence: { pairs: [...this.board.pairs] }, mistakes: this.board.mistakes })
      }
      return
    }
    this.audio.miss()
    this.bus.emit('miss', { mistakes: this.board.mistakes })
    this.drawTile(first, 'miss')
    this.drawTile(view, 'miss')
    this.locked = true
    let timer: Phaser.Time.TimerEvent | null = null
    let shake: Phaser.Tweens.Tween | null = null
    const reset = () => {
      timer?.remove()
      shake?.stop()
      first.container.x = first.x
      view.container.x = view.x
      this.drawTile(first, 'idle')
      this.drawTile(view, 'idle')
      this.locked = false
      this.pendingReset = null
    }
    this.pendingReset = reset
    if (this.reducedMotion) {
      timer = this.time.delayedCall(450, reset)
      return
    }
    shake = this.tweens.add({ targets: [first.container, view.container], x: '+=8', duration: 50, yoyo: true, repeat: 3, onComplete: reset })
  }

  private clear(view: TileView) {
    view.container.disableInteractive()
    if (this.reducedMotion) {
      view.container.setVisible(false)
      return
    }
    this.tweens.add({ targets: view.container, scale: 0, alpha: 0, angle: 12, duration: 320, ease: 'Back.easeIn' })
  }
}

export const EQUATION_MATCH_SIZE = { width: WIDTH, height: HEIGHT }
