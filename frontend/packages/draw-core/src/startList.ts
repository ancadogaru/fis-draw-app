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
export function points(value: number | string): string {
  let text = typeof value === 'number' ? numberToPlain(value) : String(value).trim()
  if (!/^-?\d+(\.\d+)?$/.test(text)) throw new RangeError(`Not a number: ${value}`)
  const neg = text.startsWith('-')
  if (neg) text = text.slice(1)
  const [int = '0', frac = ''] = text.split('.')
  let hundredths = BigInt(int) * 100n + BigInt((frac + '00').slice(0, 2))
  if ((frac[2] ?? '0') >= '5') hundredths += 1n
  const abs = hundredths.toString().padStart(3, '0')
  const out = abs.slice(0, -2) + '.' + abs.slice(-2)
  return neg && hundredths !== 0n ? '-' + out : out
}

function numberToPlain(number: number): string {
  const text = String(number)
  if (!/e/i.test(text)) return text
  return number.toFixed(20).replace(/0+$/, '').replace(/\.$/, '')
}

/** The canonical snapshot that is hashed and drawn. Only present seeding values are kept. */
export function normalizeStartList(athletes: readonly AthleteInput[]): CanonicalAthlete[] {
  validateStartList(athletes)
  const out = athletes.map((input) => {
    const nested = input.seeding ?? {}
    const seeding: Record<string, SeedingValue> = {}
    const types = new Set<string>([...SEEDING_TYPES, ...Object.keys(nested)])
    for (const type of [...types].sort()) {
      const flat = input[type] as number | string | null | undefined
      const value = flat ?? nested[type]
      if (value === null || value === undefined || value === '') continue
      seeding[type] = INTEGER_TYPES.includes(type) ? Math.trunc(Number(value)) : points(value)
    }
    const athlete: CanonicalAthlete = {
      fis_code: String(input.fis_code),
      name: String(input.name).trim(),
      nation: String(input.nation).toUpperCase(),
      birth_year: Math.trunc(Number(input.birth_year)),
    }
    if (Object.keys(seeding).length > 0) athlete.seeding = seeding
    return athlete
  })
  return out.sort((athlete1, athlete2) => (athlete1.fis_code < athlete2.fis_code ? -1 : athlete1.fis_code > athlete2.fis_code ? 1 : 0))
}

export function startListHash(canonical: readonly CanonicalAthlete[]): string {
  return canonicalHash(canonical)
}

/** Compare-ready integer (points in hundredths), or null when absent. */
export function sortKey(value: SeedingValue | undefined | null): number | null {
  if (value === undefined || value === null) return null
  if (typeof value === 'number') return value
  const [int = '0', frac = '00'] = value.split('.')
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
  athletes.forEach((athlete, index) => {
    const nested = athlete.seeding ?? {}
    for (const type of new Set<string>([...SEEDING_TYPES, ...Object.keys(nested)])) {
      const value = (athlete[type] as number | string | null | undefined) ?? nested[type]
      if (value === null || value === undefined || value === '') continue
      const number = Number(value)
      if (!Number.isFinite(number)) errors[`athletes.${index}.${type}`] = [`Not a number: ${value}`]
      else if (INTEGER_TYPES.includes(type) ? number < 1 || !Number.isInteger(number) : number < 0)
        errors[`athletes.${index}.${type}`] = [INTEGER_TYPES.includes(type) ? 'A rank must be a whole number from 1.' : 'Points cannot be negative.']
    }
  })
  const duplicates = duplicateCodeErrors(athletes)
  if (Object.keys(duplicates).length > 0) throw new DrawInputError('The start list has the same FIS code more than once.', { ...errors, ...duplicates })
  if (Object.keys(errors).length > 0) throw new DrawInputError('The start list has invalid seeding values.', errors)
}

/** One error per repeated FIS code, on its second row, naming every row it is on. Same as StartList::rejectDuplicates() in PHP. */
function duplicateCodeErrors(athletes: readonly AthleteInput[]): Record<string, string[]> {
  const codes = athletes.map((athlete) => String(athlete.fis_code ?? ''))
  const errors: Record<string, string[]> = {}
  const rowsByCode = new Map<string, number[]>()
  codes.forEach((code, row) => rowsByCode.set(code, [...(rowsByCode.get(code) ?? []), row]))
  for (const [code, rows] of rowsByCode) {
    if (rows.length < 2) continue
    errors[`athletes.${rows[1]}.fis_code`] = [`FIS code ${code} appears more than once (athletes ${rows.map((row) => row + 1).join(', ')}). Keep one row per athlete.`]
  }
  return errors
}

export interface StartListWarning {
  code: 'possible_duplicate_person'
  fis_codes: string[]
  message: string
}

/** Same as the API's warnings: the same name, birth year and nation under different FIS codes. Does not block the draw. */
export function startListWarnings(athletes: readonly Pick<AthleteInput, 'fis_code' | 'name' | 'nation' | 'birth_year'>[]): StartListWarning[] {
  const byPerson = new Map<string, string[]>()
  for (const athlete of athletes) {
    const key = [String(athlete.name ?? '').trim().replace(/\s+/gu, ' ').toLowerCase(), Math.trunc(Number(athlete.birth_year)), String(athlete.nation ?? '').toUpperCase()].join('|')
    byPerson.set(key, [...(byPerson.get(key) ?? []), String(athlete.fis_code)])
  }
  const warnings: StartListWarning[] = []
  for (const codes of byPerson.values()) {
    if (new Set(codes).size < 2) continue
    const sorted = [...codes].sort((code1, code2) => (code1 < code2 ? -1 : code1 > code2 ? 1 : 0))
    warnings.push({
      code: 'possible_duplicate_person',
      fis_codes: sorted,
      message: `FIS codes ${sorted.join(', ')} have the same name, birth year and nation. Check that this is not one athlete entered twice.`,
    })
  }
  return warnings.sort((warning1, warning2) => (warning1.fis_codes[0]! < warning2.fis_codes[0]! ? -1 : 1))
}
