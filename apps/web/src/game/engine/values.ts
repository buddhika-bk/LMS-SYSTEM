/**
 * Exact value of a mini-game label as a reduced "n/d" string. Mirrors the server's evaluators
 * (EquationMatch, NumberRunner) so in-game feedback matches what Laravel will accept.
 */
function gcd(a: number, b: number): number {
  return b === 0 ? Math.abs(a) : gcd(b, a % b)
}

export function rational(numerator: number, denominator = 1) {
  if (denominator < 0) { numerator = -numerator; denominator = -denominator }
  const divisor = gcd(numerator, denominator) || 1
  return `${numerator / divisor}/${denominator / divisor}`
}

export function labelValue(label: string): string | null {
  const text = label.replace(/\(−(\d+)\)/g, '-$1').replace(/^−(\d+)$/, '-$1').replace(/\s+/g, ' ').trim()
  let m: RegExpMatchArray | null
  if ((m = text.match(/^(\d+)% of (\d+)$/))) return rational(Number(m[1]) * Number(m[2]), 100)
  if ((m = text.match(/^(\d+)²$/))) return rational(Number(m[1]) ** 2)
  if ((m = text.match(/^√(\d+)$/))) {
    const root = Math.round(Math.sqrt(Number(m[1])))
    return root * root === Number(m[1]) ? rational(root) : null
  }
  if ((m = text.match(/^(-?\d+) ([+−×÷]) (-?\d+)$/))) {
    const [a, b] = [Number(m[1]), Number(m[3])]
    if (m[2] === '+') return rational(a + b)
    if (m[2] === '−') return rational(a - b)
    if (m[2] === '×') return rational(a * b)
    return b === 0 ? null : rational(a, b)
  }
  if ((m = text.match(/^(-?\d+)\/(\d+)$/))) return rational(Number(m[1]), Number(m[2]))
  if ((m = text.match(/^(\d+)\.(\d+)$/))) {
    const scale = 10 ** m[2].length
    return rational(Number(m[1]) * scale + Number(m[2]), scale)
  }
  if ((m = text.match(/^(-?\d+)$/))) return rational(Number(m[1]))
  return null
}
