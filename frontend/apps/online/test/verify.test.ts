import {
  canonicalHash, commitment, computeSeed, draw, normalizeStartList, resolveRuleSet, sha256Hex, startListHash,
} from '@fis-draw/draw-core'
import { hexToBytes } from '@noble/hashes/utils'
import { describe, expect, it } from 'vitest'
import type { Draw } from '../src/types/draw'
import { verifyInBrowser } from '../src/domain/verify'

/** A draw as GET /draws/{id} returns it, built with the shared engine. */
function sampleDraw(): Draw {
  const start = normalizeStartList(Array.from({ length: 10 }, (_, i) => ({ fis_code: String(6540001 + i), name: 'A' + i, nation: 'AUT', birth_year: 1999, fis_points: (i + 1) * 3 })))
  const rules = resolveRuleSet()
  const secret = sha256Hex('secret')
  const signature = sha256Hex('sig') + sha256Hex('sig2')
  const randomness = sha256Hex(hexToBytes(signature))
  const slh = startListHash(start)
  const rsh = canonicalHash(rules)
  const seed = computeSeed(slh, rsh, secret, randomness, 42)
  const drawn = draw(start, rules, seed)
  return {
    verification: 'reproducible', rule_set: rules, details: null,
    athletes: drawn.results.map((r) => ({ ...start.find((a) => a.fis_code === r.fis_code)!, start_order: r.start_order, group: r.group, position_in_group: r.position_in_group, rank: r.rank })),
    evidence: {
      algorithm: 'fisher-yates-sha256-v1', start_list_hash: slh, rule_set_hash: rsh, commitment: commitment(secret), server_secret: secret,
      external: { source: 'drand', chain_hash: null, round: 42, randomness, signature }, seed, start_list: start,
      signature: { algorithm: '', key_id: '', value: '', signed: {} },
    },
  } as unknown as Draw
}

describe('verifyInBrowser', () => {
  it('passes every check on a genuine draw', () => {
    const checks = verifyInBrowser(sampleDraw())
    expect(checks.map((c) => c.ok)).toEqual([true, true, true, true, true, true])
  })
  it('catches a swapped start order', () => {
    const d = sampleDraw()
    const [a, b] = d.athletes as [Draw['athletes'][0], Draw['athletes'][0]]
    ;[a.start_order, b.start_order] = [b.start_order, a.start_order]
    expect(verifyInBrowser(d).find((c) => c.label === 'Start order recomputed')!.ok).toBe(false)
  })
  it('catches a secret that does not match the commitment', () => {
    const d = sampleDraw()
    d.evidence.commitment = '0'.repeat(64)
    expect(verifyInBrowser(d).some((c) => c.ok === false)).toBe(true)
  })
  it('says a manual draw cannot be recomputed', () => {
    expect(verifyInBrowser({ ...sampleDraw(), verification: 'manual' })[0]!.ok).toBeNull()
  })
})
