import { DrawInputError } from './errors'
import { RandomStream } from './randomStream'
import type { ResolvedRuleSet } from './ruleSet'
import { type CanonicalAthlete, sortKey } from './startList'

export const ALGORITHM = 'fisher-yates-sha256-v1'

export interface DrawResult {
  fis_code: string
  rank: number
  seeded: boolean
  group: number
  position_in_group: number
  start_order: number
}
export interface GroupSummary {
  group: number
  from_rank: number
  to_rank: number
  order: string
  size: number
  extended: boolean
}

interface Ranked { athlete: CanonicalAthlete; rank: number; seeded: boolean; key: number | null }
interface Seeded { athlete: CanonicalAthlete; key: number; secondary: number | null }

const cmpCode = (a: string, b: string) => (a < b ? -1 : a > b ? 1 : 0)
const cmp = (a: number, b: number) => (a < b ? -1 : a > b ? 1 : 0)

/**
 * Port of App\Domain\Draw\DrawEngine. The steps and the order in which they
 * consume the random stream are specified in docs/ALGORITHM.md.
 */
export function draw(athletes: readonly CanonicalAthlete[], ruleSet: ResolvedRuleSet, seedHex: string): { results: DrawResult[]; groups: GroupSummary[] } {
  const stream = RandomStream.fromHex(seedHex)
  const ranked = rank(athletes, ruleSet, stream)
  const groups = assignGroups(ranked, ruleSet)

  const results: DrawResult[] = []
  const summaries: GroupSummary[] = []
  let startOrder = 1
  groups.forEach((g, gi) => {
    const ordered = g.order === 'random'
      ? stream.shuffle([...g.members].sort((x, y) => cmpCode(x.athlete.fis_code, y.athlete.fis_code)))
      : g.order === 'by_seeding' ? g.members : [...g.members].reverse()
    ordered.forEach((m, pos) => results.push({
      fis_code: m.athlete.fis_code, rank: m.rank, seeded: m.seeded,
      group: gi + 1, position_in_group: pos + 1, start_order: startOrder++,
    }))
    summaries.push({ group: gi + 1, from_rank: g.fromRank, to_rank: g.toRank, order: g.order, size: g.members.length, extended: g.extended })
  })
  return { results, groups: summaries }
}

function rank(athletes: readonly CanonicalAthlete[], rs: ResolvedRuleSet, stream: RandomStream): Ranked[] {
  const field = rs.seeding_field
  const dir = rs.seeding_order === 'desc' ? -1 : 1
  const useSecondary = rs.tie_policy === 'fis' && field !== 'fis_points'

  let seeded: Seeded[] = []
  const unseeded: CanonicalAthlete[] = []
  for (const a of athletes) {
    const key = sortKey(a.seeding?.[field])
    if (key === null) unseeded.push(a)
    else seeded.push({ athlete: a, key, secondary: useSecondary ? sortKey(a.seeding?.['fis_points']) : null })
  }
  seeded.sort((x, y) => dir * cmp(x.key, y.key) || compareSecondary(x.secondary, y.secondary) || cmpCode(x.athlete.fis_code, y.athlete.fis_code))

  if (rs.tie_policy === 'fis' || rs.tie_policy === 'draw_tie') seeded = shuffleTieBlocks(seeded, stream)

  const ranked: Ranked[] = seeded.map((s, i) => ({ athlete: s.athlete, rank: i + 1, seeded: true, key: s.key }))
  for (const a of [...unseeded].sort((x, y) => cmpCode(x.fis_code, y.fis_code))) {
    ranked.push({ athlete: a, rank: ranked.length + 1, seeded: false, key: null })
  }
  return ranked
}

/** Missing FIS points rank after any present value. */
function compareSecondary(a: number | null, b: number | null): number {
  if (a === b) return 0
  if (a === null) return 1
  if (b === null) return -1
  return cmp(a, b)
}

function shuffleTieBlocks(seeded: Seeded[], stream: RandomStream): Seeded[] {
  const out: Seeded[] = []
  let i = 0
  while (i < seeded.length) {
    const first = seeded[i] as Seeded
    let j = i + 1
    while (j < seeded.length && (seeded[j] as Seeded).key === first.key && (seeded[j] as Seeded).secondary === first.secondary) j++
    const block = seeded.slice(i, j)
    out.push(...(block.length > 1 ? stream.shuffle(block) : block))
    i = j
  }
  return out
}

interface Group { members: Ranked[]; order: string; fromRank: number; toRank: number; extended: boolean }

function assignGroups(ranked: Ranked[], rs: ResolvedRuleSet): Group[] {
  const seeded = ranked.filter((r) => r.seeded)
  const unseeded = ranked.filter((r) => !r.seeded)
  const n = seeded.length
  const defs = rs.groups
  let cursor = 0
  const groups: Group[] = []

  defs.forEach((def, gi) => {
    const isLast = gi === defs.length - 1
    let end = isLast || def.to === null ? n : Math.min(def.to, n)
    end = Math.max(end, cursor)
    let extended = false

    if (!isLast && end > 0 && end < n && end > cursor && seeded[end - 1]?.key === seeded[end]?.key) {
      switch (rs.tie_policy) {
        case 'fis':
        case 'extend_group':
          while (end < n && seeded[end]?.key === seeded[end - 1]?.key) end++
          extended = true
          break
        case 'reject':
          throw new DrawInputError(`Athletes tie on the boundary of group ${gi + 1} at rank ${end}; the rule set says to reject.`, { 'rule_set.tie_policy': ['Tie at group boundary.'] })
      }
    }

    let members = seeded.slice(cursor, end)
    if (isLast) members = members.concat(unseeded)
    const fromRank = cursor + 1
    cursor = end
    if (members.length === 0) return
    groups.push({ members, order: def.order, fromRank, toRank: fromRank + members.length - 1, extended })
  })
  return groups
}
