import Phaser from 'phaser'
import type { AudioSystem } from '../AudioSystem'
import type { GameEventBus } from '../GameEventBus'
import { labelValue } from '../values'

type Gate = { id: string; label: string }
type Round = { target: string; gates: Gate[] }

const WIDTH = 720
const HEIGHT = 470
const LANES = [180, 360, 540]
const RUNNER_Y = 400
const SPEED = 95

/**
 * Number Runner (original mechanic): gates scroll toward the runner; steer into the gate equal to the target.
 * Arrow keys / A–D or tapping a lane steer. With reduced motion the gates stay still and a tap chooses.
 */
export class NumberRunnerScene extends Phaser.Scene {
  private rounds: Round[] = []
  private round = 0
  private lane = 1
  private runner!: Phaser.GameObjects.Container
  private row: Phaser.GameObjects.Container | null = null
  private boxes: Phaser.GameObjects.Graphics[] = []
  private resolving = false
  private choices: (string | null)[] = []
  private mistakes = 0
  private targetText!: Phaser.GameObjects.Text
  private counter!: Phaser.GameObjects.Text
  private bus!: GameEventBus
  private audio!: AudioSystem

  constructor() {
    super('number_runner')
  }

  private get reducedMotion() { return Boolean(this.registry.get('reducedMotion')) }

  create() {
    this.rounds = this.registry.get('rounds') as Round[]
    this.bus = this.registry.get('bus') as GameEventBus
    this.audio = this.registry.get('audio') as AudioSystem
    const mature = Boolean(this.registry.get('mature'))

    const road = this.add.graphics()
    road.fillStyle(mature ? 0x24324f : 0x3a9a63, 1).fillRoundedRect(0, 0, WIDTH, HEIGHT, 22)
    road.fillStyle(mature ? 0x3a4866 : 0xd9c08f, 1).fillRect(90, 0, 540, HEIGHT)
    road.lineStyle(4, 0xffffff, 0.55)
    for (const x of [270, 450]) for (let y = 10; y < HEIGHT; y += 36) road.lineBetween(x, y, x, y + 18)

    // The target panel stays above scrolling gates.
    const panel = this.add.graphics().setDepth(10)
    panel.fillStyle(0x0b1630, 0.9).fillRoundedRect(WIDTH / 2 - 120, 12, 240, 56, 16)
    this.targetText = this.add.text(WIDTH / 2, 40, '', { fontFamily: '"Manrope Variable", sans-serif', fontSize: '30px', fontStyle: '800', color: '#ffd470' }).setOrigin(0.5).setDepth(11)
    this.counter = this.add.text(WIDTH - 24, 26, '', { fontFamily: '"Manrope Variable", sans-serif', fontSize: '18px', fontStyle: '800', color: '#ffffff' }).setOrigin(1, 0).setDepth(11)

    const body = this.add.graphics()
    body.fillStyle(0x2d50c1, 1).fillRoundedRect(-18, -8, 36, 40, 12)
    body.fillStyle(0xb9805a, 1).fillCircle(0, -22, 16)
    body.fillStyle(0x1d1a1f, 1).fillEllipse(0, -32, 34, 14)
    this.runner = this.add.container(LANES[this.lane], RUNNER_Y, [body]).setDepth(5)

    const keys = this.input.keyboard
    keys?.on('keydown-LEFT', () => this.steer(-1))
    keys?.on('keydown-A', () => this.steer(-1))
    keys?.on('keydown-RIGHT', () => this.steer(1))
    keys?.on('keydown-D', () => this.steer(1))
    keys?.on('keydown-ENTER', () => { if (this.reducedMotion) this.resolve() })
    this.input.on('pointerdown', (pointer: Phaser.Input.Pointer) => {
      const lane = pointer.x < 270 ? 0 : pointer.x < 450 ? 1 : 2
      this.moveTo(lane)
      if (this.reducedMotion && this.row && pointer.y < RUNNER_Y - 40) this.resolve()
    })
    this.startRound()
  }

  private steer(direction: number) {
    this.moveTo(Phaser.Math.Clamp(this.lane + direction, 0, 2))
  }

  private moveTo(lane: number) {
    if (this.resolving) return
    this.lane = lane
    if (this.reducedMotion) this.runner.x = LANES[lane]
    else this.tweens.add({ targets: this.runner, x: LANES[lane], duration: 140, ease: 'Sine.easeOut' })
  }

  private startRound() {
    const round = this.rounds[this.round]
    this.targetText.setText(`= ${round.target}`)
    this.counter.setText(`${this.round + 1}/${this.rounds.length}`)
    this.boxes = []
    const parts = round.gates.flatMap((gate, index) => {
      const box = this.add.graphics()
      this.paintGate(box, 0xffffff, 0xd6def0)
      box.x = LANES[index]
      this.boxes.push(box)
      const text = this.add.text(LANES[index], 0, gate.label, {
        fontFamily: '"Manrope Variable", sans-serif', fontSize: gate.label.length > 9 ? '20px' : '24px', fontStyle: '800', color: '#162446',
      }).setOrigin(0.5)
      return [box, text]
    })
    this.row = this.add.container(0, this.reducedMotion ? 200 : -40, parts)
    this.resolving = false
  }

  private paintGate(box: Phaser.GameObjects.Graphics, fill: number, edge: number) {
    box.clear()
    box.fillStyle(0x0b1630, 0.2).fillRoundedRect(-74, -28, 148, 62, 14)
    box.fillStyle(fill, 1).fillRoundedRect(-75, -32, 150, 62, 14)
    box.lineStyle(3, edge, 1).strokeRoundedRect(-75, -32, 150, 62, 14)
  }

  update(_time: number, delta: number) {
    if (!this.row || this.resolving || this.reducedMotion) return
    this.row.y += SPEED * delta / 1000
    if (this.row.y >= RUNNER_Y - 30) this.resolve()
  }

  private resolve() {
    if (!this.row || this.resolving) return
    this.resolving = true
    const round = this.rounds[this.round]
    const gate = round.gates[this.lane]
    const correct = labelValue(gate.label) === labelValue(round.target)
    this.choices.push(gate.id)
    if (!correct) this.mistakes += 1
    this.paintGate(this.boxes[this.lane], correct ? 0xd6f5e6 : 0xffe1e1, correct ? 0x1d8a5f : 0xd9534f)
    if (correct) this.audio.match()
    else this.audio.miss()
    this.bus.emit('gate', { round: this.round, gateId: gate.id, correct })
    this.time.delayedCall(700, () => {
      this.row?.destroy()
      this.row = null
      this.round += 1
      if (this.round < this.rounds.length) this.startRound()
      else this.bus.emit('complete', { evidence: { choices: this.choices }, mistakes: this.mistakes })
    })
  }
}
