import { canonicalHash } from './canonicalJson'
import { INTEGER_TYPES, SEEDING_TYPES } from './seedingTypes'

export type SeedingValue = string | number
export interface CanonicalAthlete {
  fis_code: string
  name: string
  nation: string
  birth_year: number
  seeding?: Record<string, SeedingValue>
}

export interface AthleteInput {
  fis_code: string | number
  name: string
  nation: string
  birth_year: number | string
  seeding?: Record<string, number | string | null | undefined>
  [field: string]: unknown
}

/**
 * Two decimals, rounded half away from zero, computed on the decimal digits
 * (like Python's Decimal and PHP's round), never through binary floats.
 */
export function points(v: number | string): string {
  let s = typeof v === 'number' ? numberToPlain(v) : String(v).trim()
  if (!/^-?\d+(\.\d+)?$/.test(s)) throw new RangeError(`Not a number: ${v}`)
  const neg = s.startsWith('-')
  if (neg) s = s.slice(1)
  const [int = '0', frac = ''] = s.split('.')
  let hundredths = BigInt(int) * 100n + BigInt((frac + '00').slice(0, 2))
  if ((frac[2] ?? '0') >= '5') hundredths += 1n
  const abs = hundredths.toString().padStart(3, '0')
  const out = abs.slice(0, -2) + '.' + abs.slice(-2)
  return neg && hundredths !== 0n ? '-' + out : out
}

function numberToPlain(n: number): string {
  const s = String(n)
  if (!/e/i.test(s)) return s
  return n.toFixed(20).replace(/0+$/, '').replace(/\.$/, '')
}

/** The canonical snapshot that is hashed and drawn. Only present seeding values are kept. */
export function normalizeStartList(athletes: readonly AthleteInput[]): CanonicalAthlete[] {
  const out = athletes.map((a) => {
    const nested = a.seeding ?? {}
    const seeding: Record<string, SeedingValue> = {}
    const types = new Set<string>([...SEEDING_TYPES, ...Object.keys(nested)])
    for (const type of [...types].sort()) {
      const flat = a[type] as number | string | null | undefined
      const v = flat ?? nested[type]
      if (v === null || v === undefined || v === '') continue
      seeding[type] = INTEGER_TYPES.includes(type) ? Math.trunc(Number(v)) : points(v)
    }
    const athlete: CanonicalAthlete = {
      fis_code: String(a.fis_code),
      name: String(a.name).trim(),
      nation: String(a.nation).toUpperCase(),
      birth_year: Math.trunc(Number(a.birth_year)),
    }
    if (Object.keys(seeding).length > 0) athlete.seeding = seeding
    return athlete
  })
  return out.sort((x, y) => (x.fis_code < y.fis_code ? -1 : x.fis_code > y.fis_code ? 1 : 0))
}

export function startListHash(canonical: readonly CanonicalAthlete[]): string {
  return canonicalHash(canonical)
}

/** Compare-ready integer (points in hundredths), or null when absent. */
export function sortKey(v: SeedingValue | undefined | null): number | null {
  if (v === undefined || v === null) return null
  if (typeof v === 'number') return v
  const [int = '0', frac = '00'] = v.split('.')
  const neg = int.startsWith('-')
  return Number(int) * 100 + (neg ? -1 : 1) * Number((frac + '00').slice(0, 2))
}
