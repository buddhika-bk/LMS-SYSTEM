import { useId, type ReactNode } from 'react'

/**
 * Layered cartoon character (report §6). Original vector art: big head, expressive eyes, outlined shapes.
 * Every layer shares one 200×260 frame and fixed anchors (head centre 100,76; shoulders y≈124; waist y≈180;
 * feet y≈244), so any item combines with any other. Parts are keyed by `asset_key`; production art can
 * replace a layer without changing the data model or the layer order in <Avatar>.
 */
export type Base = 'female' | 'male'
export type EquippedMap = Partial<Record<string, { assetKey: string } | undefined>>

const OUT = '#3a2a22'
const W = 2.2
type Point = [number, number]
const lerp = (a: Point, b: Point, t: number): Point => [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t]
const line = (a: Point, b: Point) => `M${a[0]} ${a[1]} L${b[0]} ${b[1]}`

/** Older rows store keys as "avatar/hair/…"; the renderer only cares about "hair/…". */
const norm = (asset?: string) => asset?.replace(/^avatar\//, '')

const skins: Record<string, [string, string]> = {
  tan: ['#c98a5f', '#ab6f48'], light: ['#f7d6bd', '#e3b391'], medium: ['#e0a679', '#c4895e'], deep: ['#8a5634', '#6c3f24'],
}
const hairs: Record<string, [string, string]> = {
  black: ['#2b2321', '#120d0b'], brown: ['#6e4428', '#4b2c18'], auburn: ['#c45a2c', '#8f3c1b'], blonde: ['#efc86b', '#c99a3a'],
  pink: ['#ff8fc8', '#e0609f'], blue: ['#3f8cff', '#2463c9'], purple: ['#9b6cf0', '#7046c9'],
}

type Rig = { s: number; shoulderL: Point; shoulderR: Point; handL: Point; handR: Point }
function rig(base: Base): Rig {
  const s = base === 'male' ? 30 : 27
  return { s, shoulderL: [100 - s + 5, 130], shoulderR: [100 + s - 5, 130], handL: [100 - s - 12, 186], handR: [100 + s + 12, 186] }
}

/* ---------- backgrounds ---------- */

function Background({ asset }: { asset?: string }) {
  let scene: ReactNode = <rect width="200" height="260" fill="#eaf1ff" />
  if (asset === 'background/forest') scene = <g>
    <rect width="200" height="260" fill="#e2f4d6" />
    <circle cx="28" cy="74" r="28" fill="#94cf7e" /><circle cx="52" cy="58" r="22" fill="#a7da8f" /><circle cx="170" cy="62" r="30" fill="#86c46f" />
    <rect x="25" y="96" width="8" height="70" fill="#8a6a3b" /><rect x="167" y="88" width="8" height="78" fill="#8a6a3b" />
    <rect y="196" width="200" height="64" fill="#b6e0a0" />
  </g>
  if (asset === 'background/ocean') scene = <g>
    <rect width="200" height="260" fill="#d4eefa" /><circle cx="162" cy="46" r="20" fill="#ffe08a" />
    <path d="M0 176 Q25 166 50 176 T100 176 T150 176 T200 176 V200 H0Z" fill="#7cc6e6" />
    <rect y="196" width="200" height="64" fill="#f4e2b8" />
  </g>
  if (asset === 'background/city') scene = <g>
    <rect width="200" height="260" fill="#e3e8f2" />
    {[[6, 96, 34], [44, 70, 30], [146, 84, 46], [114, 120, 30]].map(([x, y, w]) => <g key={x}>
      <rect x={x} y={y} width={w} height={200 - y} fill="#b9c4d9" />
      {Array.from({ length: Math.floor((196 - y) / 18) }, (_, row) => <rect key={row} x={x + 6} y={y + 8 + row * 18} width={w - 12} height="7" fill="#e9eef7" />)}
    </g>)}
    <rect y="196" width="200" height="64" fill="#c9ced8" />
  </g>
  if (asset === 'background/school') scene = <g>
    <rect width="200" height="260" fill="#f4ebdd" />
    <rect x="0" y="0" width="200" height="14" fill="#e6dccb" />
    {[40, 100, 160].map(x => <rect key={x} x={x - 16} y="4" width="32" height="5" rx="2" fill="#fffbe8" />)}
    <rect x="14" y="54" width="54" height="40" rx="3" fill="#c99b62" stroke="#a87b44" strokeWidth="2" />
    <rect x="20" y="60" width="16" height="12" fill="#fff" /><rect x="40" y="62" width="20" height="10" fill="#ffd36e" /><rect x="24" y="76" width="30" height="12" fill="#9ed2f0" />
    {[140, 160, 180].map(x => <g key={x}>
      <rect x={x} y="40" width="19" height="156" fill="#3fb3a6" stroke="#2c8b80" strokeWidth="1.5" />
      {[52, 58, 64].map(y => <rect key={y} x={x + 4} y={y} width="11" height="2" fill="#2c8b80" />)}
      <rect x={x + 13} y="112" width="3" height="10" rx="1" fill="#e9f7f5" />
    </g>)}
    <path d="M0 196 H200 V260 H0Z" fill="#e9dcc6" />
    {[0, 1, 2, 3].map(row => [0, 1, 2, 3, 4, 5].map(col => (row + col) % 2 === 0 &&
      <rect key={`${row}${col}`} x={col * 34} y={196 + row * 16} width="34" height="16" fill="#dccaab" opacity=".7" />))}
  </g>
  if (asset === 'background/classroom') scene = <g>
    <rect width="200" height="260" fill="#eaf3e6" />
    <rect x="16" y="20" width="168" height="80" rx="4" fill="#2f5d47" stroke="#8a6a3b" strokeWidth="5" />
    <text x="30" y="52" fill="#f4f4ec" fontSize="16" fontFamily="Comic Sans MS, Segoe Print, sans-serif">2x + 3 = 11</text>
    <text x="34" y="82" fill="#ffe39a" fontSize="15" fontFamily="Comic Sans MS, Segoe Print, sans-serif">x = 4 ✓</text>
    <text x="136" y="80" fill="#9fd3ff" fontSize="26" fontFamily="serif">π</text>
    <circle cx="156" cy="44" r="12" fill="none" stroke="#f4f4ec" strokeWidth="2" /><path d="M144 44 H168" stroke="#f4f4ec" strokeWidth="2" />
    <rect y="196" width="200" height="64" fill="#d7b48a" />
    {[0, 1, 2, 3].map(row => <path key={row} d={`M0 ${200 + row * 16} H200`} stroke="#c09a6c" strokeWidth="2" />)}
  </g>
  if (asset === 'background/park') scene = <g>
    <rect width="200" height="260" fill="#cfeeff" /><circle cx="166" cy="40" r="18" fill="#ffe27a" />
    {[[40, 40], [120, 28]].map(([x, y]) => <g key={x} fill="#fff"><ellipse cx={x} cy={y} rx="20" ry="9" /><ellipse cx={x + 12} cy={y - 6} rx="12" ry="9" /></g>)}
    <path d="M0 150 Q60 120 120 146 T200 138 V200 H0Z" fill="#9fdc84" />
    <circle cx="30" cy="120" r="26" fill="#5fbf5a" /><rect x="26" y="136" width="8" height="40" fill="#8a6a3b" />
    <circle cx="176" cy="112" r="22" fill="#6fcf62" /><rect x="172" y="126" width="8" height="46" fill="#8a6a3b" />
    {[[60, 186], [150, 180], [120, 194]].map(([x, y]) => <g key={x}><circle cx={x} cy={y} r="3" fill="#ff8fc8" /><circle cx={x + 7} cy={y + 3} r="3" fill="#ffd34d" /></g>)}
    <rect y="196" width="200" height="64" fill="#8fd16f" /><path d="M70 260 Q96 220 104 196 L118 196 Q114 224 130 260 Z" fill="#e8d4a8" />
  </g>
  if (asset === 'background/beach') scene = <g>
    <rect width="200" height="260" fill="#bfe9ff" /><circle cx="40" cy="44" r="18" fill="#ffd56b" />
    <rect y="150" width="200" height="50" fill="#38b6e8" /><path d="M0 160 Q20 154 40 160 T80 160 T120 160 T160 160 T200 160" stroke="#fff" strokeWidth="2" fill="none" opacity=".7" />
    <rect y="190" width="200" height="70" fill="#f6dfa4" />
    <path d="M168 196 Q164 140 172 100" stroke="#9a6a3b" strokeWidth="7" fill="none" />
    {[-60, -20, 20, 60, 100].map(a => <ellipse key={a} cx="172" cy="100" rx="24" ry="6" fill="#4cbf5a" transform={`rotate(${a} 172 100) translate(18 0)`} />)}
    <path d="M14 200 L40 150 L66 200 Z" fill="#ff6b6b" /><path d="M27 200 L40 150 L53 200 Z" fill="#fff" /><path d="M40 150 V214" stroke="#666" strokeWidth="2" />
    <circle cx="150" cy="226" r="7" fill="#ff8fc8" /><path d="M143 226 H157" stroke="#fff" strokeWidth="2" />
  </g>
  if (asset === 'background/bedroom') scene = <g>
    <rect width="200" height="260" fill="#efe4ff" />
    <rect x="18" y="30" width="56" height="62" rx="4" fill="#bfe9ff" stroke="#fff" strokeWidth="5" /><path d="M46 30 V92 M18 61 H74" stroke="#fff" strokeWidth="3" />
    <rect x="128" y="26" width="44" height="56" rx="3" fill="#ffd34d" stroke="#e6a82a" strokeWidth="2" />
    <text x="150" y="62" textAnchor="middle" fontSize="22" fontWeight="800" fill="#7b3fc4" fontFamily="sans-serif">π</text>
    <rect x="132" y="128" width="68" height="40" rx="6" fill="#ff9fc8" /><rect x="132" y="120" width="68" height="14" rx="6" fill="#fff" /><rect x="124" y="110" width="10" height="72" rx="3" fill="#a77ad8" />
    <rect x="0" y="140" width="34" height="56" fill="#a77ad8" /><rect x="4" y="146" width="26" height="20" fill="#c9a6f0" /><circle cx="17" cy="138" r="7" fill="#ffd34d" />
    <rect y="196" width="200" height="64" fill="#d8c3a5" /><ellipse cx="100" cy="230" rx="76" ry="18" fill="#7ee0c8" opacity=".75" />
  </g>
  if (asset === 'background/stadium') scene = <g>
    <rect width="200" height="260" fill="#2a3a7a" />
    {[0, 1, 2, 3].map(row => <rect key={row} y={70 + row * 22} width="200" height="18" fill={row % 2 ? '#3d4f99' : '#34468c'} />)}
    {Array.from({ length: 48 }, (_, i) => <circle key={i} cx={6 + (i % 16) * 12.5} cy={80 + Math.floor(i / 16) * 22} r="3"
      fill={['#ff6b6b', '#ffd34d', '#7ee0ff', '#fff'][i % 4]} />)}
    {[24, 176].map(x => <g key={x}><rect x={x - 2} y="10" width="4" height="56" fill="#9aa3b5" /><rect x={x - 14} y="4" width="28" height="12" rx="2" fill="#fffbd6" /></g>)}
    <rect y="160" width="200" height="100" fill="#4caf50" />
    {[0, 1, 2, 3, 4].map(i => <rect key={i} x={i * 40} y="160" width="20" height="100" fill="#5dbf60" />)}
    <path d="M0 210 H200 M100 160 V260" stroke="#fff" strokeWidth="2.5" opacity=".85" /><circle cx="100" cy="210" r="24" fill="none" stroke="#fff" strokeWidth="2.5" opacity=".85" />
  </g>
  if (asset === 'background/city-night') scene = <g>
    <rect width="200" height="260" fill="#1d2152" /><circle cx="158" cy="38" r="14" fill="#fff6c4" /><circle cx="164" cy="34" r="12" fill="#1d2152" />
    {[[20, 20], [60, 40], [100, 16], [130, 60], [40, 70], [186, 80]].map(([x, y]) => <circle key={x} cx={x} cy={y} r="1.4" fill="#fff" />)}
    {[[4, 100, 36], [42, 72, 32], [80, 112, 28], [112, 86, 34], [150, 104, 46]].map(([x, y, w]) => <g key={x}>
      <rect x={x} y={y} width={w} height={200 - y} fill="#2f3570" />
      {Array.from({ length: Math.floor((190 - y) / 14) }, (_, row) => [0, 1].map(col => (row + col + x) % 3 !== 0 &&
        <rect key={`${row}${col}`} x={x + 6 + col * (w / 2 - 4)} y={y + 8 + row * 14} width={w / 2 - 10} height="6" fill="#ffd56b" />))}
    </g>)}
    <rect y="196" width="200" height="64" fill="#3a3f63" /><path d="M0 228 H200" stroke="#ffd56b" strokeWidth="3" strokeDasharray="14 10" />
  </g>
  if (asset === 'background/space') scene = <g>
    <rect width="200" height="260" fill="#160f3a" />
    {Array.from({ length: 30 }, (_, i) => <circle key={i} cx={(i * 53) % 200} cy={(i * 37) % 190} r={i % 5 === 0 ? 1.8 : 1} fill="#fff" opacity={0.6 + (i % 3) * 0.15} />)}
    <circle cx="156" cy="56" r="22" fill="#ff9f5a" /><path d="M128 64 Q156 44 186 50" stroke="#ffd56b" strokeWidth="4" fill="none" />
    <ellipse cx="156" cy="58" rx="36" ry="8" fill="none" stroke="#ffd56b" strokeWidth="3" transform="rotate(-14 156 58)" />
    <circle cx="36" cy="40" r="10" fill="#7ee0ff" opacity=".85" />
    <g transform="rotate(30 34 120)"><path d="M28 104 Q34 88 40 104 V128 H28 Z" fill="#f4f4ec" /><circle cx="34" cy="110" r="3" fill="#7ee0ff" /><path d="M28 128 L24 136 L28 132 Z M40 128 L44 136 L40 132 Z" fill="#ff6b6b" /><path d="M31 130 L34 142 L37 130 Z" fill="#ffd56b" /></g>
    <path d="M0 200 Q50 186 100 196 T200 192 V260 H0Z" fill="#8c86a8" />
    {[[30, 220, 8], [140, 230, 11], [96, 246, 6]].map(([x, y, r]) => <ellipse key={x} cx={x} cy={y} rx={r} ry={r / 2.4} fill="#6f6a8c" />)}
  </g>
  return <g>{scene}<ellipse cx="100" cy="251" rx="44" ry="7" fill="#0000001f" /></g>
}

/* ---------- hair ---------- */

function parseHair(asset?: string) {
  const key = norm(asset)
  if (!key?.startsWith('hair/')) return undefined
  const [style, color = 'black'] = key.slice(5).split('-')
  return { style, colors: hairs[color] ?? hairs.black }
}

function HairBack({ asset }: { asset?: string }) {
  const hair = parseHair(asset)
  if (!hair) return null
  const [c, d] = hair.colors
  const props = { fill: c, stroke: OUT, strokeWidth: W }
  switch (hair.style) {
    case 'long': return <g><path d="M50 78 Q40 160 64 180 Q100 190 136 180 Q160 160 150 78 Z" {...props} />
      <path d="M66 120 Q64 150 72 172 M134 120 Q136 150 128 172" stroke={d} strokeWidth="2" fill="none" /></g>
    case 'braids': return <g>{[60, 140].map(x => <g key={x}>
      {[106, 120, 134, 148, 162].map(y => <ellipse key={y} cx={x} cy={y} rx="9" ry="8" {...props} />)}
      <rect x={x - 5} y="170" width="10" height="5" rx="2" fill="#e8577e" stroke={OUT} strokeWidth="1.5" />
      <path d={`M${x - 4} 175 L${x} 186 L${x + 4} 175 Z`} {...props} /></g>)}</g>
    case 'ponytail': return <g><path d="M122 46 Q176 46 168 112 Q164 150 148 164 Q156 124 146 94 Q140 66 116 54 Z" {...props} />
      <path d="M150 80 Q158 108 152 138" stroke={d} strokeWidth="2" fill="none" />
      <circle cx="126" cy="50" r="6" fill="#e8577e" stroke={OUT} strokeWidth="1.5" /></g>
    case 'bob': return <path d="M50 76 Q44 120 60 128 L140 128 Q156 120 150 76 Z" {...props} />
    case 'straight': return <g><path d="M50 74 Q42 150 54 198 L146 198 Q158 150 150 74 Z" {...props} />
      <path d="M70 130 Q68 168 72 194 M130 130 Q132 168 128 194" stroke={d} strokeWidth="2" fill="none" /></g>
    case 'buns': return <g>{[64, 136].map(x => <g key={x}><circle cx={x} cy="30" r="19" {...props} />
      <path d={`M${x - 9} 26 Q${x} 16 ${x + 9} 26 Q${x} 34 ${x - 5} 28`} stroke={d} strokeWidth="2" fill="none" /></g>)}</g>
    case 'afro': return <g>{[[100, 40, 46], [62, 56, 30], [138, 56, 30], [58, 88, 22], [142, 88, 22]].map(([x, y, r]) =>
      <circle key={`${x}${y}`} cx={x} cy={y} r={r} {...props} />)}</g>
    default: return null
  }
}

function HairFront({ asset }: { asset?: string }) {
  const hair = parseHair(asset)
  if (!hair) return null
  const [c, d] = hair.colors
  const props = { fill: c, stroke: OUT, strokeWidth: W }
  const shine = <path d="M78 42 Q96 33 116 38" stroke="#fff" strokeOpacity=".35" strokeWidth="3" fill="none" strokeLinecap="round" />
  switch (hair.style) {
    case 'wavy': return <g>
      <path d="M54 88 Q46 32 100 30 Q154 32 146 88 Q140 66 126 58 Q114 68 100 58 Q86 68 74 58 Q60 66 54 88 Z" {...props} />
      {[[62, 58, 15], [78, 42, 16], [100, 35, 17], [122, 42, 16], [138, 58, 15], [54, 76, 10], [146, 76, 10]].map(([x, y, r]) =>
        <circle key={`${x}${y}`} cx={x} cy={y} r={r} {...props} />)}
      {[[72, 46], [96, 38], [118, 46], [136, 60]].map(([x, y]) => <path key={x} d={`M${x} ${y} q6 -6 10 2`} stroke={d} strokeWidth="2" fill="none" />)}
      <path d="M70 62 q8 10 16 2 q8 10 16 0 q8 10 16 2" stroke={OUT} strokeWidth={W} fill={c} />
      {shine}</g>
    case 'curly': return <g>{[[68, 50], [84, 38], [100, 34], [116, 38], [132, 50], [60, 66], [140, 66], [76, 60], [124, 60], [100, 52]].map(([x, y]) =>
      <circle key={`${x}${y}`} cx={x} cy={y} r="13" {...props} />)}{shine}</g>
    case 'long': case 'braids': case 'ponytail': return <g>
      <path d="M52 92 Q42 28 102 26 Q158 28 148 92 Q146 66 132 52 Q110 72 74 54 Q60 68 52 92 Z" {...props} />
      <path d="M90 34 Q100 46 118 50" stroke={d} strokeWidth="2" fill="none" />{shine}</g>
    case 'bob': return <g><path d="M50 94 Q44 26 100 26 Q156 26 150 94 L140 94 Q138 64 100 62 Q62 64 60 94 Z" {...props} />{shine}</g>
    case 'quiff': return <g>
      <path d="M54 86 Q50 50 70 38 L132 38 Q150 50 146 86 Q144 66 132 58 Q112 54 96 58 Q76 62 64 68 Q58 74 54 86 Z" {...props} />
      <path d="M66 44 Q74 10 116 8 Q146 10 142 36 Q130 30 114 32 Q100 42 84 44 Q74 46 66 44 Z" {...props} />
      <path d="M84 30 Q100 16 126 18 M90 38 Q108 26 132 28" stroke={d} strokeWidth="2" fill="none" strokeLinecap="round" />
      <path d="M56 72 Q55 82 58 90 M144 72 Q145 82 142 90" stroke={d} strokeWidth="4" fill="none" strokeLinecap="round" />
      <path d="M92 16 Q108 10 124 14" stroke="#fff" strokeOpacity=".4" strokeWidth="3" fill="none" strokeLinecap="round" /></g>
    case 'fade': return <g>
      <path d="M56 80 Q50 34 100 30 Q150 34 144 80 Q140 58 120 54 Q100 52 80 54 Q60 58 56 80 Z" {...props} />
      <path d="M56 70 Q54 82 58 92 M144 70 Q146 82 142 92" stroke={c} strokeOpacity=".55" strokeWidth="5" fill="none" strokeLinecap="round" />
      <path d="M76 44 Q100 36 124 44" stroke={d} strokeWidth="2" fill="none" />{shine}</g>
    case 'spiky': return <g>
      <path d="M54 88 L50 52 L64 56 L62 30 L80 42 L86 16 L100 36 L114 14 L120 40 L140 28 L138 54 L152 50 L146 88 Q140 64 126 58 Q100 66 74 58 Q60 64 54 88 Z" {...props} strokeLinejoin="round" />
      <path d="M86 26 L92 44 M114 24 L110 44" stroke={d} strokeWidth="2" />{shine}</g>
    case 'straight': return <g>
      <path d="M100 28 Q50 28 50 96 Q58 70 74 60 Q92 50 100 36 Q108 50 126 60 Q142 70 150 96 Q150 28 100 28 Z" {...props} />
      <path d="M52 84 Q46 132 56 168 L66 168 Q60 128 64 92 Z" {...props} /><path d="M148 84 Q154 132 144 168 L134 168 Q140 128 136 92 Z" {...props} />
      <path d="M80 36 Q92 30 100 36" stroke="#fff" strokeOpacity=".4" strokeWidth="3" fill="none" strokeLinecap="round" /></g>
    case 'buns': return <g>
      <path d="M52 90 Q44 28 100 28 Q156 28 148 90 Q144 64 128 56 Q118 62 108 56 L100 46 L92 56 Q82 62 72 56 Q56 64 52 90 Z" {...props} />{shine}</g>
    case 'afro': return <g>{[[70, 44], [88, 34], [108, 32], [126, 40], [138, 54], [60, 58]].map(([x, y]) => <circle key={`${x}${y}`} cx={x} cy={y} r="14" {...props} />)}
      <path d="M62 66 Q100 50 138 66" stroke={c} strokeWidth="10" fill="none" />{shine}</g>
    default: return <g><path d="M54 88 Q46 30 100 28 Q154 30 146 88 Q142 64 128 56 Q118 66 104 54 Q90 66 78 56 Q62 64 54 88 Z" {...props} />{shine}</g>
  }
}

/* ---------- body ---------- */

function Limb({ from, to, skin, width = 12 }: { from: Point; to: Point; skin: string; width?: number }) {
  return <g strokeLinecap="round"><path d={line(from, to)} stroke={OUT} strokeWidth={width + 4} /><path d={line(from, to)} stroke={skin} strokeWidth={width} /></g>
}

function Body({ base, skin }: { base: Base; skin: [string, string] }) {
  const r = rig(base)
  return <g>
    <Limb from={[89, 180]} to={[89, 238]} skin={skin[0]} width={13} /><Limb from={[111, 180]} to={[111, 238]} skin={skin[0]} width={13} />
    <Limb from={r.shoulderL} to={r.handL} skin={skin[0]} /><Limb from={r.shoulderR} to={r.handR} skin={skin[0]} />
    <path d={`M${100 - r.s} 128 Q${100 - r.s} 120 ${100 - r.s + 10} 120 H${100 + r.s - 10} Q${100 + r.s} 120 ${100 + r.s} 128 L${100 + r.s - 4} 184 H${100 - r.s + 4} Z`} fill={skin[0]} stroke={OUT} strokeWidth={W} />
    <rect x="92" y="106" width="16" height="22" fill={skin[0]} stroke={OUT} strokeWidth={W} />
    <ellipse cx="100" cy="114" rx="9" ry="4" fill={skin[1]} />
  </g>
}

function Hands({ base, skin }: { base: Base; skin: [string, string] }) {
  const r = rig(base)
  return <g fill={skin[0]} stroke={OUT} strokeWidth={W}><circle cx={r.handL[0]} cy={r.handL[1]} r="7.5" /><circle cx={r.handR[0]} cy={r.handR[1]} r="7.5" /></g>
}

function Head({ skin }: { skin: [string, string] }) {
  return <g fill={skin[0]} stroke={OUT} strokeWidth={W}>
    <circle cx="57" cy="86" r="9" /><circle cx="143" cy="86" r="9" />
    <path d="M57 82 q4 4 0 8 M143 82 q-4 4 0 8" stroke={skin[1]} fill="none" />
    <ellipse cx="100" cy="76" rx="44" ry="41" />
  </g>
}

/* ---------- face ---------- */

function Eye({ x, iris = '#5a3a26', star = false, lashes = false, side }: { x: number; iris?: string; star?: boolean; lashes?: boolean; side: -1 | 1 }) {
  return <g>
    <ellipse cx={x} cy="81" rx="8.5" ry="10" fill="#fff" stroke={OUT} strokeWidth="1.8" />
    {star
      ? <path d={`M${x} 73.5 l2.2 4.6 5 .6 -3.7 3.4 1 5 -4.5 -2.5 -4.5 2.5 1 -5 -3.7 -3.4 5 -.6z`} fill="#f5b800" stroke="#c98a00" strokeWidth=".8" />
      : <><circle cx={x + 1} cy="83" r="6.5" fill={iris} /><circle cx={x + 1} cy="83" r="3.2" fill="#1b1210" />
        <path d={`M${x - 4} 86 Q${x + 1} 89.5 ${x + 6} 86`} stroke="#ffffff55" strokeWidth="1.6" fill="none" />
        <circle cx={x + 3.5} cy="79" r="2.4" fill="#fff" /><circle cx={x - 1.5} cy="86" r="1.2" fill="#fff" /></>}
    <path d={`M${x - 9} 77 Q${x} 68 ${x + 9} 77`} stroke={OUT} strokeWidth="2.8" fill="none" strokeLinecap="round" />
    {lashes && <path d={`M${x + side * 9} 77 l${side * 4.5} -2.5 M${x + side * 8} 73.5 l${side * 3.5} -4 M${x + side * 5} 71 l${side * 2} -4.5`} stroke={OUT} strokeWidth="2" strokeLinecap="round" />}
  </g>
}

function ClosedEye({ x }: { x: number }) {
  return <path d={`M${x - 8} 83 Q${x} 74 ${x + 8} 83`} stroke={OUT} strokeWidth="2.8" fill="none" strokeLinecap="round" />
}

const lips: Record<string, string> = { 'makeup/lip-pink': '#e8578f', 'makeup/lip-red': '#d62839', 'makeup/lip-coral': '#ff7a5c', 'makeup/lip-glitter': '#a3236b' }

function HeartEye({ x }: { x: number }) {
  return <path d={`M${x} 90 q-11 -8 -11 -15 a5.5 5.5 0 0 1 11 -2.5 a5.5 5.5 0 0 1 11 2.5 q0 7 -11 15z`} fill="#ff3d6e" stroke={OUT} strokeWidth="1.6" />
}

/** Girls get arched brows, lashes and softer cheeks; boys get bolder, straighter brows. Lipstick (makeup slot) recolours the mouth. */
function Face({ asset, base, skin, makeup }: { asset?: string; base: Base; skin: [string, string]; makeup?: string }) {
  const key = norm(asset)
  const girl = base === 'female'
  const lip = lips[norm(makeup) ?? '']
  const edge = lip ?? OUT
  const eye = (x: number, side: -1 | 1) => key === 'face/hearts' ? <HeartEye x={x} />
    : key === 'face/cheerful' || (side === 1 && key === 'face/wink') ? <ClosedEye x={x} />
      : <Eye x={x} side={side} lashes={girl} star={key === 'face/starry'} iris={girl ? '#6b4a8a' : '#5a3a26'} />
  const stroke = (d: string) => <path d={d} stroke={edge} strokeWidth={lip ? 3.6 : 2.4} fill="none" strokeLinecap="round" />
  const open = <g><path d="M89 100 Q100 114 111 100 Q100 104 89 100 Z" fill="#7a2e2a" stroke={edge} strokeWidth={lip ? 2.8 : 1.8} strokeLinejoin="round" /><ellipse cx="100" cy="107" rx="5" ry="2.6" fill="#f08c94" /></g>
  const mouth = key === 'face/calm' ? stroke('M92 102 Q100 107 108 102')
    : key === 'face/grin' ? <g><path d="M85 99 Q100 118 115 99 Z" fill="#fff" stroke={edge} strokeWidth={lip ? 2.8 : 1.8} strokeLinejoin="round" /><path d="M88 103 Q100 108 112 103" stroke="#d9d0c8" strokeWidth="1.2" fill="none" /></g>
      : key === 'face/starry' ? <ellipse cx="100" cy="104" rx="5" ry="6" fill="#7a2e2a" stroke={edge} strokeWidth={lip ? 2.8 : 1.8} />
        : key === 'face/wink' ? stroke('M90 101 Q100 110 110 101')
          : key === 'face/cool' ? stroke('M90 103 Q102 108 112 99')
            : open
  return <g>
    {girl ? <path d={key === 'face/cool' ? 'M77 66 Q84 59 92 63 M108 60 Q116 54 123 61' : 'M77 66 Q84 59 92 63 M108 63 Q116 59 123 66'} stroke={OUT} strokeWidth="2.2" fill="none" strokeLinecap="round" />
      : <path d={key === 'face/cool' ? 'M75 65 Q84 61 93 63 M107 60 Q116 56 125 61' : 'M75 65 Q84 61 93 63 M107 63 Q116 61 125 65'} stroke={OUT} strokeWidth="3.8" fill="none" strokeLinecap="round" />}
    {eye(84, -1)}{eye(116, 1)}
    <path d="M97 92 Q100 96 103 92" stroke={skin[1]} strokeWidth="2.2" fill="none" strokeLinecap="round" />
    <ellipse cx="72" cy="95" rx="7" ry="4.5" fill="#f2836f" opacity={girl ? 0.5 : 0.32} /><ellipse cx="128" cy="95" rx="7" ry="4.5" fill="#f2836f" opacity={girl ? 0.5 : 0.32} />
    <circle cx="69" cy="93" r="1.4" fill="#fff" opacity=".7" /><circle cx="125" cy="93" r="1.4" fill="#fff" opacity=".7" />
    {mouth}
    {lip && <path d="M95 101.5 Q98 100.5 100 101.5" stroke="#ffffffaa" strokeWidth="1.2" fill="none" strokeLinecap="round" />}
    {norm(makeup) === 'makeup/lip-glitter' && <g fill="#fff">{[[90, 99], [110, 98], [104, 108]].map(([x, y]) => <path key={x} d={`M${x} ${y - 2.5} l.8 1.7 1.7 .8 -1.7 .8 -.8 1.7 -.8 -1.7 -1.7 -.8 1.7 -.8z`} />)}</g>}
  </g>
}

/* ---------- clothing ---------- */

type TopStyle = { color: string; shade: string; sleeve: 'short' | 'long'; collar: 'crew' | 'shirt' | 'polo' | 'v'; body?: 'tee' | 'dress' | 'frock' | 'tunic'
  stripes?: string; tie?: string; heart?: string; pocket?: boolean; buttons?: boolean; bottom?: string
  pattern?: 'check' | 'tiedye' | 'dots' | 'floral' | 'sparkle'; graphic?: 'pi' | 'star' }

const tops: Record<string, TopStyle> = {
  'clothing/explorer-blue': { color: '#3e74d8', shade: '#2f5bb0', sleeve: 'short', collar: 'shirt', pocket: true, buttons: true, bottom: 'bottoms/cargo-khaki' },
  'clothing/school-white': { color: '#f7f7f2', shade: '#d9d9d0', sleeve: 'short', collar: 'shirt', buttons: true, bottom: 'bottoms/trousers-navy' },
  'clothing/tshirt-green': { color: '#36a56c', shade: '#287f52', sleeve: 'short', collar: 'crew', bottom: 'bottoms/jeans' },
  'clothing/dress-yellow': { color: '#f4c34f', shade: '#d9a42f', sleeve: 'short', collar: 'crew', body: 'dress' },
  'clothing/kurta-maroon': { color: '#8a3150', shade: '#6a243c', sleeve: 'long', collar: 'v', body: 'tunic', buttons: true, bottom: 'bottoms/pyjama-cream' },
  'clothing/shirt-tie': { color: '#fbfbf7', shade: '#dcdcd2', sleeve: 'long', collar: 'shirt', tie: '#2b4f8f', bottom: 'bottoms/trousers-navy' },
  'clothing/stripes-orange': { color: '#f6a43a', shade: '#d9852a', sleeve: 'short', collar: 'crew', stripes: '#fff3dc', bottom: 'bottoms/jeans' },
  'clothing/sweater-pink': { color: '#f6c6d8', shade: '#e3a3bc', sleeve: 'long', collar: 'crew', heart: '#e8457c', bottom: 'bottoms/jeans-lavender' },
  'clothing/polo-yellow': { color: '#f7d548', shade: '#d9b52c', sleeve: 'short', collar: 'polo', buttons: true, bottom: 'bottoms/jeans' },
  'clothing/frock-blue': { color: '#7cc4f0', shade: '#58a6d6', sleeve: 'short', collar: 'crew', body: 'frock', heart: '#ffffff' },
  'clothing/tee-pi': { color: '#fdfdfb', shade: '#dedcd6', sleeve: 'short', collar: 'crew', graphic: 'pi', bottom: 'bottoms/jeans' },
  'clothing/tee-star': { color: '#2b2b35', shade: '#17171d', sleeve: 'short', collar: 'crew', graphic: 'star', bottom: 'bottoms/jeans' },
  'clothing/check-red': { color: '#d8433f', shade: '#a8302d', sleeve: 'long', collar: 'shirt', pattern: 'check', buttons: true, bottom: 'bottoms/jeans-black' },
  'clothing/shirt-denim': { color: '#6e95c9', shade: '#5279ad', sleeve: 'long', collar: 'shirt', pocket: true, buttons: true, bottom: 'bottoms/jeans-black' },
  'clothing/tee-tiedye': { color: '#ff9fd0', shade: '#e070ab', sleeve: 'short', collar: 'crew', pattern: 'tiedye', bottom: 'bottoms/denim-shorts' },
  'clothing/frock-floral': { color: '#ffc4de', shade: '#f29bc4', sleeve: 'short', collar: 'crew', body: 'frock', pattern: 'floral' },
  'clothing/frock-dots': { color: '#e94a4a', shade: '#c23434', sleeve: 'short', collar: 'crew', body: 'frock', pattern: 'dots' },
  'clothing/frock-party': { color: '#9b5de5', shade: '#7b3fc4', sleeve: 'short', collar: 'crew', body: 'frock', pattern: 'sparkle' },
}

function Pattern({ kind, shade }: { kind: TopStyle['pattern']; shade: string }) {
  switch (kind) {
    case 'check': return <g opacity=".5">{[62, 76, 90, 104, 118, 132].map(x => <rect key={x} x={x} y="110" width="6" height="120" fill="#7a1f1c" />)}
      {[124, 138, 152, 166, 180, 194, 208].map(y => <rect key={y} x="40" y={y} width="120" height="6" fill="#7a1f1c" />)}</g>
    case 'tiedye': return <g opacity=".85">{[['#ffe066', 46], ['#7ee0ff', 34], ['#b58cff', 22], ['#ffffff', 10]].map(([c, r]) =>
      <circle key={c} cx="100" cy="158" r={r} fill="none" stroke={c as string} strokeWidth="7" />)}</g>
    case 'dots': return <g fill="#fff">{[[76, 136], [96, 146], [118, 134], [84, 168], [110, 164], [70, 196], [92, 206], [116, 200], [134, 210], [62, 212]].map(([x, y]) =>
      <circle key={`${x}${y}`} cx={x} cy={y} r="3.4" />)}</g>
    case 'floral': return <g>{[[78, 140], [114, 150], [92, 170], [70, 200], [104, 208], [132, 198]].map(([x, y]) => <g key={`${x}${y}`}>
      {[0, 72, 144, 216, 288].map(a => <circle key={a} cx={x + 4 * Math.cos(a * Math.PI / 180)} cy={y + 4 * Math.sin(a * Math.PI / 180)} r="3" fill="#fff" />)}
      <circle cx={x} cy={y} r="2.2" fill="#ffd34d" /></g>)}</g>
    case 'sparkle': return <g fill="#fff6c4">{[[80, 140], [116, 150], [96, 172], [70, 204], [104, 212], [130, 200], [86, 222]].map(([x, y]) =>
      <path key={`${x}${y}`} d={`M${x} ${y - 4} l1.2 2.8 2.8 1.2 -2.8 1.2 -1.2 2.8 -1.2 -2.8 -2.8 -1.2 2.8 -1.2z`} />)}
      <path d="M60 192 Q100 202 140 192" stroke={shade} strokeWidth="3" fill="none" /></g>
    default: return null
  }
}

function Top({ asset, base, clip }: { asset?: string; base: Base; clip: string }) {
  const top = tops[norm(asset) ?? '']
  if (!top) return null
  const r = rig(base)
  const s = r.s + 2
  const reach = top.sleeve === 'long' ? 0.86 : 0.42
  const bottomY = top.body === 'tunic' ? 208 : 186
  const torso = `M${100 - s} 128 Q${100 - s} 119 ${100 - s + 10} 119 L90 119 Q100 129 110 119 L${100 + s - 10} 119 Q${100 + s} 119 ${100 + s} 128 L${100 + s - 4} ${bottomY} L${100 - s + 4} ${bottomY} Z`
  const sleeve = (from: Point, to: Point) => <g strokeLinecap="round"><path d={line(from, lerp(from, to, reach))} stroke={OUT} strokeWidth="20" />
    <path d={line(from, lerp(from, to, reach))} stroke={top.color} strokeWidth="15.5" /></g>
  const skirt = `M${100 - s + 2} 176 L${100 + s - 2} 176 L${100 + s + 16} 218 Q100 ${top.body === 'frock' ? 228 : 224} ${100 - s - 16} 218 Z`
  return <g>
    {sleeve(r.shoulderL, r.handL)}{sleeve(r.shoulderR, r.handR)}
    {(top.body === 'dress' || top.body === 'frock') && <>
      <path d={skirt} fill={top.color} stroke={OUT} strokeWidth={W} strokeLinejoin="round" />
      <clipPath id={`${clip}s`}><path d={skirt} /></clipPath>
      <g clipPath={`url(#${clip}s)`}><Pattern kind={top.pattern} shade={top.shade} /></g></>}
    {top.body === 'frock' && <path d={`M${100 - s - 14} 214 q7 8 14 2 q7 8 14 2 q7 8 14 2 q7 8 14 2 q7 8 14 2`} stroke="#fff" strokeWidth="2.5" fill="none" />}
    <path d={torso} fill={top.color} stroke={OUT} strokeWidth={W} strokeLinejoin="round" />
    <clipPath id={clip}><path d={torso} /></clipPath>
    <g clipPath={`url(#${clip})`}>
      <Pattern kind={top.pattern} shade={top.shade} />
      <path d={`M${100 + s - 9} 118 L${100 + s + 2} 118 L${100 + s} ${bottomY} L${100 + s - 13} ${bottomY} Z`} fill={top.shade} opacity=".55" />
      {top.stripes && [134, 148, 162, 176].map(y => <rect key={y} x="50" y={y} width="100" height="6" fill={top.stripes} />)}
    </g>
    {top.body === 'frock' && <path d={`M${100 - s + 3} 176 H${100 + s - 3}`} stroke={top.shade} strokeWidth="4" />}
    {top.graphic === 'pi' && <g><circle cx="100" cy="154" r="13" fill="#3f7be0" stroke={OUT} strokeWidth="1.5" />
      <text x="100" y="160" textAnchor="middle" fontSize="17" fontWeight="700" fill="#fff" fontFamily="serif">π</text></g>}
    {top.graphic === 'star' && <path d="M100 140 l4.5 9.5 10.3 1.3 -7.6 7 2 10.2 -9.2 -5.1 -9.2 5.1 2 -10.2 -7.6 -7 10.3 -1.3z" fill="#ffd34d" stroke="#f08c2a" strokeWidth="1.4" />}
    {top.collar === 'crew' && <path d="M89 119 Q100 131 111 119" stroke={top.shade} strokeWidth="3.5" fill="none" />}
    {top.collar === 'v' && <path d="M90 119 L100 136 L110 119" stroke={top.shade} strokeWidth="3" fill="none" />}
    {(top.collar === 'shirt' || top.collar === 'polo') && <g fill={top.collar === 'polo' ? top.shade : '#ffffff'} stroke={OUT} strokeWidth="1.6" strokeLinejoin="round">
      <path d="M90 118 L100 130 L87 133 Z" /><path d="M110 118 L100 130 L113 133 Z" /></g>}
    {top.tie && <g fill={top.tie} stroke={OUT} strokeWidth="1.5" strokeLinejoin="round">
      <path d="M96 128 H104 L102.5 134 H97.5 Z" /><path d="M97.5 134 H102.5 L106 164 L100 171 L94 164 Z" />
      <path d="M96 146 L105 142 M95 156 L106 151" stroke="#ffffff66" strokeWidth="2" /></g>}
    {top.buttons && !top.tie && [140, 154, 168].map(y => <circle key={y} cx="100" cy={y} r="1.8" fill={top.shade} stroke={OUT} strokeWidth=".8" />)}
    {top.pocket && <rect x="106" y="138" width="12" height="11" rx="2" fill={top.shade} stroke={OUT} strokeWidth="1.4" />}
    {top.heart && <path d="M100 160 q-9 -7 -9 -13 a5 5 0 0 1 9 -2 a5 5 0 0 1 9 2 q0 6 -9 13z" fill={top.heart} stroke={OUT} strokeWidth="1.2" />}
  </g>
}

type BottomStyle = { kind: 'trousers' | 'shorts' | 'skirt' | 'frill' | 'wide'; color: string; shade: string; plaid?: string; pockets?: boolean; cuffs?: string; rips?: boolean; stitch?: boolean }
const bottoms: Record<string, BottomStyle> = {
  'bottoms/jeans': { kind: 'trousers', color: '#4a68b8', shade: '#3a5398', cuffs: '#6f8ad0' },
  'bottoms/jeans-lavender': { kind: 'trousers', color: '#8f8be0', shade: '#726ec4', cuffs: '#aaa7ee' },
  'bottoms/trousers-navy': { kind: 'trousers', color: '#2f3b63', shade: '#232d4d' },
  'bottoms/cargo-khaki': { kind: 'trousers', color: '#b9a27a', shade: '#9a855f', pockets: true },
  'bottoms/cargo-green': { kind: 'trousers', color: '#6f8f3c', shade: '#57712d', pockets: true },
  'bottoms/pyjama-cream': { kind: 'trousers', color: '#efe7d8', shade: '#d6ccb9' },
  'bottoms/shorts-red': { kind: 'shorts', color: '#e04848', shade: '#b93434' },
  'bottoms/skirt-plaid': { kind: 'skirt', color: '#2e4372', shade: '#22335a', plaid: '#5f8fd0' },
  'bottoms/skirt-frill': { kind: 'frill', color: '#79c6ee', shade: '#5aa9d6' },
  'bottoms/denim-shorts': { kind: 'shorts', color: '#5b86c9', shade: '#466fae', stitch: true },
  'bottoms/denim-skirt': { kind: 'skirt', color: '#5b86c9', shade: '#466fae', stitch: true },
  'bottoms/jeans-black': { kind: 'trousers', color: '#2e2e38', shade: '#1c1c24', cuffs: '#474753', stitch: true },
  'bottoms/jeans-ripped': { kind: 'trousers', color: '#6a94d4', shade: '#527cbc', rips: true, stitch: true },
  'bottoms/jeans-wide': { kind: 'wide', color: '#9cc0ec', shade: '#7fa6d8', stitch: true },
}

function Bottoms({ asset, fallback, clip }: { asset?: string; fallback?: string; clip: string }) {
  const style = bottoms[norm(asset) ?? ''] ?? bottoms[fallback ?? '']
  if (!style) return null
  const props = { fill: style.color, stroke: OUT, strokeWidth: W, strokeLinejoin: 'round' as const }
  if (style.kind === 'skirt') {
    const d = 'M80 176 L120 176 L133 214 Q100 221 67 214 Z'
    return <g><path d={d} {...props} /><clipPath id={clip}><path d={d} /></clipPath>
      {style.plaid && <g clipPath={`url(#${clip})`} stroke={style.plaid} strokeWidth="2.5" opacity=".8">
        {[70, 84, 98, 112, 126].map(x => <path key={x} d={`M${x} 176 L${x + (x - 100) * 0.3} 222`} />)}
        {[188, 202].map(y => <path key={y} d={`M60 ${y} H140`} />)}
      </g>}
      {style.stitch && <path d="M70 210 Q100 216 130 210 M100 178 V214" stroke="#f2c06b" strokeWidth="1.4" strokeDasharray="3 2" fill="none" />}
      {[86, 100, 114].map(x => <path key={x} d={`M${x} 182 L${x + (x - 100) * 0.35} 216`} stroke={style.shade} strokeWidth="1.6" />)}</g>
  }
  if (style.kind === 'frill') return <g>
    <path d="M70 196 L130 196 L136 214 q-6 6 -12 0 q-6 6 -12 0 q-6 6 -12 0 q-6 6 -12 0 q-6 6 -12 0 q-6 6 -12 0 Z" {...props} fill={style.shade} />
    <path d="M80 176 L120 176 L130 200 q-5 5 -10 0 q-5 5 -10 0 q-5 5 -10 0 q-5 5 -10 0 q-5 5 -10 0 q-5 5 -10 0 Z" {...props} />
  </g>
  if (style.kind === 'wide') return <g>
    <path d="M78 177 L122 177 L132 238 L103 238 L100 198 L97 238 L68 238 Z" {...props} />
    <path d="M78 183 H122" stroke={style.shade} strokeWidth="2" />
    <path d="M86 196 L80 236 M114 196 L120 236" stroke="#f2c06b" strokeWidth="1.3" strokeDasharray="3 2" fill="none" />
  </g>
  const end = style.kind === 'shorts' ? 206 : 236
  return <g>
    <path d={`M78 177 L122 177 L${style.kind === 'shorts' ? 124 : 121} ${end} L102 ${end} L100 ${style.kind === 'shorts' ? 194 : 198} L98 ${end} L${style.kind === 'shorts' ? 76 : 79} ${end} Z`} {...props} />
    <path d="M78 183 H122" stroke={style.shade} strokeWidth="2" />
    <path d={`M100 186 L100 ${style.kind === 'shorts' ? 194 : 198}`} stroke={style.shade} strokeWidth="1.6" />
    {style.cuffs && style.kind === 'trousers' && <g fill={style.cuffs} stroke={OUT} strokeWidth="1.4"><rect x="79" y="229" width="19" height="7" /><rect x="102" y="229" width="19" height="7" /></g>}
    {style.pockets && <g fill={style.shade} stroke={OUT} strokeWidth="1.3"><rect x="80" y="202" width="9" height="11" rx="1.5" /><rect x="111" y="202" width="9" height="11" rx="1.5" /></g>}
    {style.stitch && <path d={`M84 186 Q88 190 94 188 M116 186 Q112 190 106 188`} stroke="#f2c06b" strokeWidth="1.3" strokeDasharray="2.5 2" fill="none" />}
    {style.rips && <g stroke="#f4f1ea" strokeWidth="2.4" strokeLinecap="round">{[[84, 204], [88, 210], [113, 218], [109, 224]].map(([x, y]) => <path key={`${x}${y}`} d={`M${x} ${y} h7`} />)}</g>}
  </g>
}

function Shoes({ asset, skin }: { asset?: string; skin: [string, string] }) {
  const key = norm(asset) ?? 'shoes/canvas'
  const feet = [89, 111]
  const blob = (x: number, top: number) => `M${x - 12} 250 L${x - 12} ${top + 6} Q${x - 12} ${top} ${x - 4} ${top} L${x + 4} ${top} Q${x + 12} ${top} ${x + 12} ${top + 6} L${x + 12} 250 Z`
  const sneaker = (x: number, color: string, sole: string, top = 237, stripe?: string) => <g key={x}>
    <path d={`M${x - 13} 250 Q${x - 14} ${top} ${x} ${top} Q${x + 14} ${top} ${x + 13} 250 Z`} fill={color} stroke={OUT} strokeWidth={W} />
    {stripe && <path d={`M${x - 10} 246 Q${x} 240 ${x + 10} 244`} stroke={stripe} strokeWidth="3" fill="none" strokeLinecap="round" />}
    <rect x={x - 13} y="247" width="26" height="5" rx="2.5" fill={sole} stroke={OUT} strokeWidth="1.5" />
    <path d={`M${x - 4} ${top + 4} L${x + 4} ${top + 4} M${x - 4} ${top + 8} L${x + 4} ${top + 8}`} stroke="#ffffffcc" strokeWidth="1.6" />
  </g>
  switch (key) {
    case 'shoes/sneakers-red': return <g>{feet.map(x => sneaker(x, '#e04646', '#ffffff'))}</g>
    case 'shoes/sneakers-white': return <g>{feet.map(x => sneaker(x, '#fbfbfb', '#e6e3dd', 236, '#3f7be0'))}</g>
    case 'shoes/sneakers-neon': return <g>{feet.map(x => <g key={x}>{sneaker(x, '#b8f53a', '#ff4fa3', 234, '#2b2b35')}
      <circle cx={x + 7} cy="240" r="2" fill="#39f3ff" /></g>)}</g>
    case 'shoes/flats-pink': return <g>{feet.map(x => <g key={x}>
      <path d={`M${x - 12} 250 Q${x - 12} 241 ${x} 241 Q${x + 12} 241 ${x + 12} 250 Z`} fill="#ff9cc8" stroke={OUT} strokeWidth={W} />
      <path d={`M${x - 4} 242 l-4 -3 v6z M${x - 4} 242 l4 -3 v6z`} fill="#e8578f" stroke={OUT} strokeWidth="1" /></g>)}</g>
    case 'shoes/ankle-black': return <g>{feet.map(x => <g key={x}><path d={blob(x, 226)} fill="#2a2426" stroke={OUT} strokeWidth={W} />
      <rect x={x - 13} y="246" width="26" height="6" rx="2" fill="#5a4a44" stroke={OUT} strokeWidth="1.4" />
      <path d={`M${x + 6} 230 V244`} stroke="#c9ced6" strokeWidth="1.6" /></g>)}</g>
    case 'shoes/school-black': return <g>{feet.map(x => <g key={x}>
      <path d={`M${x - 13} 250 Q${x - 14} 238 ${x} 238 Q${x + 14} 238 ${x + 13} 250 Z`} fill="#26211f" stroke={OUT} strokeWidth={W} />
      <path d={`M${x - 6} 242 Q${x} 240 ${x + 5} 242`} stroke="#ffffff88" strokeWidth="1.8" fill="none" /></g>)}</g>
    case 'shoes/hightops-purple': return <g>{feet.map(x => <g key={x}>
      <path d={blob(x, 226)} fill="#8e5cd6" stroke={OUT} strokeWidth={W} />
      <rect x={x - 13} y="246" width="26" height="6" rx="3" fill="#ffffff" stroke={OUT} strokeWidth="1.5" />
      {[231, 236, 241].map(y => <path key={y} d={`M${x - 4} ${y} L${x + 4} ${y}`} stroke="#e8ddfa" strokeWidth="1.8" />)}
      <circle cx={x + 8} cy="233" r="2.5" fill="#fff" /></g>)}</g>
    case 'shoes/boots': return <g>{feet.map(x => <g key={x}><path d={blob(x, 222)} fill="#6a4529" stroke={OUT} strokeWidth={W} />
      <rect x={x - 12} y="246" width="24" height="5" fill="#3b2617" /></g>)}</g>
    case 'shoes/sandals': return <g>{feet.map(x => <g key={x}>
      <ellipse cx={x} cy="246" rx="11" ry="5" fill={skin[0]} stroke={OUT} strokeWidth="1.8" />
      <rect x={x - 13} y="248" width="26" height="4" rx="2" fill="#8d5f36" stroke={OUT} strokeWidth="1.4" />
      <path d={`M${x - 10} 245 L${x + 10} 245`} stroke="#8d5f36" strokeWidth="3" /></g>)}</g>
    default: return <g>{feet.map(x => sneaker(x, '#ece6da', '#c9c1b3'))}</g>
  }
}

function Outerwear({ asset, base }: { asset?: string; base: Base }) {
  const key = norm(asset)
  if (!key) return null
  const look = ({
    'outerwear/denim': ['#4f74a6', '#3b5c88'], 'outerwear/hoodie-grey': ['#8e95a1', '#727985'],
    'outerwear/lab-coat': ['#fbfbfb', '#dedede'], 'outerwear/bomber-yellow': ['#f2c94c', '#d3a92d'],
  } as Record<string, [string, string]>)[key] ?? ['#777', '#555']
  const r = rig(base)
  const s = r.s + 4
  const bottom = key === 'outerwear/lab-coat' ? 224 : 190
  const props = { fill: look[0], stroke: OUT, strokeWidth: W, strokeLinejoin: 'round' as const }
  const sleeve = (from: Point, to: Point) => <g strokeLinecap="round"><path d={line(from, lerp(from, to, 0.9))} stroke={OUT} strokeWidth="21" />
    <path d={line(from, lerp(from, to, 0.9))} stroke={look[0]} strokeWidth="16.5" />
    {key === 'outerwear/bomber-yellow' && <path d={line(lerp(from, to, 0.82), lerp(from, to, 0.9))} stroke="#7a4b26" strokeWidth="16.5" />}</g>
  return <g>
    {sleeve(r.shoulderL, r.handL)}{sleeve(r.shoulderR, r.handR)}
    <path d={`M${100 - s} 128 Q${100 - s} 118 ${100 - s + 10} 118 L95 118 L93 ${bottom} L${100 - s + 4} ${bottom} Z`} {...props} />
    <path d={`M${100 + s} 128 Q${100 + s} 118 ${100 + s - 10} 118 L105 118 L107 ${bottom} L${100 + s - 4} ${bottom} Z`} {...props} />
    {key === 'outerwear/bomber-yellow' && <g fill="#7a4b26" stroke={OUT} strokeWidth="1.5">
      <rect x={100 - s + 3} y={bottom - 7} width={100 - (100 - s + 3) - 7} height="7" /><rect x="107" y={bottom - 7} width={100 + s - 3 - 107} height="7" />
      <path d="M88 116 L95 118 L94 130 Z" /><path d="M112 116 L105 118 L106 130 Z" /></g>}
    {(key === 'outerwear/denim' || key === 'outerwear/lab-coat') && <g fill={look[1]} stroke={OUT} strokeWidth="1.5">
      <path d="M95 118 L86 120 L94 140 Z" /><path d="M105 118 L114 120 L106 140 Z" /></g>}
    {key === 'outerwear/lab-coat' && <rect x={100 - s + 6} y="176" width="13" height="10" rx="2" fill={look[1]} stroke={OUT} strokeWidth="1.3" />}
    {key === 'outerwear/denim' && [138, 156, 174].map(y => <circle key={y} cx="98" cy={y} r="1.6" fill="#d9c27a" />)}
  </g>
}

function HoodBack({ asset }: { asset?: string }) {
  if (norm(asset) !== 'outerwear/hoodie-grey') return null
  return <path d="M66 126 Q60 104 78 100 L122 100 Q140 104 134 126 Z" fill="#7e8591" stroke={OUT} strokeWidth={W} />
}

/* ---------- headwear and accessories ---------- */

function Cap({ crown, brim, badge, flat = false, back = false }: { crown: string; brim: string; badge?: ReactNode; flat?: boolean; back?: boolean }) {
  return <g stroke={OUT} strokeWidth={W} strokeLinejoin="round">
    {back && <path d="M134 36 Q166 28 174 40 Q160 48 140 48 Z" fill={brim} />}
    <path d="M54 62 Q55 20 100 18 Q145 20 146 62 Q100 54 54 62 Z" fill={crown} />
    <path d="M78 24 Q88 40 86 58 M122 24 Q112 40 114 58" stroke="#00000022" strokeWidth="2" fill="none" />
    {!back && (flat ? <path d="M56 59 Q100 55 144 59 Q162 62 150 68 Q100 63 50 68 Q40 63 56 59 Z" fill={brim} />
      : <path d="M56 60 Q100 50 144 60 Q160 66 148 72 Q100 62 52 72 Q44 66 56 60 Z" fill={brim} />)}
    {back && <path d="M88 60 Q100 50 112 60" fill="#00000033" strokeWidth="1.6" />}
    <circle cx="100" cy="19" r="3.5" fill={brim} />
    {badge}
  </g>
}

function Headwear({ asset }: { asset?: string }) {
  switch (norm(asset)) {
    case 'headwear/snapback-black': return <Cap crown="#2b2b35" brim="#17171d" flat badge={<text x="100" y="46" textAnchor="middle" fontSize="15" fontWeight="800" fill="#ffd34d" stroke="none" fontFamily="sans-serif">π</text>} />
    case 'headwear/backwards-red': return <Cap crown="#e04646" brim="#b53434" back />
    case 'headwear/cap-pink': return <Cap crown="#ff8fc8" brim="#e8609f" badge={<path d="M100 46 q-8 -6 -8 -11 a4 4 0 0 1 8 -2 a4 4 0 0 1 8 2 q0 5 -8 11z" fill="#fff" strokeWidth="1.2" />} />
    case 'headwear/snapback-gold': return <Cap crown="#f5c542" brim="#d9a42a" flat badge={<>
      <path d="M100 28 l3 6.5 7 .8 -5.2 4.6 1.5 7 -6.3 -3.6 -6.3 3.6 1.5 -7 -5.2 -4.6 7 -.8z" fill="#fff" strokeWidth="1.2" />
      <path d="M64 50 Q72 30 90 24" stroke="#fff8" strokeWidth="3" fill="none" /></>} />
    case 'headwear/bucket-yellow': return <g stroke={OUT} strokeWidth={W} strokeLinejoin="round">
      <path d="M62 58 Q62 20 100 20 Q138 20 138 58 Z" fill="#f7cf3d" />
      <path d="M44 66 Q100 46 156 66 L162 76 Q100 60 38 76 Z" fill="#e8b92a" />
      <path d="M64 50 H136" stroke="#c99a1f" strokeWidth="2" strokeDasharray="3 2" /></g>
    case 'headwear/cap-blue': return <g stroke={OUT} strokeWidth={W} strokeLinejoin="round">
      <path d="M54 62 Q55 20 100 18 Q145 20 146 62 Q100 54 54 62 Z" fill="#3d7be0" />
      <path d="M56 60 Q100 50 144 60 Q160 66 148 72 Q100 62 52 72 Q44 66 56 60 Z" fill="#2b5fb5" />
      <path d="M100 30 l3 6.5 7 .8 -5.2 4.6 1.5 7 -6.3 -3.6 -6.3 3.6 1.5 -7 -5.2 -4.6 7 -.8z" fill="#ffd34d" strokeWidth="1.2" />
      <circle cx="100" cy="19" r="3.5" fill="#2b5fb5" /></g>
    case 'headwear/beanie-red': return <g stroke={OUT} strokeWidth={W}>
      <path d="M52 64 Q52 18 100 18 Q148 18 148 64 Z" fill="#d84a4a" />
      <path d="M50 54 Q100 46 150 54 L150 68 Q100 60 50 68 Z" fill="#b53636" />
      {[64, 80, 96, 112, 128].map(x => <path key={x} d={`M${x} 52 L${x} 64`} stroke="#8f2828" strokeWidth="1.5" />)}
      <circle cx="100" cy="16" r="9" fill="#f6efe6" /></g>
    case 'headwear/bow-pink': return <g>
      <path d="M56 70 Q58 22 100 22 Q142 22 144 70" stroke={OUT} strokeWidth="8" fill="none" strokeLinecap="round" />
      <path d="M56 70 Q58 22 100 22 Q142 22 144 70" stroke="#ec6aa6" strokeWidth="5" fill="none" strokeLinecap="round" />
      <g fill="#ec6aa6" stroke={OUT} strokeWidth="1.8" strokeLinejoin="round">
        <path d="M128 32 L112 20 L114 42 Z" /><path d="M128 32 L144 20 L142 42 Z" /><circle cx="128" cy="31" r="4.5" fill="#d54d8d" /></g></g>
    case 'headwear/crown-gold': return <g stroke={OUT} strokeWidth={W} strokeLinejoin="round">
      <path d="M70 46 L72 16 L86 32 L100 12 L114 32 L128 16 L130 46 Z" fill="#f5c542" />
      <rect x="70" y="40" width="60" height="8" fill="#e0a92a" />
      <circle cx="100" cy="30" r="4" fill="#e8457c" strokeWidth="1.2" /><circle cx="84" cy="38" r="3" fill="#3cb3e6" strokeWidth="1.2" /><circle cx="116" cy="38" r="3" fill="#3cb371" strokeWidth="1.2" /></g>
    case 'headwear/hat-explorer': case 'accessories/hat-explorer': return <g fill="#b48a52" stroke={OUT} strokeWidth={W}>
      <ellipse cx="100" cy="46" rx="58" ry="11" /><path d="M68 46 Q68 14 100 14 Q132 14 132 46 Z" /><rect x="68" y="36" width="64" height="7" fill="#7a5a32" /></g>
    default: return null
  }
}

function Backpack({ asset, base }: { asset?: string; base: Base }) {
  if (norm(asset) !== 'accessories/backpack-blue') return null
  const s = rig(base).s
  return <rect x={100 - s - 8} y="124" width={2 * s + 16} height="62" rx="12" fill="#2f6fbf" stroke={OUT} strokeWidth={W} />
}

function ChestAccessory({ asset, base }: { asset?: string; base: Base }) {
  const key = norm(asset)
  const s = rig(base).s
  if (key === 'accessories/badge-star') return <path d="M114 134 l4 8 9 1 -7 6 2 9 -8 -5 -8 5 2 -9 -7 -6 9 -1z" fill="#f2c14e" stroke="#a87a1a" strokeWidth="1.3" />
  if (key === 'accessories/backpack-blue') return <g fill="#2f6fbf" stroke={OUT} strokeWidth="1.6">
    <path d={`M${100 - s + 4} 122 L${100 - s + 12} 122 L${100 - s + 14} 176 L${100 - s + 6} 176 Z`} />
    <path d={`M${100 + s - 4} 122 L${100 + s - 12} 122 L${100 + s - 14} 176 L${100 + s - 6} 176 Z`} /></g>
  return null
}

const heartLens = (x: number) => `M${x} 92 q-12 -8 -12 -15 a6 6 0 0 1 12 -3 a6 6 0 0 1 12 3 q0 7 -12 15z`
const starLens = (x: number) => `M${x} 69 l3.6 7.4 8.2 1.2 -6 5.8 1.4 8.1 -7.2 -3.8 -7.2 3.8 1.4 -8.1 -6 -5.8 8.2 -1.2z`

function Eyewear({ asset }: { asset?: string }) {
  switch (norm(asset)?.replace(/^accessories\//, 'eyewear/')) {
    case 'eyewear/glasses-round': return <FaceAccessory asset="accessories/glasses-round" />
    case 'eyewear/sunglasses': return <FaceAccessory asset="accessories/sunglasses" />
    case 'eyewear/aviator': return <g stroke="#c9a23a" strokeWidth="2">
      {[84, 116].map(x => <path key={x} d={`M${x - 13} 75 H${x + 13} Q${x + 13} 92 ${x} 93 Q${x - 13} 92 ${x - 13} 78 Z`} fill="#5b4636" fillOpacity=".9" />)}
      <path d="M97 76 Q100 73 103 76 M71 76 L58 74 M129 76 L142 74" fill="none" />
      <path d="M76 79 L82 79 M108 79 L114 79" stroke="#ffffff99" strokeWidth="2" /></g>
    case 'eyewear/sport': return <g stroke={OUT} strokeWidth="1.8" strokeLinejoin="round">
      <path d="M64 74 Q100 66 136 74 L133 86 Q118 93 102 86 L98 86 Q82 93 67 86 Z" fill="#2f7fe0" />
      <path d="M72 77 Q86 73 96 75" stroke="#bfe3ff" strokeWidth="2.4" fill="none" /><path d="M64 76 L56 74 M136 76 L144 74" /></g>
    case 'eyewear/heart': return <g stroke={OUT} strokeWidth="1.8">
      {[84, 116].map(x => <path key={x} d={heartLens(x)} fill="#ff5c9a" fillOpacity=".92" />)}
      <path d="M96 77 Q100 74 104 77 M72 76 L58 74 M128 76 L142 74" fill="none" />
      <path d="M78 76 l4 -2" stroke="#fff" strokeWidth="2" /></g>
    case 'eyewear/star': return <g stroke="#b88a12" strokeWidth="1.8">
      {[84, 116].map(x => <path key={x} d={starLens(x)} fill="#ffd34d" />)}
      <path d="M93 78 Q100 74 107 78 M75 77 L58 74 M125 77 L142 74" fill="none" stroke={OUT} /></g>
    case 'eyewear/visor': return <g strokeLinejoin="round">
      <path d="M60 72 Q100 62 140 72 L138 90 Q100 84 62 90 Z" fill="#39f3ff" fillOpacity=".7" stroke="#ff3fd0" strokeWidth="2.6" />
      <path d="M68 76 Q100 68 132 76" stroke="#ffffffcc" strokeWidth="2" fill="none" /><path d="M60 76 L54 74 M140 76 L146 74" stroke={OUT} strokeWidth="2" /></g>
    default: return null
  }
}

function Neckwear({ asset }: { asset?: string }) {
  const at = (t: number): Point => [(1 - t) ** 2 * 87 + 2 * (1 - t) * t * 100 + t * t * 113, (1 - t) ** 2 * 121 + 2 * (1 - t) * t * 141 + t * t * 121]
  const chain = (color: string, width = 1.6, dash?: string) => <path d="M87 121 Q100 141 113 121" stroke={color} strokeWidth={width} strokeDasharray={dash} fill="none" />
  switch (norm(asset)) {
    case 'neckwear/heart': return <g>{chain('#e2b33c')}<path d="M100 141 q-6 -4.5 -6 -8.5 a3 3 0 0 1 6 -1.5 a3 3 0 0 1 6 1.5 q0 4 -6 8.5z" fill="#ff3d6e" stroke={OUT} strokeWidth="1" /></g>
    case 'neckwear/chain-silver': return <g>{chain('#7b818c', 4.4)}{chain('#d8dde5', 3, '3 1.6')}</g>
    case 'neckwear/bowtie-red': return <g fill="#d62839" stroke={OUT} strokeWidth="1.5" strokeLinejoin="round">
      <path d="M100 125 L88 119 L88 132 Z" /><path d="M100 125 L112 119 L112 132 Z" /><rect x="96.5" y="121.5" width="7" height="7" rx="2" fill="#b31f2e" /></g>
    case 'neckwear/pearl': return <g fill="#fbf7f0" stroke="#c9bfae" strokeWidth=".8">{Array.from({ length: 11 }, (_, i) => at(i / 10)).map(([x, y]) => <circle key={x} cx={x} cy={y} r="2.4" />)}</g>
    case 'neckwear/diamond': return <g>{chain('#d8dde5', 1.8)}
      <path d="M100 133 L106 138 L100 147 L94 138 Z" fill="#9fe6ff" stroke="#4aa3df" strokeWidth="1.2" /><path d="M94 138 H106 M100 133 V147" stroke="#ffffffaa" strokeWidth=".8" />
      <path d="M109 133 l.8 1.8 1.8 .8 -1.8 .8 -.8 1.8 -.8 -1.8 -1.8 -.8 1.8 -.8z" fill="#fff" /></g>
    default: return null
  }
}

/** Watches and bracelets sit on the left forearm, just above the hand, rotated to follow the arm. */
function Wrist({ asset, base }: { asset?: string; base: Base }) {
  const key = norm(asset)
  if (!key?.startsWith('wrist/')) return null
  const r = rig(base)
  const [x, y] = lerp(r.shoulderL, r.handL, 0.8)
  const angle = Math.atan2(r.handL[1] - r.shoulderL[1], r.handL[0] - r.shoulderL[0]) * 180 / Math.PI - 90
  const band = ({ 'wrist/sport-black': '#26262e', 'wrist/smart-blue': '#3f7be0', 'wrist/gold': '#e0a92a' } as Record<string, string>)[key]
  return <g transform={`translate(${x} ${y}) rotate(${angle})`} stroke={OUT} strokeWidth="1.3">
    {key === 'wrist/beads' ? ['#ff5c9a', '#ffd34d', '#39c0ff', '#7ee07a', '#b58cff'].map((c, i) => <circle key={c} cx={-8 + i * 4} cy="0" r="2.6" fill={c} />)
      : <><rect x="-9" y="-3.5" width="18" height="7" rx="2.5" fill={band} />
        {key === 'wrist/smart-blue' ? <><rect x="-5.5" y="-5.5" width="11" height="11" rx="3" fill="#1b1f2a" /><rect x="-3.5" y="-3.5" width="7" height="7" rx="1.5" fill="#39c0ff" stroke="none" /></>
          : <><circle r="5.5" fill={key === 'wrist/gold' ? '#fffaf0' : '#1b1f2a'} />
            <path d={key === 'wrist/gold' ? 'M0 0 V-3.5 M0 0 H2.8' : 'M-3 0 H3'} stroke={key === 'wrist/gold' ? OUT : '#7ee07a'} strokeWidth="1.2" /></>}</>}
  </g>
}

function FaceAccessory({ asset }: { asset?: string }) {
  switch (norm(asset)) {
    case 'accessories/headset-gaming': return <g stroke={OUT} strokeWidth={W}>
      <path d="M52 86 Q50 20 100 20 Q150 20 148 86" stroke={OUT} strokeWidth="10" fill="none" />
      <path d="M52 86 Q50 20 100 20 Q150 20 148 86" stroke="#2b2b35" strokeWidth="6.5" fill="none" />
      <rect x="42" y="72" width="18" height="27" rx="8" fill="#2b2b35" /><rect x="140" y="72" width="18" height="27" rx="8" fill="#2b2b35" />
      <rect x="46" y="78" width="10" height="15" rx="5" fill="#39f3ff" stroke="none" opacity=".9" /><rect x="144" y="78" width="10" height="15" rx="5" fill="#ff3fd0" stroke="none" opacity=".9" />
      <path d="M52 96 Q56 112 82 110" stroke={OUT} strokeWidth="4.5" fill="none" strokeLinecap="round" />
      <path d="M52 96 Q56 112 82 110" stroke="#2b2b35" strokeWidth="2.5" fill="none" strokeLinecap="round" />
      <circle cx="84" cy="110" r="3.6" fill="#39f3ff" strokeWidth="1.4" /></g>
    case 'accessories/headset-cat': return <g stroke={OUT} strokeWidth={W} strokeLinejoin="round">
      <path d="M66 36 L64 10 L86 26 Z M134 36 L136 10 L114 26 Z" fill="#ff8fc8" />
      <path d="M68 30 L67 17 L79 26 Z M132 30 L133 17 L121 26 Z" fill="#fff0f7" strokeWidth="1" />
      <path d="M52 86 Q50 22 100 22 Q150 22 148 86" stroke={OUT} strokeWidth="9" fill="none" />
      <path d="M52 86 Q50 22 100 22 Q150 22 148 86" stroke="#ff8fc8" strokeWidth="5.5" fill="none" />
      <rect x="43" y="73" width="17" height="25" rx="8" fill="#ff8fc8" /><rect x="140" y="73" width="17" height="25" rx="8" fill="#ff8fc8" />
      <circle cx="51.5" cy="85.5" r="4" fill="#fff6c4" stroke="none" /><circle cx="148.5" cy="85.5" r="4" fill="#fff6c4" stroke="none" /></g>
    case 'accessories/glasses-round': return <g fill="#ffffff22" stroke="#2b2b2b" strokeWidth="2.6"><circle cx="84" cy="81" r="11" /><circle cx="116" cy="81" r="11" /><path d="M95 80 Q100 77 105 80 M73 79 L58 77 M127 79 L142 77" fill="none" /></g>
    case 'accessories/sunglasses': return <g stroke={OUT} strokeWidth="1.8"><path d="M71 74 H97 V84 Q97 92 84 92 Q71 92 71 84 Z" fill="#1d1a1f" />
      <path d="M103 74 H129 V84 Q129 92 116 92 Q103 92 103 84 Z" fill="#1d1a1f" /><path d="M97 77 H103 M71 76 L58 74 M129 76 L142 74" />
      <path d="M76 78 L82 78" stroke="#ffffff88" /></g>
    case 'accessories/headphones-green': return <g stroke={OUT} strokeWidth={W}>
      <path d="M52 86 Q50 22 100 22 Q150 22 148 86" stroke={OUT} strokeWidth="9" fill="none" />
      <path d="M52 86 Q50 22 100 22 Q150 22 148 86" stroke="#3cb371" strokeWidth="5.5" fill="none" />
      <rect x="44" y="74" width="16" height="24" rx="7" fill="#3cb371" /><rect x="140" y="74" width="16" height="24" rx="7" fill="#3cb371" /></g>
    default: return null
  }
}

function HandAccessory({ asset, base }: { asset?: string; base: Base }) {
  if (norm(asset) !== 'accessories/book-maths') return null
  const [x, y] = rig(base).handL
  return <g transform={`rotate(-12 ${x} ${y})`}>
    <rect x={x - 13} y={y - 26} width="26" height="32" rx="2" fill="#4aa3df" stroke={OUT} strokeWidth={W} />
    <rect x={x - 13} y={y - 26} width="5" height="32" fill="#2f7fb8" stroke={OUT} strokeWidth="1.2" />
    <text x={x + 2} y={y - 12} textAnchor="middle" fontSize="7" fontWeight="700" fill="#fff" fontFamily="sans-serif">+ −</text>
    <text x={x + 2} y={y - 3} textAnchor="middle" fontSize="7" fontWeight="700" fill="#fff" fontFamily="sans-serif">× ÷</text>
  </g>
}

/* ---------- pets: drawn sitting beside the character's right foot (local 0–50 × 0–56 box) ---------- */

type DogLook = { fur: string; belly: string; ear: string; spots?: string; earsUp?: boolean; bandana?: string }
const dogs: Record<string, DogLook> = {
  'pet/dog-brown': { fur: '#b07a45', belly: '#f3dcc0', ear: '#7a4f2a' },
  'pet/dog-dalmatian': { fur: '#fbfbf7', belly: '#ffffff', ear: '#2b2b35', spots: '#2b2b35' },
  'pet/dog-corgi': { fur: '#eb9f4b', belly: '#fffaf2', ear: '#eb9f4b', earsUp: true, bandana: '#e04646' },
}
type CatLook = { fur: string; belly: string; stripes?: string; bow?: string; eye: string }
const cats: Record<string, CatLook> = {
  'pet/cat-ginger': { fur: '#f2a24b', belly: '#fff1dc', stripes: '#d07a26', eye: '#5fbf5a' },
  'pet/cat-black': { fur: '#2e2a33', belly: '#4a4452', eye: '#f5c542' },
  'pet/cat-white': { fur: '#fbfaf7', belly: '#ffffff', bow: '#ff5c9a', eye: '#4aa3df' },
}

function Pet({ asset }: { asset?: string }) {
  const key = norm(asset)
  const dog = dogs[key ?? '']
  const cat = cats[key ?? '']
  if (!dog && !cat) return null
  const o = { stroke: OUT, strokeWidth: 1.8, strokeLinejoin: 'round' as const }
  const eyes = (color = '#1b1210') => <g>{[19, 31].map(x => <g key={x}><circle cx={x} cy="18" r="2.6" fill={color} /><circle cx={x + .9} cy="17" r=".9" fill="#fff" /></g>)}</g>
  return <g transform="translate(146 196)">
    <ellipse cx="25" cy="56" rx="20" ry="3.5" fill="#0000001f" />
    {dog && <g>
      <path d="M38 46 Q52 38 46 26" stroke={OUT} strokeWidth="7" fill="none" strokeLinecap="round" />
      <path d="M38 46 Q52 38 46 26" stroke={dog.fur} strokeWidth="4" fill="none" strokeLinecap="round" />
      <ellipse cx="25" cy="42" rx="15" ry="13" fill={dog.fur} {...o} />
      <ellipse cx="25" cy="45" rx="8" ry="9" fill={dog.belly} />
      <rect x="15" y="44" width="7" height="12" rx="3.5" fill={dog.fur} {...o} /><rect x="28" y="44" width="7" height="12" rx="3.5" fill={dog.fur} {...o} />
      {dog.spots && [[14, 36], [34, 40], [30, 50]].map(([x, y]) => <circle key={x} cx={x} cy={y} r="2.6" fill={dog.spots} />)}
      {dog.earsUp ? <><path d="M13 14 L12 0 L22 8 Z" fill={dog.ear} {...o} /><path d="M37 14 L38 0 L28 8 Z" fill={dog.ear} {...o} /></>
        : <><ellipse cx="12" cy="18" rx="5" ry="9" fill={dog.ear} {...o} transform="rotate(18 12 18)" /><ellipse cx="38" cy="18" rx="5" ry="9" fill={dog.ear} {...o} transform="rotate(-18 38 18)" /></>}
      <circle cx="25" cy="19" r="13" fill={dog.fur} {...o} />
      {dog.spots && <circle cx="31" cy="12" r="3" fill={dog.spots} />}
      {dog.earsUp && <path d="M25 8 Q21 18 18 26 L32 26 Q29 18 25 8 Z" fill={dog.belly} />}
      <ellipse cx="25" cy="25" rx="7.5" ry="5.5" fill={dog.belly} {...o} strokeWidth={1.2} />
      {eyes()}
      <ellipse cx="25" cy="22.5" rx="3" ry="2.2" fill="#1b1210" />
      <path d="M22 27 Q25 30 28 27" stroke={OUT} strokeWidth="1.3" fill="none" strokeLinecap="round" />
      <path d="M24 29 Q25 33 27 29" fill="#ff7a8a" />
      {dog.bandana && <path d="M14 30 Q25 35 36 30 L25 41 Z" fill={dog.bandana} {...o} strokeWidth={1.4} />}
    </g>}
    {cat && <g>
      <path d="M38 50 Q54 44 48 26 Q46 20 50 16" stroke={OUT} strokeWidth="7" fill="none" strokeLinecap="round" />
      <path d="M38 50 Q54 44 48 26 Q46 20 50 16" stroke={cat.fur} strokeWidth="4" fill="none" strokeLinecap="round" />
      <path d="M11 54 Q9 32 25 30 Q41 32 39 54 Z" fill={cat.fur} {...o} />
      <ellipse cx="25" cy="46" rx="7" ry="8" fill={cat.belly} />
      {cat.stripes && <path d="M12 42 h5 M12 48 h5 M33 42 h5 M33 48 h5" stroke={cat.stripes} strokeWidth="2" strokeLinecap="round" />}
      <path d="M13 14 L12 1 L23 9 Z" fill={cat.fur} {...o} /><path d="M37 14 L38 1 L27 9 Z" fill={cat.fur} {...o} />
      <path d="M15 11 L14.5 5 L19 9 Z M35 11 L35.5 5 L31 9 Z" fill="#ffb3c7" />
      <ellipse cx="25" cy="20" rx="14" ry="12" fill={cat.fur} {...o} />
      {cat.stripes && <path d="M21 10 l1 4 M25 9 v4 M29 10 l-1 4" stroke={cat.stripes} strokeWidth="1.8" strokeLinecap="round" />}
      {[19, 31].map(x => <g key={x}><ellipse cx={x} cy="19" rx="2.6" ry="3.2" fill={cat.eye} /><ellipse cx={x} cy="19" rx="1" ry="2.6" fill="#1b1210" /><circle cx={x + 1} cy="17.6" r=".8" fill="#fff" /></g>)}
      <path d="M23.5 23.5 H26.5 L25 25.5 Z" fill="#ff8fa8" />
      <path d="M25 25.5 Q23 28 21 26.5 M25 25.5 Q27 28 29 26.5" stroke={OUT} strokeWidth="1.1" fill="none" strokeLinecap="round" />
      <path d="M8 22 L17 24 M8 27 L17 26 M42 22 L33 24 M42 27 L33 26" stroke={cat.fur === '#2e2a33' ? '#cfc8d8' : '#8a7a70'} strokeWidth=".9" />
      {cat.bow && <g fill={cat.bow} stroke={OUT} strokeWidth="1.1"><path d="M33 8 L27 4 L28 12 Z" /><path d="M33 8 L39 4 L38 12 Z" /><circle cx="33" cy="8" r="2" /></g>}
    </g>}
  </g>
}

/** Crop windows for wardrobe tiles, so each tile shows the part of the character that item changes. */
const focusBoxes: Record<string, string> = {
  skin: '40 18 120 120', hair: '36 4 128 128', face: '46 32 108 108', headwear: '36 0 128 112',
  clothing: '38 100 124 128', outerwear: '34 100 132 132', bottoms: '50 166 100 90', shoes: '66 216 68 42',
  accessories: '22 8 156 200', background: '0 0 200 260',
  makeup: '72 78 56 40', eyewear: '48 52 104 60', neckwear: '70 108 60 46', wrist: '38 154 50 46', pet: '138 190 62 68',
}

export function Avatar({ base, equipped, size = 160, label, focus, bare = false }: { base: Base | null; equipped: EquippedMap; size?: number; label: string; focus?: string; bare?: boolean }) {
  const id = useId().replace(/:/g, '')
  const asset = (category: string) => equipped[category]?.assetKey
  const body: Base = base ?? 'female'
  const skin = skins[norm(asset('skin'))?.split('/')[1] ?? ''] ?? skins.tan
  const top = norm(asset('clothing'))
  const accessory = asset('accessories')
  // Older rows kept glasses in the accessories slot; still draw them as eyewear if nothing newer is worn there.
  const eyewear = asset('eyewear') ?? (/glasses|sunglasses/.test(accessory ?? '') ? accessory : undefined)
  const layers: ReactNode = <>
    {!bare && (!focus || focus === 'background') && <Background asset={norm(asset('background'))} />}
    <HairBack asset={asset('hair')} />
    <Backpack asset={accessory} base={body} />
    <HoodBack asset={asset('outerwear')} />
    <Body base={body} skin={skin} />
    <Bottoms asset={asset('bottoms')} fallback={tops[top ?? '']?.bottom} clip={`${id}b`} />
    <Shoes asset={asset('shoes')} skin={skin} />
    <Top asset={asset('clothing')} base={body} clip={`${id}t`} />
    <Outerwear asset={asset('outerwear')} base={body} />
    <Neckwear asset={asset('neckwear')} />
    <ChestAccessory asset={accessory} base={body} />
    <HandAccessory asset={accessory} base={body} />
    <Hands base={body} skin={skin} />
    <Wrist asset={asset('wrist')} base={body} />
    <Head skin={skin} />
    <Face asset={asset('face')} base={body} skin={skin} makeup={asset('makeup')} />
    {/* Tall styles tuck under a hat (same colour, short cut) so nothing pokes through the crown. */}
    <HairFront asset={asset('headwear') ? norm(asset('hair'))?.replace(/^hair\/(quiff|spiky)-/, 'hair/fade-') : asset('hair')} />
    <Eyewear asset={eyewear} />
    {!/glasses|sunglasses/.test(accessory ?? '') && <FaceAccessory asset={accessory} />}
    <Headwear asset={asset('headwear') ?? (norm(accessory) === 'accessories/hat-explorer' ? accessory : undefined)} />
    <Pet asset={asset('pet')} />
  </>
  const box = focus ? focusBoxes[focus] ?? '0 0 200 260' : '0 0 200 260'
  const [, , bw, bh] = box.split(' ').map(Number)
  return <svg className="avatar-art" viewBox={box} width={size} height={size * (bh / bw)} role="img" aria-label={label || undefined} aria-hidden={label ? undefined : true}>
    {layers}
  </svg>
}
