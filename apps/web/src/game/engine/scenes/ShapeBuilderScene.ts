import Phaser from 'phaser'
import type { AudioSystem } from '../AudioSystem'
import type { GameEventBus } from '../GameEventBus'

type Round = { shape: 'rectangle' | 'square' | 'triangle'; area: number; perimeter?: number }

const WIDTH = 720
const HEIGHT = 470
const CELL = 40

/**
 * Shape Builder (original mechanic): drag across the grid to draw a rectangle, square or right-angled triangle.
 * The right angle sits at the cell where the drag started. React shows the target and checks each shape.
 */
export class ShapeBuilderScene extends Phaser.Scene {
  private columns = 10
  private rows = 8
  private originX = 0
  private originY = 0
  private start: [number, number] | null = null
  private end: [number, number] | null = null
  private drawing!: Phaser.GameObjects.Graphics
  private sizeText!: Phaser.GameObjects.Text
  private bus!: GameEventBus
  private audio!: AudioSystem

  constructor() {
    super('shape_builder')
  }

  create() {
    const grid = this.registry.get('grid') as { width: number; height: number }
    this.bus = this.registry.get('bus') as GameEventBus
    this.audio = this.registry.get('audio') as AudioSystem
    const mature = Boolean(this.registry.get('mature'))
    ;[this.columns, this.rows] = [grid.width, grid.height]
    this.originX = (WIDTH - this.columns * CELL) / 2
    this.originY = 40

    const board = this.add.graphics()
    board.fillStyle(mature ? 0x1d2b48 : 0x2f8f5b, 1).fillRoundedRect(0, 0, WIDTH, HEIGHT, 22)
    board.fillStyle(0xffffff, 1).fillRoundedRect(this.originX - 10, this.originY - 10, this.columns * CELL + 20, this.rows * CELL + 20, 14)
    board.lineStyle(1, 0xc8d2e6, 1)
    for (let c = 0; c <= this.columns; c++) board.lineBetween(this.originX + c * CELL, this.originY, this.originX + c * CELL, this.originY + this.rows * CELL)
    for (let r = 0; r <= this.rows; r++) board.lineBetween(this.originX, this.originY + r * CELL, this.originX + this.columns * CELL, this.originY + r * CELL)
    this.drawing = this.add.graphics()
    this.sizeText = this.add.text(WIDTH / 2, this.originY + this.rows * CELL + 38, '', {
      fontFamily: '"Manrope Variable", sans-serif', fontSize: '26px', fontStyle: '800', color: '#ffffff',
    }).setOrigin(0.5)

    this.input.on('pointerdown', (pointer: Phaser.Input.Pointer) => {
      const cell = this.cellAt(pointer)
      if (!cell) return
      this.start = cell
      this.end = cell
      this.audio.select()
      this.redraw()
    })
    this.input.on('pointermove', (pointer: Phaser.Input.Pointer) => {
      if (!this.start || !pointer.isDown) return
      const cell = this.cellAt(pointer, true)
      if (cell) { this.end = cell; this.redraw() }
    })
    this.input.on('pointerup', () => {
      if (!this.start || !this.end) return
      const [w, h] = this.size()
      this.bus.emit('shape', { w, h })
    })
    const onRound = () => { this.start = null; this.end = null; this.redraw() }
    this.registry.events.on('changedata-round', onRound)
    this.events.once('shutdown', () => this.registry.events.off('changedata-round', onRound))
  }

  private cellAt(pointer: Phaser.Input.Pointer, clamp = false): [number, number] | null {
    let column = Math.floor((pointer.x - this.originX) / CELL)
    let row = Math.floor((pointer.y - this.originY) / CELL)
    if (clamp) {
      column = Phaser.Math.Clamp(column, 0, this.columns - 1)
      row = Phaser.Math.Clamp(row, 0, this.rows - 1)
    }
    return column >= 0 && column < this.columns && row >= 0 && row < this.rows ? [column, row] : null
  }

  private size(): [number, number] {
    if (!this.start || !this.end) return [0, 0]
    return [Math.abs(this.end[0] - this.start[0]) + 1, Math.abs(this.end[1] - this.start[1]) + 1]
  }

  private redraw() {
    this.drawing.clear()
    if (!this.start || !this.end) { this.sizeText.setText(''); return }
    const round = this.registry.get('round') as Round
    const left = this.originX + Math.min(this.start[0], this.end[0]) * CELL
    const top = this.originY + Math.min(this.start[1], this.end[1]) * CELL
    const [w, h] = this.size()
    const right = left + w * CELL
    const bottom = top + h * CELL
    this.drawing.fillStyle(0x345bd7, 0.35).lineStyle(4, 0x2d50c1, 1)
    if (round.shape === 'triangle') {
      // Right angle at the corner where the drag started.
      const cornerX = this.start[0] <= this.end[0] ? left : right
      const cornerY = this.start[1] <= this.end[1] ? top : bottom
      const points = [new Phaser.Geom.Point(cornerX, cornerY), new Phaser.Geom.Point(cornerX === left ? right : left, cornerY), new Phaser.Geom.Point(cornerX, cornerY === top ? bottom : top)]
      this.drawing.fillPoints(points, true).strokePoints(points, true)
      this.sizeText.setText(`${w} × ${h} ÷ 2`)
    } else {
      this.drawing.fillRect(left, top, right - left, bottom - top).strokeRect(left, top, right - left, bottom - top)
      this.sizeText.setText(`${w} × ${h}`)
    }
  }
}
