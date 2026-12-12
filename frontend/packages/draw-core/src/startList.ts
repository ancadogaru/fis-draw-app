import { canonicalHash } from './canonicalJson'
import { DrawInputError } from './errors'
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
  validateStartList(athletes)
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

/**
 * Mistakes the API refuses with 422, checked here too because the offline app has no server:
 * the same FIS code twice (often one athlete with two rankings), a negative points value,
 * or a rank below 1. Nothing is hashed or drawn when this throws.
 */
export function validateStartList(athletes: readonly AthleteInput[]): void {
  const errors: Record<string, string[]> = {}
  const rows = new Map<string, number[]>()
  athletes.forEach((a, i) => {
    const code = String(a.fis_code ?? '')
    rows.set(code, [...(rows.get(code) ?? []), i])
    const nested = a.seeding ?? {}
    for (const type of new Set<string>([...SEEDING_TYPES, ...Object.keys(nested)])) {
      const v = (a[type] as number | string | null | undefined) ?? nested[type]
      if (v === null || v === undefined || v === '') continue
      const n = Number(v)
      if (!Number.isFinite(n)) errors[`athletes.${i}.${type}`] = [`Not a number: ${v}`]
      else if (INTEGER_TYPES.includes(type) ? n < 1 || !Number.isInteger(n) : n < 0)
        errors[`athletes.${i}.${type}`] = [INTEGER_TYPES.includes(type) ? 'A rank must be a whole number from 1.' : 'Points cannot be negative.']
    }
  })
  for (const [code, at] of rows) {
    if (at.length < 2) continue
    const list = at.map((i) => i + 1).join(', ')
    for (const i of at.slice(1))
      errors[`athletes.${i}.fis_code`] = [`FIS code ${code} appears more than once (athletes ${list}). Keep one row per athlete.`]
  }
  if (Object.keys(errors).length > 0) {
    const dup = Object.keys(errors).some((k) => k.endsWith('.fis_code'))
    throw new DrawInputError(dup ? 'The start list has the same FIS code more than once.' : 'The start list has invalid seeding values.', errors)
  }
}

export interface StartListWarning {
  code: 'possible_duplicate_person'
  fis_codes: string[]
  message: string
}

/** Same as the API's warnings: the same name, birth year and nation under different FIS codes. Does not block the draw. */
export function startListWarnings(athletes: readonly Pick<AthleteInput, 'fis_code' | 'name' | 'nation' | 'birth_year'>[]): StartListWarning[] {
  const byPerson = new Map<string, string[]>()
  for (const a of athletes) {
    const key = [String(a.name ?? '').trim().replace(/\s+/gu, ' ').toLowerCase(), Math.trunc(Number(a.birth_year)), String(a.nation ?? '').toUpperCase()].join('|')
    byPerson.set(key, [...(byPerson.get(key) ?? []), String(a.fis_code)])
  }
  const warnings: StartListWarning[] = []
  for (const codes of byPerson.values()) {
    if (new Set(codes).size < 2) continue
    const sorted = [...codes].sort((x, y) => (x < y ? -1 : x > y ? 1 : 0))
    warnings.push({
      code: 'possible_duplicate_person',
      fis_codes: sorted,
      message: `FIS codes ${sorted.join(', ')} have the same name, birth year and nation. Check that this is not one athlete entered twice.`,
    })
  }
  return warnings.sort((x, y) => (x.fis_codes[0]! < y.fis_codes[0]! ? -1 : 1))
}
