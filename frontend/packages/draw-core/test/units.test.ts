import { describe, expect, it } from 'vitest'
import {
  DrawInputError, RandomStream, canonicalJson, draw, exportHashMatches, normalizeStartList,
  points, resolveRuleSet, startListWarnings, sealExport, sortKey, type OfflineExport,
} from '../src'

const SEED = 'a3f1c2d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90'

describe('canonicalJson', () => {
  it('sorts keys, strips whitespace and escapes like PHP', () => {
    expect(canonicalJson({ b: { c: 'é/"q' }, a: [1, 'x', null, true] })).toBe('{"a":[1,"x",null,true],"b":{"c":"é/\\"q"}}')
    expect(canonicalJson('a\nb\u001f')).toBe('"a\\nb\\u001f"')
  })
  it('refuses floats', () => expect(() => canonicalJson({ p: 1.5 })).toThrow(TypeError))
})

describe('points', () => {
  it.each([
    [0.125, '0.13'], [12.3, '12.30'], [400, '400.00'], ['5.005', '5.01'], [0, '0.00'], [-1.005, '-1.01'], [1e-7, '0.00'],
  ])('%s -> %s', (input, out) => expect(points(input)).toBe(out))
  it('sortKey reads hundredths', () => {
    expect(sortKey('12.30')).toBe(1230)
    expect(sortKey(3)).toBe(3)
    expect(sortKey(undefined)).toBeNull()
  })
})

describe('normalizeStartList', () => {
  it('keeps only present values and omits an empty seeding', () => {
    const [athlete1, athlete2] = normalizeStartList([
      { fis_code: 2, name: ' B ', nation: 'aut', birth_year: '2001', fis_points: 12.3, wc_points: null },
      { fis_code: '1', name: 'A', nation: 'SUI', birth_year: 2000 },
    ])
    expect(athlete1).toEqual({ fis_code: '1', name: 'A', nation: 'SUI', birth_year: 2000 })
    expect(athlete2).toEqual({ fis_code: '2', name: 'B', nation: 'AUT', birth_year: 2001, seeding: { fis_points: '12.30' } })
  })
})

describe('RandomStream', () => {
  it('stays in range and keeps every item', () => {
    const stream = RandomStream.fromHex(SEED)
    for (let attempt = 0; attempt < 1000; attempt++) expect(stream.uniform(7)).toBeLessThan(7)
    expect([...stream.shuffle([1, 2, 3, 4, 5])].sort()).toEqual([1, 2, 3, 4, 5])
  })
  it('refuses a short seed', () => expect(() => new RandomStream(new Uint8Array(3))).toThrow(RangeError))
})

describe('resolveRuleSet and draw', () => {
  it('refuses non-contiguous groups', () => {
    expect(() => resolveRuleSet(null, [{ from: 1, to: 7 }, { from: 9, to: null }])).toThrow(DrawInputError)
  })
  it('reject policy refuses a boundary tie', () => {
    const athletes = normalizeStartList(Array.from({ length: 10 }, (_, index) => ({
      fis_code: String(6540001 + index), name: 'A' + index, nation: 'AUT', birth_year: 1999, fis_points: index === 7 ? 21 : (index + 1) * 3,
    })))
    expect(() => draw(athletes, resolveRuleSet({ tie_policy: 'reject' }), SEED)).toThrow(/boundary of group 1/)
  })
})

describe('offline export', () => {
  it('seals and detects any change', () => {
    const sealed = sealExport({ format: 'fis-draw-offline/2', dice: '123456123456123' } as unknown as Omit<OfflineExport, 'export_hash'>)
    expect(exportHashMatches(sealed)).toBe(true)
    expect(exportHashMatches({ ...sealed, dice: '654321654321654' })).toBe(false)
  })
})

describe('validateStartList', () => {
  const athlete1 = { fis_code: '6545810', name: 'A', nation: 'USA', birth_year: 2003, fis_points: 0.73 }
  const athlete2 = { fis_code: '6558648', name: 'B', nation: 'USA', birth_year: 2002 }

  it('refuses the same FIS code twice, naming both rows', () => {
    try {
      normalizeStartList([athlete1, athlete2, { ...athlete1, fis_points: 12.5 }])
      expect.unreachable()
    } catch (error) {
      expect(error).toBeInstanceOf(DrawInputError)
      expect((error as DrawInputError).errors).toEqual({
        'athletes.2.fis_code': ['FIS code 6545810 appears more than once (athletes 1, 3). Keep one row per athlete.'],
      })
    }
  })

  it('gives each repeated code one error naming every row', () => {
    const codes = ['1', '2', '1', '3', '2', '1']
    try {
      normalizeStartList(codes.map((code) => ({ ...athlete2, fis_code: code })))
      expect.unreachable()
    } catch (error) {
      expect((error as DrawInputError).errors).toEqual({
        'athletes.2.fis_code': ['FIS code 1 appears more than once (athletes 1, 3, 6). Keep one row per athlete.'],
        'athletes.4.fis_code': ['FIS code 2 appears more than once (athletes 2, 5). Keep one row per athlete.'],
      })
    }
  })

  it('refuses negative points and ranks below 1', () => {
    expect(() => normalizeStartList([{ ...athlete1, fis_points: -1 }])).toThrow(DrawInputError)
    expect(() => normalizeStartList([{ ...athlete2, rank: 0 }])).toThrow(DrawInputError)
    expect(() => normalizeStartList([{ ...athlete2, rank: 2.5 }])).toThrow(DrawInputError)
  })

  it('treats equal values under different codes as a tie, not a duplicate', () => {
    expect(normalizeStartList([athlete1, { ...athlete1, fis_code: '1' }])).toHaveLength(2)
  })
})

describe('startListWarnings', () => {
  it('flags the same name, birth year and nation under two FIS codes, like the API', () => {
    const athlete = { fis_code: '6545810', name: 'BRENNER Lukas', nation: 'USA', birth_year: 2003 }
    const list = [athlete, { ...athlete, fis_code: '6599999', name: ' brenner  lukas ', nation: 'usa' }, { ...athlete, fis_code: '6500001', birth_year: 2004 }]
    expect(normalizeStartList(list)).toHaveLength(3)
    expect(startListWarnings(list)).toEqual([{
      code: 'possible_duplicate_person',
      fis_codes: ['6545810', '6599999'],
      message: 'FIS codes 6545810, 6599999 have the same name, birth year and nation. Check that this is not one athlete entered twice.',
    }])
    expect(startListWarnings([athlete])).toEqual([])
  })
})
