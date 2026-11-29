import type { ReactNode } from 'react'

/**
 * Layered character renderer (report §6). Every layer shares one 200×260 frame and anchor points
 * (head centre 100,72; shoulders y=118; waist y=178; feet y=246), so any item combines with any other.
 * These vector parts are placeholders keyed by `asset_key`; production sprite atlases can replace a layer
 * without changing the data model or the layer order below.
 */
export type Base = 'female' | 'male'
export type EquippedMap = Partial<Record<string, { assetKey: string } | undefined>>

const SKIN = '#b9805a'
const SKIN_SHADE = '#a06c4a'

const hairColors: Record<string, string> = { black: '#1d1a1f', brown: '#5b3a24', auburn: '#7a3b22' }
function hairColor(key: string) {
  return hairColors[key.split('-').pop() ?? 'black'] ?? hairColors.black
}

function Background({ asset }: { asset?: string }) {
  if (asset === 'background/forest') return <g>
    <rect width="200" height="260" rx="18" fill="#dff3d2" />
    <circle cx="30" cy="70" r="26" fill="#9fd48a" /><circle cx="172" cy="56" r="30" fill="#8ccb78" />
    <rect x="27" y="90" width="6" height="40" fill="#8a6a3b" /><rect x="169" y="80" width="6" height="46" fill="#8a6a3b" />
    <rect y="210" width="200" height="50" fill="#b9e3a4" />
  </g>
  if (asset === 'background/ocean') return <g>
    <rect width="200" height="260" rx="18" fill="#d6effa" />
    <path d="M0 200 Q25 188 50 200 T100 200 T150 200 T200 200 V260 H0Z" fill="#7cc6e6" />
    <circle cx="160" cy="48" r="20" fill="#ffe08a" />
  </g>
  if (asset === 'background/city') return <g>
    <rect width="200" height="260" rx="18" fill="#e3e8f2" />
    {[[8, 120, 30], [44, 90, 28], [150, 100, 40], [120, 140, 26]].map(([x, y, w]) => <rect key={x} x={x} y={y} width={w} height={260 - y} fill="#b8c3d8" />)}
  </g>
  return <rect width="200" height="260" rx="18" fill="var(--soft-blue, #edf2ff)" />
}

function HairBack({ asset }: { asset?: string }) {
  if (!asset) return null
  const color = hairColor(asset)
  if (asset.startsWith('hair/long')) return <path d="M58 70 Q56 150 70 168 L130 168 Q144 150 142 70 Z" fill={color} />
  if (asset.startsWith('hair/braids')) return <g fill={color}>
    <rect x="60" y="80" width="12" height="80" rx="6" /><rect x="128" y="80" width="12" height="80" rx="6" />
  </g>
  return null
}

function Body({ base }: { base: Base }) {
  const shoulder = base === 'male' ? 42 : 36
  return <g>
    <rect x={100 - 20} y="178" width="17" height="66" rx="7" fill={SKIN} />
    <rect x={100 + 3} y="178" width="17" height="66" rx="7" fill={SKIN} />
    <rect x={100 - shoulder - 10} y="120" width="14" height="62" rx="7" fill={SKIN} />
    <rect x={100 + shoulder - 4} y="120" width="14" height="62" rx="7" fill={SKIN} />
    <path d={`M${100 - shoulder} 118 Q100 110 ${100 + shoulder} 118 L${100 + 26} 182 L${100 - 26} 182 Z`} fill={SKIN} />
    <rect x="91" y="100" width="18" height="22" fill={SKIN_SHADE} />
    <circle cx="62" cy="74" r="7" fill={SKIN} /><circle cx="138" cy="74" r="7" fill={SKIN} />
    <circle cx="100" cy="72" r="38" fill={SKIN} />
  </g>
}

function Shoes({ asset }: { asset?: string }) {
  const color = { 'shoes/canvas': '#e9e4da', 'shoes/sandals': '#9b6b3f', 'shoes/boots': '#5a3d26' }[asset ?? ''] ?? '#cfcfcf'
  const tall = asset === 'shoes/boots'
  return <g fill={color} stroke="#0002">
    <rect x="76" y={tall ? 226 : 238} width="26" height={tall ? 22 : 11} rx="5" />
    <rect x="98" y={tall ? 226 : 238} width="26" height={tall ? 22 : 11} rx="5" />
  </g>
}

const outfits: Record<string, { top: string; bottom?: string; style: 'shirt' | 'dress' | 'tunic' }> = {
  'clothing/explorer-blue': { top: '#3e6fd8', bottom: '#b9a27a', style: 'shirt' },
  'clothing/school-white': { top: '#f7f7f2', bottom: '#4b5675', style: 'shirt' },
  'clothing/tshirt-green': { top: '#2f9a64', bottom: '#3c5a8a', style: 'shirt' },
  'clothing/dress-yellow': { top: '#f2c14e', style: 'dress' },
  'clothing/kurta-maroon': { top: '#86304a', bottom: '#efe7d8', style: 'tunic' },
}

function Clothing({ asset, base }: { asset?: string; base: Base }) {
  const outfit = asset ? outfits[asset] : undefined
  if (!outfit) return null
  const s = base === 'male' ? 44 : 38
  const top = <path d={`M${100 - s} 116 Q100 106 ${100 + s} 116 L${100 + s + 6} 146 L${100 + 30} 140 L${100 + 28} 184 L${100 - 28} 184 L${100 - 30} 140 L${100 - s - 6} 146 Z`} fill={outfit.top} stroke="#0001" />
  if (outfit.style === 'dress') return <g>{top}<path d="M72 176 L128 176 L140 222 L60 222 Z" fill={outfit.top} stroke="#0001" /></g>
  const trousers = outfit.bottom && <g fill={outfit.bottom}><rect x="78" y="178" width="22" height={outfit.style === 'tunic' ? 62 : 58} rx="4" /><rect x="100" y="178" width="22" height={outfit.style === 'tunic' ? 62 : 58} rx="4" /></g>
  return <g>{trousers}{top}{outfit.style === 'tunic' && <path d="M72 180 L128 180 L132 212 L68 212 Z" fill={outfit.top} />}</g>
}

function Outerwear({ asset, base }: { asset?: string; base: Base }) {
  if (!asset) return null
  const color = { 'outerwear/denim': '#456a9c', 'outerwear/hoodie-grey': '#8b919c', 'outerwear/lab-coat': '#fbfbfb' }[asset] ?? '#777'
  const s = base === 'male' ? 46 : 40
  const length = asset === 'outerwear/lab-coat' ? 222 : 186
  return <g fill={color} stroke="#0002">
    {asset === 'outerwear/hoodie-grey' && <path d="M70 112 Q100 92 130 112 L120 122 Q100 112 80 122 Z" />}
    <path d={`M${100 - s} 116 L88 118 L86 ${length} L${100 - s + 6} ${length} Z`} />
    <path d={`M${100 + s} 116 L112 118 L114 ${length} L${100 + s - 6} ${length} Z`} />
    <rect x={100 - s - 12} y="118" width="16" height="56" rx="7" /><rect x={100 + s - 4} y="118" width="16" height="56" rx="7" />
  </g>
}

function Face({ asset }: { asset?: string }) {
  const eyes = asset === 'face/wink'
    ? <><circle cx="86" cy="70" r="4" fill="#1d1a1f" /><path d="M109 70 Q114 66 119 70" stroke="#1d1a1f" strokeWidth="3" fill="none" strokeLinecap="round" /></>
    : <><circle cx="86" cy="70" r="4" fill="#1d1a1f" /><circle cx="114" cy="70" r="4" fill="#1d1a1f" /></>
  const mouth = asset === 'face/calm'
    ? <path d="M91 89 L109 89" stroke="#6b2e24" strokeWidth="3" strokeLinecap="round" />
    : <path d="M88 86 Q100 98 112 86" stroke="#6b2e24" strokeWidth="3" fill="none" strokeLinecap="round" />
  return <g>{eyes}{mouth}<circle cx="78" cy="82" r="5" fill="#e58f7a" opacity=".35" /><circle cx="122" cy="82" r="5" fill="#e58f7a" opacity=".35" /></g>
}

function HairFront({ asset }: { asset?: string }) {
  if (!asset) return null
  const color = hairColor(asset)
  if (asset.startsWith('hair/curly')) return <g fill={color}>{[[72, 48], [86, 38], [100, 35], [114, 38], [128, 48], [64, 62], [136, 62]].map(([x, y]) => <circle key={`${x}${y}`} cx={x} cy={y} r="13" />)}</g>
  return <path d="M62 70 Q60 30 100 30 Q140 30 138 70 Q130 52 112 50 Q100 58 84 50 Q68 54 62 70 Z" fill={color} />
}

function Accessory({ asset }: { asset?: string }) {
  switch (asset) {
    case 'accessories/glasses-round': return <g fill="none" stroke="#2b2b2b" strokeWidth="2.5"><circle cx="86" cy="70" r="9" /><circle cx="114" cy="70" r="9" /><path d="M95 70 H105" /></g>
    case 'accessories/sunglasses': return <g fill="#1d1a1f"><rect x="74" y="63" width="22" height="13" rx="5" /><rect x="104" y="63" width="22" height="13" rx="5" /><rect x="95" y="67" width="10" height="3" /></g>
    case 'accessories/hat-explorer': return <g fill="#b48a52" stroke="#0002"><ellipse cx="100" cy="42" rx="52" ry="9" /><path d="M72 42 Q72 14 100 14 Q128 14 128 42 Z" /><rect x="72" y="34" width="56" height="6" fill="#7a5a32" /></g>
    case 'accessories/badge-star': return <path d="M122 132 l4 8 9 1 -7 6 2 9 -8 -5 -8 5 2 -9 -7 -6 9 -1z" fill="#f2c14e" stroke="#a87a1a" />
    default: return null
  }
}

export function Avatar({ base, equipped, size = 160, label }: { base: Base | null; equipped: EquippedMap; size?: number; label: string }) {
  const asset = (category: string) => equipped[category]?.assetKey
  const body: Base = base ?? 'female'
  const layers: ReactNode = <>
    <Background asset={asset('background')} />
    <HairBack asset={asset('hair')} />
    <Body base={body} />
    <Shoes asset={asset('shoes')} />
    <Clothing asset={asset('clothing')} base={body} />
    <Outerwear asset={asset('outerwear')} base={body} />
    <Face asset={asset('face')} />
    {asset('accessories') !== 'accessories/hat-explorer' && <HairFront asset={asset('hair')} />}
    <Accessory asset={asset('accessories')} />
  </>
  return <svg className="avatar-art" viewBox="0 0 200 260" width={size} height={size * 1.3} role="img" aria-label={label}>{layers}</svg>
}
