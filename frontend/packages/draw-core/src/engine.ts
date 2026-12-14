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

const cmpCode = (code1: string, code2: string) => (code1 < code2 ? -1 : code1 > code2 ? 1 : 0)
const cmp = (number1: number, number2: number) => (number1 < number2 ? -1 : number1 > number2 ? 1 : 0)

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
  groups.forEach((group, groupIndex) => {
    const ordered = group.order === 'random'
      ? stream.shuffle([...group.members].sort((member1, member2) => cmpCode(member1.athlete.fis_code, member2.athlete.fis_code)))
      : group.order === 'by_seeding' ? group.members : [...group.members].reverse()
    ordered.forEach((member, pos) => results.push({
      fis_code: member.athlete.fis_code, rank: member.rank, seeded: member.seeded,
      group: groupIndex + 1, position_in_group: pos + 1, start_order: startOrder++,
    }))
    summaries.push({ group: groupIndex + 1, from_rank: group.fromRank, to_rank: group.toRank, order: group.order, size: group.members.length, extended: group.extended })
  })
  return { results, groups: summaries }
}

function rank(athletes: readonly CanonicalAthlete[], ruleSet: ResolvedRuleSet, stream: RandomStream): Ranked[] {
  const field = ruleSet.seeding_field
  const dir = ruleSet.seeding_order === 'desc' ? -1 : 1
  const useSecondary = ruleSet.tie_policy === 'fis' && field !== 'fis_points'

  let seeded: Seeded[] = []
  const unseeded: CanonicalAthlete[] = []
  for (const athlete of athletes) {
    const key = sortKey(athlete.seeding?.[field])
    if (key === null) unseeded.push(athlete)
    else seeded.push({ athlete: athlete, key, secondary: useSecondary ? sortKey(athlete.seeding?.['fis_points']) : null })
  }
  seeded.sort((athlete1, athlete2) => dir * cmp(athlete1.key, athlete2.key) || compareSecondary(athlete1.secondary, athlete2.secondary) || cmpCode(athlete1.athlete.fis_code, athlete2.athlete.fis_code))

  if (ruleSet.tie_policy === 'fis' || ruleSet.tie_policy === 'draw_tie') seeded = shuffleTieBlocks(seeded, stream)

  const ranked: Ranked[] = seeded.map((entry, index) => ({ athlete: entry.athlete, rank: index + 1, seeded: true, key: entry.key }))
  for (const athlete of [...unseeded].sort((athlete1, athlete2) => cmpCode(athlete1.fis_code, athlete2.fis_code))) {
    ranked.push({ athlete: athlete, rank: ranked.length + 1, seeded: false, key: null })
  }
  return ranked
}

/** Missing FIS points rank after any present value. */
function compareSecondary(points1: number | null, points2: number | null): number {
  if (points1 === points2) return 0
  if (points1 === null) return 1
  if (points2 === null) return -1
  return cmp(points1, points2)
}

function shuffleTieBlocks(seeded: Seeded[], stream: RandomStream): Seeded[] {
  const out: Seeded[] = []
  let blockStart = 0
  while (blockStart < seeded.length) {
    const first = seeded[blockStart] as Seeded
    let blockEnd = blockStart + 1
    while (blockEnd < seeded.length && (seeded[blockEnd] as Seeded).key === first.key && (seeded[blockEnd] as Seeded).secondary === first.secondary) blockEnd++
    const block = seeded.slice(blockStart, blockEnd)
    out.push(...(block.length > 1 ? stream.shuffle(block) : block))
    blockStart = blockEnd
  }
  return out
}

interface Group { members: Ranked[]; order: string; fromRank: number; toRank: number; extended: boolean }

function assignGroups(ranked: Ranked[], ruleSet: ResolvedRuleSet): Group[] {
  const seeded = ranked.filter((entry) => entry.seeded)
  const unseeded = ranked.filter((entry) => !entry.seeded)
  const seededCount = seeded.length
  const defs = ruleSet.groups
  let cursor = 0
  const groups: Group[] = []

  defs.forEach((def, groupIndex) => {
    const isLast = groupIndex === defs.length - 1
    let end = isLast || def.to === null ? seededCount : Math.min(def.to, seededCount)
    end = Math.max(end, cursor)
    let extended = false

    if (!isLast && end > 0 && end < seededCount && end > cursor && seeded[end - 1]?.key === seeded[end]?.key) {
      switch (ruleSet.tie_policy) {
        case 'fis':
        case 'extend_group':
          while (end < seededCount && seeded[end]?.key === seeded[end - 1]?.key) end++
          extended = true
          break
        case 'reject':
          throw new DrawInputError(`Athletes tie on the boundary of group ${groupIndex + 1} at rank ${end}; the rule set says to reject.`, { 'rule_set.tie_policy': ['Tie at group boundary.'] })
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
