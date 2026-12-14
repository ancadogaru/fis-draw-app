import { describe, expect, it } from 'vitest'
import { preflight, resolveRuleSet } from '../src'

const athletes = [
  { fis_code: '1', name: 'A', nation: 'AUT', birth_year: 2000, fis_points: 10 },
  { fis_code: '2', name: 'B', nation: 'SUI', birth_year: 2000, fis_points: 12 },
]

describe('preflight', () => {
  it('is empty for a list that can be drawn, or when there is nothing to check yet', () => {
    expect(preflight(athletes, resolveRuleSet())).toBe('')
    expect(preflight([], resolveRuleSet())).toBe('')
    expect(preflight(athletes, null)).toBe('')
  })
  it('explains why a list cannot be drawn', () => {
    expect(preflight([...athletes, athletes[0]!], resolveRuleSet())).not.toBe('')
  })
})
