import Phaser from 'phaser'
import type { ArenaConfig, Point } from '../arena'

const WIDTH = 720
const HEIGHT = 470
const CELL = 44

/**
 * Strategy Arena board renderer. React owns the turn logic and the transformation cards (their wording is
 * Sinhala/English HTML); this scene draws the coordinate grid and animates the token to each new position.
 */
export class StrategyArenaScene extends Phaser.Scene {
  private config!: ArenaConfig
  private originX = 0
  private originY = 0
  private token!: Phaser.GameObjects.Container
  private trail!: Phaser.GameObjects.Graphics

  constructor() {
    super('strategy_arena')
  }

  private toPixel([x, y]: Point): [number, number] {
    return [this.originX + (x + this.config.limit) * CELL + CELL / 2, this.originY + (this.config.limit - y) * CELL + CELL / 2]
  }

  create() {
    this.config = this.registry.get('arena') as ArenaConfig
    const size = (this.config.limit * 2 + 1) * CELL
    this.originX = (WIDTH - size) / 2
    this.originY = (HEIGHT - size) / 2
    const g = this.add.graphics()
    g.fillStyle(0x1d2b48, 1).fillRoundedRect(0, 0, WIDTH, HEIGHT, 22)
    g.fillStyle(0xf4f7fd, 1).fillRect(this.originX, this.originY, size, size)
    g.lineStyle(1, 0xc8d2e6, 1)
    for (let i = 0; i <= this.config.limit * 2 + 1; i++) {
      g.lineBetween(this.originX + i * CELL, this.originY, this.originX + i * CELL, this.originY + size)
      g.lineBetween(this.originX, this.originY + i * CELL, this.originX + size, this.originY + i * CELL)
    }
    const [axisX, axisY] = this.toPixel([0, 0])
    g.lineStyle(3, 0x162446, 1).lineBetween(this.originX, axisY, this.originX + size, axisY).lineBetween(axisX, this.originY, axisX, this.originY + size)
    const label = { fontFamily: '"Manrope Variable", sans-serif', fontSize: '12px', fontStyle: '700', color: '#9fb0d4' }
    for (let v = -this.config.limit; v <= this.config.limit; v++) {
      const [px] = this.toPixel([v, 0])
      const [, py] = this.toPixel([0, v])
      this.add.text(px, this.originY + size + 8, String(v), label).setOrigin(0.5, 0)
      this.add.text(this.originX - 10, py, String(v), label).setOrigin(1, 0.5)
    }
    this.add.text(this.originX + size + 10, axisY, 'x', { ...label, fontSize: '16px', color: '#ffffff' }).setOrigin(0, 0.5)
    this.add.text(axisX, this.originY - 18, 'y', { ...label, fontSize: '16px', color: '#ffffff' }).setOrigin(0.5)

    for (const cell of this.config.blocked) {
      const [px, py] = this.toPixel(cell)
      g.fillStyle(0x4a5674, 1).fillRoundedRect(px - CELL / 2 + 3, py - CELL / 2 + 3, CELL - 6, CELL - 6, 6)
      g.lineStyle(3, 0xffffff, 0.5).lineBetween(px - 9, py - 9, px + 9, py + 9).lineBetween(px + 9, py - 9, px - 9, py + 9)
    }
    const [sx, sy] = this.toPixel(this.config.start)
    g.lineStyle(3, 0x2d50c1, 0.6).strokeCircle(sx, sy, 14)
    const [tx, ty] = this.toPixel(this.config.target)
    const star = new Phaser.Geom.Polygon(Array.from({ length: 10 }, (_, i) => {
      const radius = i % 2 === 0 ? 17 : 7
      const angle = -Math.PI / 2 + i * Math.PI / 5
      return new Phaser.Geom.Point(tx + radius * Math.cos(angle), ty + radius * Math.sin(angle))
    }))
    g.fillStyle(0xf2b630, 1).fillPoints(star.points, true)

    this.trail = this.add.graphics()
    const disc = this.add.graphics()
    disc.fillStyle(0x2d50c1, 1).fillCircle(0, 0, 15).lineStyle(3, 0xffffff, 1).strokeCircle(0, 0, 15)
    this.token = this.add.container(sx, sy, [disc]).setDepth(3)

    const onMove = () => this.moveToken()
    this.registry.events.on('changedata-position', onMove)
    this.events.once('shutdown', () => this.registry.events.off('changedata-position', onMove))
    this.moveToken(true)
  }

  private moveToken(instant = false) {
    const position = this.registry.get('position') as Point
    const trail = (this.registry.get('trail') as Point[]) ?? []
    this.trail.clear().lineStyle(4, 0x345bd7, 0.5)
    for (let i = 1; i < trail.length; i++) {
      const [ax, ay] = this.toPixel(trail[i - 1])
      const [bx, by] = this.toPixel(trail[i])
      this.trail.lineBetween(ax, ay, bx, by)
    }
    const [px, py] = this.toPixel(position)
    if (instant || this.registry.get('reducedMotion')) this.token.setPosition(px, py)
    else this.tweens.add({ targets: this.token, x: px, y: py, duration: 380, ease: 'Cubic.easeInOut' })
  }
}
