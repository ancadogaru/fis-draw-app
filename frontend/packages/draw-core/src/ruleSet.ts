import { DrawInputError } from './errors'
import { SEEDING_TYPES, defaultOrder } from './seedingTypes'

export const GROUP_ORDERS = ['random', 'by_seeding', 'reverse_seeding'] as const
export const TIE_POLICIES = ['fis', 'extend_group', 'draw_tie', 'reject'] as const
export const SORT_ORDERS = ['asc', 'desc'] as const
export type GroupOrder = (typeof GROUP_ORDERS)[number]
export type TiePolicy = (typeof TIE_POLICIES)[number]

export interface GroupInput { from?: number; to?: number | null; order?: GroupOrder }
export interface RuleSetInput {
  name?: string
  seeding_field?: string
  seeding_order?: 'asc' | 'desc'
  tie_policy?: TiePolicy
  groups?: GroupInput[]
}
export interface ResolvedGroup { from: number; to: number | null; order: GroupOrder }
export interface ResolvedRuleSet {
  version: 1
  name: string
  seeding_field: string
  seeding_order: 'asc' | 'desc'
  tie_policy: TiePolicy
  unseeded: 'last_group'
  groups: ResolvedGroup[]
}

export const DEFAULT_GROUPS: ResolvedGroup[] = [
  { from: 1, to: 7, order: 'random' },
  { from: 8, to: 15, order: 'random' },
  { from: 16, to: null, order: 'random' },
]

/**
 * The value at data[key], its default when absent, or a refusal naming the field: a rule set from a file
 * or a server is never trusted to hold only known values. Same messages as RuleSet::enumValue() in PHP.
 */
function known<T extends string>(allowed: readonly T[], data: Record<string, unknown>, key: string, fallback: T, field = `rule_set.${key}`): T {
  const value = data[key]
  if (value === undefined || value === null) return fallback
  if (typeof value === 'string' && (allowed as readonly string[]).includes(value)) return value as T
  const shown = typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean' ? String(value) : JSON.stringify(value)
  throw new DrawInputError(`Unknown ${key.replace(/_/g, ' ')} ${shown}.`, { [field]: ['Must be one of: ' + allowed.join(', ')] })
}

/** Same rules as App\Domain\Draw\RuleSet::resolve(); top-level groups win over ruleSet.groups. */
export function resolveRuleSet(ruleSet?: RuleSetInput | null, groups?: GroupInput[] | null): ResolvedRuleSet {
  const input = (ruleSet ?? {}) as RuleSetInput & Record<string, unknown>
  const field = known(SEEDING_TYPES, input, 'seeding_field', 'fis_points')
  const seedingOrder = known(SORT_ORDERS, input, 'seeding_order', defaultOrder(field))
  const tiePolicy = known(TIE_POLICIES, input, 'tie_policy', 'fis')
  const defs = groups ?? input.groups ?? DEFAULT_GROUPS
  const resolved: ResolvedGroup[] = []
  let expected: number | null = 1
  defs.forEach((group, index) => {
    const from = group.from ?? expected ?? 1
    const toRank = group.to === undefined || group.to === null ? null : Math.trunc(group.to)
    if (from !== expected) throw new DrawInputError('Groups must be contiguous and start at rank 1.', { [`groups.${index}.from`]: [`Expected ${expected}.`] })
    if (toRank !== null && toRank < from) throw new DrawInputError('Group ends before it starts.', { [`groups.${index}.to`]: ['Must be >= from.'] })
    if (toRank === null && index !== defs.length - 1) throw new DrawInputError('Only the last group may be open-ended.', { [`groups.${index}.to`]: ['Required.'] })
    resolved.push({ from, to: toRank, order: known(GROUP_ORDERS, group as Record<string, unknown>, 'order', 'random', `groups.${index}.order`) })
    expected = toRank === null ? null : toRank + 1
  })
  const last = resolved[resolved.length - 1]
  if (!last || last.to !== null) resolved.push({ from: expected ?? 1, to: null, order: 'random' })

  return {
    version: 1,
    name: input.name ?? 'Request groups',
    seeding_field: field,
    seeding_order: seedingOrder,
    tie_policy: tiePolicy,
    unseeded: 'last_group',
    groups: resolved,
  }
}
