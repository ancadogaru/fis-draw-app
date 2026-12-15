import {
  canonicalHash, computeSeed, draw, normalizeStartList, resolveRuleSet, sha256Hex, startListHash,
} from '@fis-draw/draw-core'
import { hexToBytes } from '@noble/hashes/utils'
import { describe, expect, it } from 'vitest'
import type { Draw } from '../src/types/draw'
import { verifyInBrowser } from '../src/domain/verify'

/** A draw as GET /draws/{id} returns it, built with the shared engine. */
function sampleDraw(): Draw {
  const start = normalizeStartList(Array.from({ length: 10 }, (_, index) => ({ fis_code: String(6540001 + index), name: 'A' + index, nation: 'AUT', birth_year: 1999, fis_points: (index + 1) * 3 })))
  const rules = resolveRuleSet()
  const signature = sha256Hex('sig') + sha256Hex('sig2')
  const randomness = sha256Hex(hexToBytes(signature))
  const slh = startListHash(start)
  const rsh = canonicalHash(rules)
  const seed = computeSeed(slh, rsh, randomness, 42)
  const drawn = draw(start, rules, seed)
  return {
    verification: 'reproducible', rule_set: rules, details: null,
    athletes: drawn.results.map((result) => ({ ...start.find((athlete) => athlete.fis_code === result.fis_code)!, start_order: result.start_order, group: result.group, position_in_group: result.position_in_group, rank: result.rank })),
    evidence: {
      algorithm: 'fisher-yates-sha256-v1', start_list_hash: slh, rule_set_hash: rsh,
      external: { source: 'drand', chain: null, round: 42, randomness, proof: signature }, seed, start_list: start,
      signature: { algorithm: '', key_id: '', value: '', signed: {} },
    },
  } as unknown as Draw
}

describe('verifyInBrowser', () => {
  it('passes every check on a genuine draw', () => {
    const checks = verifyInBrowser(sampleDraw())
    expect(checks.map((check) => check.ok)).toEqual([true, true, true, true, true])
  })
  it('catches a swapped start order', () => {
    const tampered = sampleDraw()
    const [athlete1, athlete2] = tampered.athletes as [Draw['athletes'][0], Draw['athletes'][0]]
    ;[athlete1.start_order, athlete2.start_order] = [athlete2.start_order, athlete1.start_order]
    expect(verifyInBrowser(tampered).find((check) => check.label === 'Start order recomputed')!.ok).toBe(false)
  })
  it('catches randomness that does not match the drand signature', () => {
    const tampered = sampleDraw()
    tampered.evidence.external.randomness = '0'.repeat(64)
    expect(verifyInBrowser(tampered).some((check) => check.ok === false)).toBe(true)
  })
  it('says a manual draw cannot be recomputed', () => {
    expect(verifyInBrowser({ ...sampleDraw(), verification: 'manual' })[0]!.ok).toBeNull()
  })
})
