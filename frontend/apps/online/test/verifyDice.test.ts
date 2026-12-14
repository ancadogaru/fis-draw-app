import { normalizeStartList, resolveRuleSet } from '@fis-draw/draw-core'
import { describe, expect, it } from 'vitest'
import { verifyInBrowser } from '../src/domain/verify'
import { athleteRows, sampleDraw } from './support/fixtures'

describe('verifyInBrowser with witnessed dice', () => {
  it('passes every check on a genuine dice draw', () => {
    const checks = verifyInBrowser(sampleDraw({ source: 'dice' }))
    expect(checks.map((c) => c.label)).toContain('Randomness comes from the dice')
    expect(checks.every((c) => c.ok)).toBe(true)
  })

  it('catches dice that do not give the published randomness', () => {
    const d = sampleDraw({ source: 'dice' })
    d.details = { ...d.details, dice: '111111111111111' }
    expect(verifyInBrowser(d).find((c) => c.label === 'Randomness comes from the dice')!.ok).toBe(false)
  })

  it('treats a draw without randomness as not recomputable', () => {
    const d = sampleDraw()
    d.evidence.external.randomness = null
    expect(verifyInBrowser(d)).toEqual([{ label: 'Manual draw: no cryptographic evidence to recompute', ok: null }])
  })

  it('catches a changed start list and a changed rule set', () => {
    const d = sampleDraw()
    d.evidence.start_list = d.evidence.start_list.slice(1)
    d.rule_set = { ...d.rule_set, seeding_order: 'desc' }
    const byLabel = Object.fromEntries(verifyInBrowser(d).map((c) => [c.label, c.ok]))
    expect(byLabel['Start list hash']).toBe(false)
    expect(byLabel['Rule set hash']).toBe(false)
  })

  it('reports the engine error when the evidence cannot be drawn', () => {
    const d = sampleDraw()
    d.rule_set = resolveRuleSet({ tie_policy: 'reject' })
    d.evidence.start_list = normalizeStartList(athleteRows().map((a, i) => (i === 7 ? { ...a, fis_points: 21 } : a)))
    const check = verifyInBrowser(d).find((c) => c.label === 'Start order recomputed')!
    expect(check.ok).toBe(false)
    expect(check.detail).toMatch(/boundary of group 1/)
  })
})
