import { useEffect, useRef, type CSSProperties, type ReactNode } from 'react'

/**
 * Animated 3D maths backdrop behind the whole app: drifting navy and gold light, a receding graph-paper floor,
 * a turning wireframe cube and floating drawing tools (ruler, protractor, compass, set square) and symbols.
 * Pure CSS 3D (no WebGL), decorative only (aria-hidden), and still when the user prefers reduced motion.
 *
 * The scene follows the pointer: it tilts towards the cursor and every tool shifts by its depth (near tools move
 * more than far ones), with a soft gold light under the cursor. On phones that report it, tilting the device does
 * the same. Movement is eased on each animation frame and stops when the page is hidden.
 */
type Floater = { x: number; y: number; size: number; depth: number; duration: number; delay: number; spin: number; mobile?: boolean }

function Float({ f, className, children }: { f: Floater; className: string; children: ReactNode }) {
  const style = {
    '--x': `${f.x}%`, '--y': `${f.y}%`, '--size': `${f.size}px`, '--depth': `${f.depth}px`,
    '--duration': `${f.duration}s`, '--delay': `${f.delay}s`, '--spin': `${f.spin}deg`,
  } as CSSProperties
  // Nearer tools (depth closer to 0) travel further with the pointer: about 40px near, 8px far away.
  const pull = Math.round(Math.max(6, 44 + f.depth / 9))
  return <div className={`parallax ${f.mobile === false ? 'desktop-only' : ''}`} style={{ ...style, '--pull': pull } as CSSProperties}>
    <div className={`floater ${className}`}>{children}</div>
  </div>
}

function Ruler() {
  return <svg viewBox="0 0 260 56" className="tool-svg">
    <rect x="2" y="2" width="256" height="52" rx="7" className="tool-body" />
    {Array.from({ length: 49 }, (_, i) => <line key={i} x1={10 + i * 5} x2={10 + i * 5} y1="2" y2={i % 10 === 0 ? 24 : i % 5 === 0 ? 18 : 12} className="tool-line" />)}
    {[0, 1, 2, 3, 4].map(n => <text key={n} x={10 + n * 50} y="40" className="tool-text">{n}</text>)}
  </svg>
}

function Protractor() {
  return <svg viewBox="0 0 220 120" className="tool-svg">
    <path d="M10 112 A100 100 0 0 1 210 112 Z" className="tool-body" />
    <path d="M60 112 A50 50 0 0 1 160 112" className="tool-line" fill="none" />
    {Array.from({ length: 19 }, (_, i) => {
      const a = Math.PI - (i * Math.PI) / 18
      const long = i % 3 === 0
      return <line key={i} x1={110 + Math.cos(a) * 98} y1={112 - Math.sin(a) * 98} x2={110 + Math.cos(a) * (long ? 82 : 90)} y2={112 - Math.sin(a) * (long ? 82 : 90)} className="tool-line" />
    })}
    <line x1="110" y1="112" x2="110" y2="62" className="tool-line" /><circle cx="110" cy="112" r="4" className="tool-accent" />
    <text x="96" y="100" className="tool-text">90°</text>
  </svg>
}

function Compass() {
  return <svg viewBox="0 0 140 180" className="tool-svg">
    <path d="M24 150 A60 60 0 0 1 120 120" className="tool-arc" fill="none" />
    <circle cx="70" cy="18" r="11" className="tool-accent" />
    <line x1="70" y1="28" x2="30" y2="160" className="tool-leg" /><line x1="70" y1="28" x2="112" y2="150" className="tool-leg" />
    <line x1="44" y1="100" x2="96" y2="100" className="tool-line" />
    <path d="M108 146 l10 16 l-4 -18 z" className="tool-accent" />
  </svg>
}

function SetSquare() {
  return <svg viewBox="0 0 170 170" className="tool-svg">
    <path d="M10 160 L10 10 L160 160 Z" className="tool-body" /><path d="M34 136 L34 68 L102 136 Z" className="tool-cut" />
    {Array.from({ length: 14 }, (_, i) => <line key={i} x1={10} x2={i % 5 === 0 ? 22 : 17} y1={150 - i * 10} y2={150 - i * 10} className="tool-line" />)}
    <path d="M10 146 h14 v14" className="tool-line" fill="none" />
  </svg>
}

const symbols: [string, Floater][] = [
  ['∑', { x: 78, y: 12, size: 74, depth: -120, duration: 22, delay: -3, spin: 18 }],
  ['π', { x: 9, y: 70, size: 66, depth: -60, duration: 19, delay: -9, spin: -14 }],
  ['√x', { x: 88, y: 58, size: 50, depth: -200, duration: 25, delay: -5, spin: 10, mobile: false }],
  ['∞', { x: 46, y: 86, size: 58, depth: -160, duration: 21, delay: -12, spin: -8 }],
  ['÷', { x: 30, y: 18, size: 48, depth: -260, duration: 24, delay: -7, spin: 16, mobile: false }],
  ['x²', { x: 63, y: 40, size: 44, depth: -320, duration: 27, delay: -14, spin: -12, mobile: false }],
  ['θ', { x: 18, y: 42, size: 46, depth: -280, duration: 23, delay: -2, spin: 12, mobile: false }],
]

/** Eases the scene towards the pointer (or device tilt), writing --mx/--my (-1…1) and --px/--py (pixels). */
function usePointerDepth() {
  const ref = useRef<HTMLDivElement>(null)
  useEffect(() => {
    const box = ref.current
    if (!box || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return
    const target = { x: 0, y: 0, px: window.innerWidth / 2, py: window.innerHeight / 3 }
    const now = { ...target }
    let frame = 0
    const step = () => {
      now.x += (target.x - now.x) * .07
      now.y += (target.y - now.y) * .07
      now.px += (target.px - now.px) * .12
      now.py += (target.py - now.py) * .12
      box.style.setProperty('--mx', now.x.toFixed(4))
      box.style.setProperty('--my', now.y.toFixed(4))
      box.style.setProperty('--px', `${now.px.toFixed(1)}px`)
      box.style.setProperty('--py', `${now.py.toFixed(1)}px`)
      const moving = Math.abs(target.x - now.x) + Math.abs(target.y - now.y) + Math.abs(target.px - now.px) / 400 > .002
      frame = moving && !document.hidden ? requestAnimationFrame(step) : 0
    }
    const wake = () => { if (!frame) frame = requestAnimationFrame(step) }
    const onPointer = (event: PointerEvent) => {
      target.x = event.clientX / window.innerWidth * 2 - 1
      target.y = event.clientY / window.innerHeight * 2 - 1
      target.px = event.clientX
      target.py = event.clientY
      wake()
    }
    const onTilt = (event: DeviceOrientationEvent) => {
      if (event.gamma == null || event.beta == null) return
      target.x = Math.max(-1, Math.min(1, event.gamma / 30))
      target.y = Math.max(-1, Math.min(1, (event.beta - 45) / 30))
      wake()
    }
    const onLeave = () => { target.x = 0; target.y = 0; wake() }
    window.addEventListener('pointermove', onPointer, { passive: true })
    window.addEventListener('deviceorientation', onTilt, { passive: true })
    document.documentElement.addEventListener('pointerleave', onLeave)
    return () => {
      cancelAnimationFrame(frame)
      window.removeEventListener('pointermove', onPointer)
      window.removeEventListener('deviceorientation', onTilt)
      document.documentElement.removeEventListener('pointerleave', onLeave)
    }
  }, [])
  return ref
}

export function MathBackdrop() {
  const ref = usePointerDepth()
  return <div className="math-backdrop" aria-hidden="true" ref={ref}>
    <div className="aurora a1" /><div className="aurora a2" /><div className="aurora a3" />
    <div className="spotlight" />
    <div className="graph-floor" />
    <div className="scene">
      <Float f={{ x: 70, y: 70, size: 230, depth: -80, duration: 26, delay: -4, spin: -16 }} className="tool"><Ruler /></Float>
      <Float f={{ x: 14, y: 16, size: 190, depth: -140, duration: 30, delay: -11, spin: 12 }} className="tool"><Protractor /></Float>
      <Float f={{ x: 86, y: 28, size: 110, depth: -40, duration: 24, delay: -6, spin: 20, mobile: false }} className="tool"><Compass /></Float>
      <Float f={{ x: 36, y: 62, size: 130, depth: -220, duration: 28, delay: -16, spin: -10, mobile: false }} className="tool"><SetSquare /></Float>
      <Float f={{ x: 56, y: 22, size: 86, depth: -180, duration: 32, delay: -8, spin: 0 }} className="cube-holder">
        <div className="cube">{['front', 'back', 'right', 'left', 'top', 'bottom'].map(face => <span key={face} className={`face ${face}`} />)}</div>
      </Float>
      {symbols.map(([glyph, f]) => <Float key={glyph} f={f} className="symbol"><span>{glyph}</span></Float>)}
    </div>
  </div>
}
