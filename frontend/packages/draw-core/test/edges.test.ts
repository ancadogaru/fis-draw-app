import { describe, expect, it } from 'vitest'
import { DrawInputError, RandomStream, canonicalJson, resolveRuleSet } from '../src'

describe('canonicalJson refuses what JSON cannot carry', () => {
  it.each([[() => 1], [Symbol('s')], [10n]])('%s', (value) => {
    expect(() => canonicalJson({ v: value })).toThrow(TypeError)
  })
})

describe('resolveRuleSet group checks', () => {
  it('refuses a group that ends before it starts', () => {
    expect(() => resolveRuleSet(null, [{ from: 1, to: 0 }])).toThrow('Group ends before it starts.')
  })
  it('allows only the last group to be open-ended', () => {
    expect(() => resolveRuleSet(null, [{ from: 1, to: null }, { from: 8, to: null }])).toThrow('Only the last group may be open-ended.')
  })
  it('refuses an unknown seeding field', () => {
    expect(() => resolveRuleSet({ seeding_field: 'height' as never })).toThrow(DrawInputError)
  })
})

describe('RandomStream.uniform range', () => {
  it.each([0, -1, 1.5, 2 ** 32 + 1])('refuses n = %s', (bound) => {
    expect(() => RandomStream.fromHex('ab'.repeat(32)).uniform(bound)).toThrow(RangeError)
  })
  it('returns 0 for n = 1', () => expect(RandomStream.fromHex('ab'.repeat(32)).uniform(1)).toBe(0))
})
