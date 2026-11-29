/** Tiny synthesized sound cues (no audio assets to load). Respects mute; silently does nothing if unsupported. */
export class AudioSystem {
  private context: AudioContext | null = null
  muted = false

  private tone(frequency: number, duration: number, type: OscillatorType = 'sine') {
    if (this.muted) return
    try {
      this.context ??= new AudioContext()
      const oscillator = this.context.createOscillator()
      const gain = this.context.createGain()
      oscillator.type = type
      oscillator.frequency.value = frequency
      gain.gain.setValueAtTime(0.08, this.context.currentTime)
      gain.gain.exponentialRampToValueAtTime(0.0001, this.context.currentTime + duration)
      oscillator.connect(gain).connect(this.context.destination)
      oscillator.start()
      oscillator.stop(this.context.currentTime + duration)
    } catch { /* Audio is optional. */ }
  }

  select() { this.tone(520, 0.08) }
  match() { this.tone(660, 0.12); window.setTimeout(() => this.tone(880, 0.16), 90) }
  miss() { this.tone(200, 0.18, 'triangle') }
  win() { [523, 659, 784, 1046].forEach((note, index) => window.setTimeout(() => this.tone(note, 0.18), index * 110)) }

  destroy() {
    void this.context?.close().catch(() => undefined)
    this.context = null
  }
}
