import { describe, expect, it } from 'vitest'
import { DrawInputError, resolveRuleSet, type RuleSetInput } from '../src'

/** The same refusals as RuleSetTest in PHP: a rule set from a file or a server is never trusted. */
describe('rule set values', () => {
  it('takes the defaults for missing values', () => {
    const resolved = resolveRuleSet({ seeding_field: undefined, tie_policy: undefined, groups: [{ from: 1, to: null }] })
    expect([resolved.seeding_field, resolved.seeding_order, resolved.tie_policy, resolved.groups[0]!.order]).toEqual(['fis_points', 'asc', 'fis', 'random'])
  })

  it.each([
    [{ seeding_field: 'shoe_size' }, 'rule_set.seeding_field', 'Unknown seeding field shoe_size.'],
    [{ seeding_order: 'sideways' }, 'rule_set.seeding_order', 'Unknown seeding order sideways.'],
    [{ tie_policy: 'coin_flip' }, 'rule_set.tie_policy', 'Unknown tie policy coin_flip.'],
    [{ groups: [{ from: 1, to: null, order: 'alphabetical' }] }, 'groups.0.order', 'Unknown order alphabetical.'],
    [{ tie_policy: 7 }, 'rule_set.tie_policy', 'Unknown tie policy 7.'],
    [{ seeding_order: ['asc'] }, 'rule_set.seeding_order', 'Unknown seeding order ["asc"].'],
    [{ seeding_order: 'ASC' }, 'rule_set.seeding_order', 'Unknown seeding order ASC.'],
  ])('refuses %j naming %s', (ruleSet, field, message) => {
    try {
      resolveRuleSet(ruleSet as unknown as RuleSetInput)
      expect.unreachable()
    } catch (error) {
      expect(error).toBeInstanceOf(DrawInputError)
      expect((error as DrawInputError).message).toBe(message)
      expect((error as DrawInputError).errors[field]![0]).toMatch(/^Must be one of: /)
    }
  })
})
