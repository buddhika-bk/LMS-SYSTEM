import { type ReactNode } from 'react'

/**
 * Themed road maps, one per grade world. Original vector art: a winding road climbs from level 1 at the bottom
 * to a goal at the top, with scenery scattered on both sides (placed with a seeded random generator so every
 * visit looks the same and nothing lands on the road). Level markers are HTML buttons laid over the SVG; this
 * file only draws the scenery and returns where each level sits.
 */
export const MAP_WIDTH = 1000
const STEP = 215
const TOP = 250
const BOTTOM = 170

type Point = { x: number; y: number }
type Decor = (key: string, x: number, y: number, scale: number) => ReactNode

export type MapTheme = {
  name: string; accent: string; ground: ReactNode; road: [string, number][]; dash?: [string, number, string]
  decor: Decor[]; big?: Decor[]; island?: string; goal: ReactNode; seed: number; amplitude: number
}

export function mapHeight(count: number) {
  return TOP + BOTTOM + Math.max(count - 1, 1) * STEP
}

/** Level positions: bottom to top along a gentle S-curve. */
export function levelPoints(count: number, theme: MapTheme): Point[] {
  const height = mapHeight(count)
  return Array.from({ length: count }, (_, i) => ({
    // Each world gets its own curve: frequency and a second wobble depend on the theme seed.
    x: Math.min(860, Math.max(140, 500 + theme.amplitude * Math.sin(i * (0.8 + (theme.seed % 4) * 0.14) + theme.seed)
      + theme.amplitude * 0.22 * Math.sin(i * 2.3 + theme.seed * 1.7))),
    y: height - BOTTOM - i * STEP,
  }))
}

function smoothPath(points: Point[]) {
  if (points.length < 2) return ''
  let d = `M${points[0].x} ${points[0].y}`
  for (let i = 0; i < points.length - 1; i++) {
    const p0 = points[i - 1] ?? points[i]
    const p1 = points[i]
    const p2 = points[i + 1]
    const p3 = points[i + 2] ?? p2
    d += ` C${p1.x + (p2.x - p0.x) / 6} ${p1.y + (p2.y - p0.y) / 6} ${p2.x - (p3.x - p1.x) / 6} ${p2.y - (p3.y - p1.y) / 6} ${p2.x} ${p2.y}`
  }
  return d
}

function random(seed: number) {
  let a = seed
  return () => {
    a = (a + 0x6d2b79f5) | 0
    let t = Math.imul(a ^ (a >>> 15), 1 | a)
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296
  }
}

const g = (key: string, x: number, y: number, s: number, children: ReactNode) =>
  <g key={key} transform={`translate(${x} ${y}) scale(${s})`}>{children}</g>
const shadow = (rx = 30) => <ellipse cx="0" cy="2" rx={rx} ry={rx / 4} fill="#00000026" />

/* ---------- scenery pieces (origin = base centre) ---------- */

const palm: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(26)}
  <path d="M0 0 Q-14 -50 10 -104" stroke="#8a5a2e" strokeWidth="13" fill="none" strokeLinecap="round" />
  <path d="M-4 -20 h8 M-6 -44 h9 M-2 -68 h9" stroke="#6e4522" strokeWidth="3" />
  {[-150, -100, -40, 10, 60].map(a => <g key={a} transform={`translate(10 -104) rotate(${a})`}>
    <path d="M0 0 Q30 -16 62 4 Q30 -2 0 0Z" fill="#2f9e44" stroke="#1f7a33" strokeWidth="2" /></g>)}
  <circle cx="6" cy="-100" r="5" fill="#7a4a24" /><circle cx="15" cy="-98" r="5" fill="#7a4a24" /></>)
const bush: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(30)}
  {[[-18, -16, 18], [14, -18, 20], [0, -30, 20]].map(([cx, cy, r]) => <circle key={cx} cx={cx} cy={cy} r={r} fill="#3c9a44" stroke="#2a7a33" strokeWidth="2" />)}
  {[[-14, -24], [10, -32], [18, -14], [-2, -12], [2, -38]].map(([cx, cy]) => <circle key={`${cx}${cy}`} cx={cx} cy={cy} r="3.5" fill="#ff6fa0" />)}</>)
const mushroom: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(12)}
  <rect x="-5" y="-16" width="10" height="16" rx="3" fill="#fff6e6" stroke="#c9b394" strokeWidth="1.5" />
  <path d="M-16 -14 Q-16 -32 0 -32 Q16 -32 16 -14 Z" fill="#e8433a" stroke="#a52a24" strokeWidth="1.5" />
  <circle cx="-7" cy="-22" r="2.6" fill="#fff" /><circle cx="6" cy="-25" r="3" fill="#fff" /></>)
const crystal: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(30)}
  {[[-18, -50, -6], [0, -84, 0], [18, -58, 8], [-30, -30, -18], [30, -34, 16]].map(([tx, ty, r]) =>
    <path key={tx} d={`M${tx - 9} 0 L${tx - 7} ${ty + 14} L${tx} ${ty} L${tx + 7} ${ty + 14} L${tx + 9} 0 Z`} transform={`rotate(${r} ${tx} 0)`}
      fill="#b468f2" stroke="#7c3cc4" strokeWidth="2" />)}
  <path d="M-3 -70 L0 -80 L3 -70 Z M-20 -40 l2 -8 2 8z" fill="#efd9ff" /></>)
const stump: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(26)}
  <path d="M-22 0 L-20 -26 L20 -26 L22 0 Q0 6 -22 0Z" fill="#8a5a2e" stroke="#5e3b1b" strokeWidth="2" />
  <ellipse cx="0" cy="-26" rx="20" ry="8" fill="#d9a865" stroke="#5e3b1b" strokeWidth="2" />
  <ellipse cx="0" cy="-26" rx="10" ry="4" fill="none" stroke="#a87a42" strokeWidth="1.5" /></>)
const fern: Decor = (k, x, y, s) => g(k, x, y, s, <>
  {[-60, -30, 0, 30, 60].map(a => <path key={a} d="M0 0 Q4 -24 0 -44" transform={`rotate(${a})`} stroke="#4cb553" strokeWidth="7" strokeLinecap="round" fill="none" />)}</>)
const pond: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <ellipse cx="0" cy="-20" rx="86" ry="42" fill="#3aa9d6" stroke="#2c86ad" strokeWidth="4" />
  <ellipse cx="-8" cy="-24" rx="66" ry="28" fill="#5cc8ec" />
  <path d="M-30 -26 q10 -6 20 0 M10 -14 q10 -6 20 0" stroke="#bdf0ff" strokeWidth="3" fill="none" strokeLinecap="round" />
  <ellipse cx="44" cy="-30" rx="11" ry="6" fill="#3c9a44" /><circle cx="46" cy="-32" r="3" fill="#ff8fc8" /></>)
const rock: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(22)}
  <path d="M-22 0 L-18 -16 L-4 -24 L14 -20 L22 -6 L20 0 Z" fill="#a3a8b2" stroke="#6f7480" strokeWidth="2" />
  <path d="M-10 -18 L4 -20" stroke="#d7dbe2" strokeWidth="3" strokeLinecap="round" /></>)

const pine: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(24)}
  <rect x="-5" y="-14" width="10" height="14" fill="#6e4522" />
  {[[-14, 34], [-38, 28], [-60, 20]].map(([ty, w]) => <path key={ty} d={`M${-w} ${ty} L0 ${ty - 34} L${w} ${ty}Z`} fill="#2f7d4f" stroke="#1d5a37" strokeWidth="2" />)}
  <path d="M-10 -82 L0 -94 L10 -82 Q0 -78 -10 -82Z" fill="#fff" /></>)
const peak: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <path d="M-120 0 L-30 -150 L10 -96 L50 -170 L140 0 Z" fill="#8d97a8" stroke="#5f6878" strokeWidth="3" strokeLinejoin="round" />
  <path d="M50 -170 L140 0 L60 0 Z" fill="#6f7a8c" />
  <path d="M-30 -150 L-52 -114 L-36 -120 L-24 -108 L-12 -124 Z M50 -170 L28 -130 L44 -138 L56 -124 L70 -136 Z" fill="#fff" stroke="#d5dde8" strokeWidth="1.5" /></>)
const tent: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(32)}
  <path d="M-34 0 L0 -50 L34 0 Z" fill="#ff8a3d" stroke="#b85a1c" strokeWidth="2.5" strokeLinejoin="round" />
  <path d="M0 -50 L-10 0 H10 Z" fill="#7a3a12" /><path d="M0 -50 V-60" stroke="#5e3b1b" strokeWidth="3" /></>)
const flag: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(10)}
  <path d="M0 0 V-62" stroke="#5e3b1b" strokeWidth="4" /><path d="M2 -62 L34 -52 L2 -42 Z" fill="#e8433a" stroke="#a52a24" strokeWidth="1.5" /></>)
const cabin: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(40)}
  <rect x="-34" y="-36" width="68" height="36" fill="#a8703c" stroke="#6e4522" strokeWidth="2.5" />
  {[-28, -20, -12].map(yy => <path key={yy} d={`M-34 ${yy} H34`} stroke="#8a5a2e" strokeWidth="2" />)}
  <path d="M-42 -34 L0 -66 L42 -34 Z" fill="#c9473a" stroke="#8a2b22" strokeWidth="2.5" strokeLinejoin="round" />
  <path d="M-38 -38 L0 -66 L38 -38" stroke="#fff" strokeWidth="5" fill="none" />
  <rect x="-8" y="-22" width="16" height="22" fill="#6e4522" /><rect x="14" y="-28" width="12" height="10" fill="#ffe27a" stroke="#6e4522" strokeWidth="1.5" /></>)
const lake: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <ellipse cx="0" cy="-20" rx="80" ry="38" fill="#9fd8f0" stroke="#6fb7d6" strokeWidth="4" />
  <path d="M-40 -24 h30 M0 -12 h36" stroke="#e6f8ff" strokeWidth="4" strokeLinecap="round" /></>)

const islet: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <ellipse cx="0" cy="-6" rx="52" ry="22" fill="#fff4d6" /><ellipse cx="0" cy="-8" rx="44" ry="17" fill="#f3d79c" />
  {palm(`${k}p`, 6, -10, 0.55)}</>)
const boat: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <path d="M-30 -10 H30 L22 4 H-22 Z" fill="#c9473a" stroke="#8a2b22" strokeWidth="2" />
  <path d="M0 -10 V-64" stroke="#6e4522" strokeWidth="3" /><path d="M2 -62 L30 -16 H2 Z" fill="#fff" stroke="#c9c9c9" strokeWidth="1.5" />
  <path d="M-2 -56 L-22 -16 H-2 Z" fill="#ffe27a" stroke="#d9b52c" strokeWidth="1.5" />
  <path d="M-40 8 q10 -6 20 0 q10 6 20 0 q10 -6 20 0 q10 6 20 0" stroke="#bdf0ff" strokeWidth="2.5" fill="none" /></>)
const lighthouse: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <ellipse cx="0" cy="-4" rx="48" ry="18" fill="#a3a8b2" stroke="#6f7480" strokeWidth="2" />
  <path d="M-14 -10 L-10 -90 H10 L14 -10 Z" fill="#fff" stroke="#8a8f99" strokeWidth="2" />
  <path d="M-13 -36 H13 L12 -52 H-12 Z M-11 -68 H11 L10 -82 H-10Z" fill="#e8433a" />
  <rect x="-12" y="-104" width="24" height="14" fill="#ffe27a" stroke="#6f7480" strokeWidth="2" />
  <path d="M-16 -104 L0 -118 L16 -104 Z" fill="#e8433a" stroke="#8a2b22" strokeWidth="2" />
  <path d="M12 -98 L70 -112 L70 -84 Z" fill="#fff6a8" opacity=".55" /></>)
const fish: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <path d="M-16 0 Q0 -14 16 0 Q0 14 -16 0 Z M16 0 L28 -9 L28 9 Z" fill="#ff9f43" stroke="#c46a1a" strokeWidth="1.5" />
  <circle cx="-7" cy="-2" r="2" fill="#1b1210" /><path d="M-30 14 q8 -5 16 0" stroke="#bdf0ff" strokeWidth="2.5" fill="none" /></>)
const buoy: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <ellipse cx="0" cy="0" rx="16" ry="6" fill="#bdf0ff" opacity=".7" />
  <path d="M-10 0 Q-10 -24 0 -24 Q10 -24 10 0 Z" fill="#e8433a" stroke="#8a2b22" strokeWidth="2" /><rect x="-10" y="-14" width="20" height="6" fill="#fff" /></>)
const coral: Decor = (k, x, y, s) => g(k, x, y, s, <>
  {[[-12, '#ff7aa8'], [0, '#ff9f43'], [12, '#b468f2']].map(([dx, c]) =>
    <path key={dx} d={`M${dx} 0 V-22 M${dx} -12 l-7 -9 M${dx} -16 l7 -8`} stroke={c as string} strokeWidth="5" strokeLinecap="round" fill="none" />)}</>)

const cactus: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(18)}
  <path d="M0 0 V-62" stroke="#2f8f4e" strokeWidth="16" strokeLinecap="round" />
  <path d="M0 -26 H-16 V-46 M0 -36 H15 V-54" stroke="#2f8f4e" strokeWidth="10" strokeLinecap="round" strokeLinejoin="round" fill="none" />
  <path d="M-3 -58 V-8 M3 -50 V-14" stroke="#4fb56a" strokeWidth="2" /><circle cx="0" cy="-70" r="4" fill="#ff6fa0" /></>)
const pyramid: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <path d="M-110 0 L0 -120 L110 0 Z" fill="#e2b367" stroke="#a87a3a" strokeWidth="3" strokeLinejoin="round" />
  <path d="M0 -120 L110 0 L30 0 Z" fill="#c9974d" />
  {[-24, -48, -72, -96].map(yy => <path key={yy} d={`M${(yy / 120) * 110} ${yy} H${-(yy / 120) * 110}`} stroke="#b6853f" strokeWidth="2" />)}
  <path d="M-10 0 V-18 Q0 -26 10 -18 V0 Z" fill="#6e4522" /></>)
const oasis: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <ellipse cx="0" cy="-14" rx="66" ry="28" fill="#2fb5c9" stroke="#1f8a9b" strokeWidth="3" />
  <ellipse cx="-6" cy="-16" rx="48" ry="17" fill="#5fd3e0" />
  {palm(`${k}a`, -46, -10, 0.6)}{palm(`${k}b`, 52, -18, 0.5)}</>)
const camp: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(40)}
  <path d="M-40 0 Q-36 -40 0 -44 Q36 -40 40 0 Z" fill="#f4f1ea" stroke="#a89f8c" strokeWidth="2.5" />
  <path d="M-12 0 Q0 -28 12 0 Z" fill="#6e5a3c" />
  {flag(`${k}f`, 34, -30, 0.6)}<rect x="-58" y="-14" width="18" height="14" fill="#c9974d" stroke="#8a5a2e" strokeWidth="1.5" /></>)
const dune: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <path d="M-80 0 Q-30 -40 20 -18 Q50 -6 80 0 Z" fill="#e8bd73" /><path d="M-60 -6 Q-24 -32 14 -16" stroke="#f5d79c" strokeWidth="3" fill="none" /></>)

const tower = (color: string, w: number, h: number): Decor => (k, x, y, s) => g(k, x, y, s, <>{shadow(w * 0.7)}
  <rect x={-w / 2} y={-h} width={w} height={h} fill={color} stroke="#2b3142" strokeWidth="2.5" />
  <rect x={w / 2 - 10} y={-h} width="10" height={h} fill="#00000022" />
  {Array.from({ length: Math.floor((h - 16) / 18) }, (_, row) => Array.from({ length: Math.floor((w - 12) / 16) }, (__, col) =>
    <rect key={`${row}-${col}`} x={-w / 2 + 8 + col * 16} y={-h + 10 + row * 18} width="9" height="10" rx="1.5" fill={(row + col) % 3 ? '#cfe9ff' : '#ffe27a'} />))}
  <rect x={-w / 2 - 3} y={-h - 6} width={w + 6} height="7" fill="#2b3142" /></>)
const crane: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(20)}
  <path d="M0 0 V-130 M-8 0 V-130 M-8 -130 H80 M-8 -130 L-40 -130 M0 -130 L-4 -150 L-8 -130" stroke="#f5b82e" strokeWidth="5" fill="none" />
  {Array.from({ length: 8 }, (_, i) => <path key={i} d={`M-8 ${-i * 16} L0 ${-i * 16 - 16}`} stroke="#d99a1a" strokeWidth="2.5" />)}
  <rect x="-48" y="-138" width="14" height="16" fill="#5f6878" /><path d="M66 -130 V-90" stroke="#2b3142" strokeWidth="2" />
  <rect x="56" y="-90" width="20" height="14" fill="#e8433a" stroke="#8a2b22" strokeWidth="1.5" /></>)
const tree: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(18)}
  <rect x="-4" y="-18" width="8" height="18" fill="#7a5230" /><circle cx="0" cy="-32" r="20" fill="#4caf50" stroke="#2f7d32" strokeWidth="2" />
  <circle cx="-6" cy="-38" r="6" fill="#7bd17f" /></>)
const turbine: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(14)}
  <path d="M-4 0 L-2 -110 H2 L4 0 Z" fill="#f4f6fa" stroke="#a3a8b2" strokeWidth="1.5" />
  {[0, 120, 240].map(a => <path key={a} d="M0 -110 L4 -112 L2 -160 L-2 -112 Z" transform={`rotate(${a} 0 -110)`} fill="#fff" stroke="#a3a8b2" strokeWidth="1.5" />)}
  <circle cx="0" cy="-110" r="5" fill="#5f6878" /></>)
const solar: Decor = (k, x, y, s) => g(k, x, y, s, <>{shadow(30)}
  <path d="M-34 -8 L-24 -34 H34 L24 -8 Z" fill="#2f5bb0" stroke="#1d3a75" strokeWidth="2" />
  <path d="M-29 -21 H29 M-10 -34 L-14 -8 M10 -34 L6 -8" stroke="#8fb8ff" strokeWidth="1.5" /><path d="M0 -8 V2" stroke="#5f6878" strokeWidth="4" /></>)
const car: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <rect x="-22" y="-16" width="44" height="14" rx="5" fill="#e8433a" stroke="#8a2b22" strokeWidth="1.5" />
  <path d="M-12 -16 L-6 -26 H8 L14 -16 Z" fill="#cfe9ff" stroke="#8a2b22" strokeWidth="1.5" />
  <circle cx="-12" cy="-2" r="5" fill="#2b3142" /><circle cx="12" cy="-2" r="5" fill="#2b3142" /></>)

const planet = (color: string, ring?: string): Decor => (k, x, y, s) => g(k, x, y, s, <>
  <circle cx="0" cy="-40" r="34" fill={color} /><path d="M-30 -52 Q0 -40 32 -54" stroke="#ffffff33" strokeWidth="6" fill="none" />
  <circle cx="-12" cy="-30" r="6" fill="#00000022" /><circle cx="10" cy="-56" r="4" fill="#00000022" />
  {ring && <ellipse cx="0" cy="-40" rx="58" ry="12" fill="none" stroke={ring} strokeWidth="5" transform="rotate(-16 0 -40)" />}</>)
const rocket: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <path d="M0 -90 Q16 -70 14 -30 H-14 Q-16 -70 0 -90 Z" fill="#f4f6fa" stroke="#8a8f99" strokeWidth="2" />
  <circle cx="0" cy="-58" r="7" fill="#39c0ff" stroke="#2b3142" strokeWidth="2" />
  <path d="M-14 -40 L-26 -20 L-14 -26 Z M14 -40 L26 -20 L14 -26 Z" fill="#e8433a" />
  <path d="M-8 -30 Q0 -4 8 -30 Z" fill="#ffb02e" /><path d="M-4 -30 Q0 -14 4 -30 Z" fill="#fff6a8" /></>)
const satellite: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <rect x="-10" y="-50" width="20" height="20" fill="#c9ced6" stroke="#5f6878" strokeWidth="2" />
  <rect x="-48" y="-46" width="32" height="12" fill="#2f5bb0" stroke="#8fb8ff" strokeWidth="1.5" /><rect x="16" y="-46" width="32" height="12" fill="#2f5bb0" stroke="#8fb8ff" strokeWidth="1.5" />
  <path d="M0 -50 V-62" stroke="#c9ced6" strokeWidth="2" /><circle cx="0" cy="-64" r="3" fill="#ff3fd0" /></>)
const atom: Decor = (k, x, y, s) => g(k, x, y, s, <>
  {[0, 60, 120].map(a => <ellipse key={a} cx="0" cy="-36" rx="30" ry="11" fill="none" stroke="#7ff6ff" strokeWidth="2.5" transform={`rotate(${a} 0 -36)`} />)}
  <circle cx="0" cy="-36" r="6" fill="#ff3fd0" /></>)
const dome: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <path d="M-50 0 Q-50 -56 0 -56 Q50 -56 50 0 Z" fill="#7ff6ff" fillOpacity=".25" stroke="#7ff6ff" strokeWidth="3" />
  <path d="M-25 0 Q-25 -50 0 -56 M25 0 Q25 -50 0 -56 M-48 -20 H48" stroke="#7ff6ff" strokeWidth="1.5" fill="none" opacity=".7" />
  <rect x="-16" y="-24" width="32" height="24" fill="#2a3a7a" stroke="#7ff6ff" strokeWidth="1.5" /><rect x="-60" y="-4" width="120" height="6" fill="#3d4f99" /></>)
const sparkle: Decor = (k, x, y, s) => g(k, x, y, s, <path d="M0 -26 L5 -5 L26 0 L5 5 L0 26 L-5 5 L-26 0 L-5 -5 Z" fill="#fff6c4" opacity=".9" />)
const asteroid: Decor = (k, x, y, s) => g(k, x, y, s, <>
  <path d="M-20 -6 L-12 -24 L8 -28 L22 -14 L18 4 L-2 8 Z" fill="#6f6a8c" stroke="#4a4566" strokeWidth="2" />
  <circle cx="-4" cy="-14" r="4" fill="#4a4566" /><circle cx="10" cy="-4" r="3" fill="#4a4566" /></>)

/* ---------- goals at the top of each map ---------- */

function Goal({ color, children }: { color: string; children?: ReactNode }) {
  return <g>
    <ellipse cx="0" cy="6" rx="120" ry="20" fill="#00000026" />
    <rect x="-90" y="-70" width="44" height="76" fill="#f4f1ea" stroke="#5f6878" strokeWidth="3" />
    <rect x="46" y="-70" width="44" height="76" fill="#f4f1ea" stroke="#5f6878" strokeWidth="3" />
    <rect x="-50" y="-46" width="100" height="52" fill="#fbfaf6" stroke="#5f6878" strokeWidth="3" />
    {[-90, -68, 46, 68].map(x => <rect key={x} x={x} y="-82" width="22" height="12" fill="#f4f1ea" stroke="#5f6878" strokeWidth="3" />)}
    <path d="M-96 -82 L-68 -118 L-40 -82 Z M40 -82 L68 -118 L96 -82 Z" fill={color} stroke="#2b3142" strokeWidth="3" strokeLinejoin="round" />
    <path d="M-18 6 V-18 Q0 -36 18 -18 V6 Z" fill="#6e4522" stroke="#2b3142" strokeWidth="3" />
    <path d="M0 -46 V-120" stroke="#5f6878" strokeWidth="4" /><path d="M2 -120 L46 -106 L2 -92 Z" fill={color} stroke="#2b3142" strokeWidth="2.5" />
    <path d="M16 -110 l2.4 5 5.4 .7 -4 3.7 1 5.3 -4.8 -2.6 -4.8 2.6 1 -5.3 -4 -3.7 5.4 -.7z" fill="#ffe27a" />
    {children}
  </g>
}

function waves(color: string, count: number, height: number) {
  return Array.from({ length: count }, (_, i) => {
    const y = 60 + (i * 211) % Math.max(height - 80, 100)
    const x = (i * 337) % 900
    return <path key={i} d={`M${x} ${y} q12 -8 24 0 q12 8 24 0`} stroke={color} strokeWidth="4" fill="none" strokeLinecap="round" opacity=".6" />
  })
}

function stars(count: number, height: number) {
  return Array.from({ length: count }, (_, i) => <circle key={i} cx={(i * 397) % 1000} cy={(i * 263) % height} r={i % 7 === 0 ? 2.6 : 1.4} fill="#fff" opacity={0.5 + (i % 4) * 0.12} />)
}

export function themeFor(grade: number, height: number): MapTheme {
  switch (grade) {
    case 7: return {
      name: 'mountain', accent: '#2f6fd6', seed: 7, amplitude: 270,
      ground: <><rect width="1000" height={height} fill="#e7f1f6" />
        {Array.from({ length: Math.ceil(height / 300) }, (_, i) => <ellipse key={i} cx={i % 2 ? 820 : 180} cy={150 + i * 300} rx="260" ry="120" fill="#cfe5c2" opacity=".8" />)}</>,
      road: [['#5e5246', 96], ['#a8937a', 80]], dash: ['#efe6d8', 5, '4 16'],
      decor: [pine, pine, pine, rock, tent, flag, cabin], big: [peak, lake], goal: <Goal color="#2f6fd6" />,
    }
    case 8: return {
      name: 'ocean', accent: '#ff8a3d', seed: 8, amplitude: 280, island: '#f3d79c',
      ground: <><rect width="1000" height={height} fill="#3db3df" />{waves('#bdf0ff', Math.ceil(height / 40), height)}</>,
      road: [['#6e4522', 64], ['#c8915a', 52]], dash: ['#8a5a2e', 52, '3 11'],
      decor: [boat, fish, buoy, coral, fish], big: [islet, lighthouse], goal: <Goal color="#ff8a3d" />,
    }
    case 9: return {
      name: 'desert', accent: '#c2452d', seed: 9, amplitude: 300,
      ground: <><rect width="1000" height={height} fill="#f2d397" />
        {Array.from({ length: Math.ceil(height / 120) }, (_, i) => <path key={i} d={`M${(i * 173) % 700} ${80 + i * 120} q60 -26 120 0 t120 0`} stroke="#e3b96f" strokeWidth="5" fill="none" />)}</>,
      road: [['#9a6a38', 92], ['#d8a764', 76]], dash: ['#f5deb0', 5, '14 14'],
      decor: [cactus, cactus, rock, camp, dune], big: [pyramid, oasis], goal: <Goal color="#c2452d" />,
    }
    case 10: return {
      name: 'city', accent: '#7b4fd1', seed: 10, amplitude: 250,
      ground: <><rect width="1000" height={height} fill="#d5dde2" />
        {Array.from({ length: Math.ceil(height / 260) }, (_, i) => <rect key={i} x={i % 2 ? 760 : 30} y={100 + i * 260} width="210" height="150" rx="20" fill="#a9d99a" />)}</>,
      road: [['#2b3142', 104], ['#4a505c', 92]], dash: ['#ffffff', 5, '22 18'],
      decor: [tree, tree, car, solar, turbine], big: [tower('#ffb36b', 70, 150), tower('#8fb8ff', 60, 190), tower('#b58cff', 80, 120), crane],
      goal: <Goal color="#7b4fd1" />,
    }
    case 11: return {
      name: 'science', accent: '#e83fd0', seed: 11, amplitude: 280,
      ground: <><rect width="1000" height={height} fill="#141a3c" />
        <ellipse cx="200" cy={height * 0.3} rx="320" ry="160" fill="#3b2a7a" opacity=".45" /><ellipse cx="820" cy={height * 0.7} rx="300" ry="180" fill="#123f6e" opacity=".5" />
        {stars(Math.ceil(height / 12), height)}</>,
      road: [['#2de2ff44', 108], ['#1c2a5e', 70]], dash: ['#7ff6ff', 4, '12 14'],
      decor: [sparkle, asteroid, atom, satellite, sparkle], big: [planet('#ff9f5a', '#ffd56b'), planet('#7b6cf0'), rocket, dome],
      goal: <Goal color="#e83fd0" />,
    }
    default: return {
      name: 'jungle', accent: '#e0533c', seed: 6, amplitude: 280,
      ground: <><rect width="1000" height={height} fill="#8fd16a" />
        {Array.from({ length: Math.ceil(height / 220) }, (_, i) => <ellipse key={i} cx={(i * 389) % 1000} cy={120 + i * 220} rx="200" ry="90" fill="#a6de80" />)}</>,
      road: [['#9c6a36', 96], ['#e3b874', 80]],
      decor: [palm, bush, bush, mushroom, stump, fern, rock], big: [pond, crystal], goal: <Goal color="#e0533c" />,
    }
  }
}

/** The scenery SVG: ground, road through every level, islands/goal, and scattered decorations. */
export function RoadScenery({ grade, count }: { grade: number; count: number }) {
  const height = mapHeight(count)
  const theme = themeFor(grade, height)
  const points = levelPoints(count, theme)
  const route = [{ x: 500, y: height + 20 }, ...points, { x: 500, y: 150 }]
  const path = smoothPath(route)
  const roadX = (y: number) => {
    for (let i = 0; i < route.length - 1; i++) {
      const a = route[i], b = route[i + 1]
      if (y <= a.y && y >= b.y) return a.x + (b.x - a.x) * ((a.y - y) / (a.y - b.y || 1))
    }
    return 500
  }
  const next = random(theme.seed * 7919)
  const pieces: { y: number; node: ReactNode }[] = []
  // Landmarks first: one between every pair of levels, on the open side of the road.
  const landmarks: Point[] = []
  if (theme.big) for (let k = 0; k < count - 1; k += 2) {
    const y = height - BOTTOM - (k + 0.5) * STEP
    const rx = roadX(y)
    const x = Math.min(860, Math.max(140, rx > 500 ? rx - 340 : rx + 340))
    if (Math.abs(x - rx) < 230) continue
    landmarks.push({ x, y })
    const piece = theme.big[Math.floor(next() * theme.big.length)]
    pieces.push({ y, node: piece(`b${k}`, x, y, 0.85 + next() * 0.25) })
  }
  const tries = count * 9
  for (let i = 0; i < tries; i++) {
    const y = 40 + next() * (height - 40)
    const x = 40 + next() * 920
    if (Math.abs(x - roadX(y)) < 150 || (y < 300 && Math.abs(x - 500) < 220)) continue
    if (landmarks.some(mark => Math.abs(mark.x - x) < 130 && y > mark.y - 170 && y < mark.y + 40)) continue
    const big = false
    const set = theme.decor
    const piece = set[Math.floor(next() * set.length)]
    pieces.push({ y, node: piece(`d${i}`, x, y, big ? 0.9 + next() * 0.3 : 0.8 + next() * 0.5) })
  }
  pieces.sort((a, b) => a.y - b.y)
  return <svg viewBox={`0 0 ${MAP_WIDTH} ${height}`} className="road-art" aria-hidden="true">
    {theme.ground}
    {theme.island && points.map((p, i) => <g key={i}><ellipse cx={p.x} cy={p.y + 10} rx="96" ry="58" fill="#fff4d6" /><ellipse cx={p.x} cy={p.y + 8} rx="84" ry="48" fill={theme.island} /></g>)}
    {theme.road.map(([color, width], i) => <path key={i} d={path} stroke={color} strokeWidth={width} fill="none" strokeLinecap="round" strokeLinejoin="round" />)}
    {theme.dash && <path d={path} stroke={theme.dash[0]} strokeWidth={theme.dash[1]} strokeDasharray={theme.dash[2]} fill="none" strokeLinecap="butt" />}
    {pieces.map(piece => piece.node)}
    <g transform="translate(500 175)">{theme.goal}</g>
    <g transform={`translate(${points[0] ? points[0].x + 120 : 620} ${height - 60})`}>
      <path d="M0 0 V-56" stroke="#6e4522" strokeWidth="6" /><rect x="-40" y="-82" width="80" height="30" rx="6" fill="#fff6e0" stroke="#6e4522" strokeWidth="3" />
      <text x="0" y="-61" textAnchor="middle" fontSize="18" fontWeight="800" fill="#6e4522" fontFamily="Manrope Variable, sans-serif">START</text>
    </g>
  </svg>
}
