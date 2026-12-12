import { DrawInputError } from './errors'
import { SEEDING_TYPES, defaultOrder } from './seedingTypes'

export type GroupOrder = 'random' | 'by_seeding' | 'reverse_seeding'
export type TiePolicy = 'fis' | 'extend_group' | 'draw_tie' | 'reject'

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

/** Same rules as App\Domain\Draw\RuleSet::resolve(); top-level groups win over ruleSet.groups. */
export function resolveRuleSet(ruleSet?: RuleSetInput | null, groups?: GroupInput[] | null): ResolvedRuleSet {
  const rs = ruleSet ?? {}
  const field = rs.seeding_field ?? 'fis_points'
  if (!(SEEDING_TYPES as readonly string[]).includes(field)) {
    throw new DrawInputError(`Unknown seeding field ${field}.`, { 'rule_set.seeding_field': ['Must be one of: ' + SEEDING_TYPES.join(', ')] })
  }
  const defs = groups ?? rs.groups ?? DEFAULT_GROUPS
  const resolved: ResolvedGroup[] = []
  let expected: number | null = 1
  defs.forEach((g, i) => {
    const from = g.from ?? expected ?? 1
    const to = g.to === undefined || g.to === null ? null : Math.trunc(g.to)
    if (from !== expected) throw new DrawInputError('Groups must be contiguous and start at rank 1.', { [`groups.${i}.from`]: [`Expected ${expected}.`] })
    if (to !== null && to < from) throw new DrawInputError('Group ends before it starts.', { [`groups.${i}.to`]: ['Must be >= from.'] })
    if (to === null && i !== defs.length - 1) throw new DrawInputError('Only the last group may be open-ended.', { [`groups.${i}.to`]: ['Required.'] })
    resolved.push({ from, to, order: g.order ?? 'random' })
    expected = to === null ? null : to + 1
  })
  const last = resolved[resolved.length - 1]
  if (!last || last.to !== null) resolved.push({ from: expected ?? 1, to: null, order: 'random' })

  return {
    version: 1,
    name: rs.name ?? 'Request groups',
    seeding_field: field,
    seeding_order: rs.seeding_order ?? defaultOrder(field),
    tie_policy: rs.tie_policy ?? 'fis',
    unseeded: 'last_group',
    groups: resolved,
  }
}
