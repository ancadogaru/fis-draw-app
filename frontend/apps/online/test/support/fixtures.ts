import {
  canonicalHash, computeSeed, diceRandomness, draw, normalizeStartList, resolveRuleSet, sha256Hex, startListHash,
} from '@fis-draw/draw-core'
import { hexToBytes } from '@noble/hashes/utils'
import type { SessionUser } from '../../src/types/auth'
import type { Draw } from '../../src/types/draw'

export const official: SessionUser = { id: 2, name: 'Tina Delegate', email: 'td@example.org', role: 'official' }
export const admin: SessionUser = { id: 1, name: 'Ada Admin', email: 'admin@example.org', role: 'admin' }
export const viewer: SessionUser = { id: 3, name: 'Vic Viewer', email: 'viewer@example.org', role: 'viewer' }

export const QUICKNET_CHAIN = '52db9ba70e0cc0f6eaf7803dd07447a1f5477735fd3f661792ba94600c84e971'

/** Start list rows as the API accepts them. */
export function athleteRows(count = 10) {
  return Array.from({ length: count }, (_, index) => ({
    fis_code: String(6540001 + index), name: 'Athlete ' + index, nation: 'AUT', birth_year: 1999, fis_points: (index + 1) * 3,
  }))
}

/** A draw as GET /draws/{id} returns it, built with the shared engine, so it verifies. */
export function sampleDraw(opts: { source?: 'drand' | 'dice'; overrides?: Partial<Draw> } = {}): Draw {
  const start = normalizeStartList(athleteRows())
  const rules = resolveRuleSet()
  const dice = '316254163254163'
  const signature = sha256Hex('sig') + sha256Hex('sig2')
  const isDice = opts.source === 'dice'
  const randomness = isDice ? diceRandomness(dice) : sha256Hex(hexToBytes(signature))
  const round = isDice ? 0 : 42
  const slh = startListHash(start)
  const rsh = canonicalHash(rules)
  const seed = computeSeed(slh, rsh, randomness, round)
  const drawn = draw(start, rules, seed)
  return {
    id: '01JDRAW0000000000000ABCDEF',
    mode: 'official',
    source: 'automatic',
    status: 'completed',
    acknowledged: true,
    verification: isDice ? 'witnessed_dice' : 'reproducible',
    created_at: '2026-12-13T10:00:00.000000+00:00',
    drawn_at: '2026-12-13T10:00:00.123000+00:00',
    created_by: 'td@example.org',
    competition: { name: "Men's Giant Slalom", codex: '0042', place: 'Levi', date: '2026-12-20' },
    rule_set: rules,
    groups: drawn.groups,
    athletes: drawn.results.map((result) => {
      const athlete = start.find((candidate) => candidate.fis_code === result.fis_code)!
      return { fis_code: athlete.fis_code, name: athlete.name, nation: athlete.nation, birth_year: athlete.birth_year, start_order: result.start_order, group: result.group, position_in_group: result.position_in_group, rank: result.rank }
    }),
    evidence: {
      algorithm: 'fisher-yates-sha256-v1', start_list_hash: slh, rule_set_hash: rsh,
      external: isDice
        ? { source: 'dice', chain_hash: null, round: null, randomness, signature: null }
        : { source: 'drand', chain_hash: QUICKNET_CHAIN, round, randomness, signature },
      seed, start_list: start,
      signature: { algorithm: 'ecdsa-p256-sha256', key_id: 'k1', value: 'sig', signed: {} },
    },
    details: isDice
      ? { dice, randomness_fallback: { failure_id: 'f1', beacon: 'drand', reason: 'drand unreachable', witnesses: ['Jury A', 'Jury B'], entered_by: 'td@example.org' } }
      : null,
    superseded_by: null,
    supersedes_draw_id: null,
    supersede_reason: null,
    ...opts.overrides,
  }
}
