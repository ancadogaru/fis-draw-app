import { normalizeStartList, resolveRuleSet } from '@fis-draw/draw-core'
import { describe, expect, it } from 'vitest'
import { verifyInBrowser } from '../src/domain/verify'
import { athleteRows, sampleDraw } from './support/fixtures'

describe('verifyInBrowser with witnessed dice', () => {
  it('passes every check on a genuine dice draw', () => {
    const checks = verifyInBrowser(sampleDraw({ source: 'dice' }))
    expect(checks.map((check) => check.label)).toContain('Randomness comes from the dice')
    expect(checks.every((check) => check.ok)).toBe(true)
  })

  it('catches dice that do not give the published randomness', () => {
    const draw = sampleDraw({ source: 'dice' })
    draw.details = { ...draw.details, dice: '111111111111111' }
    expect(verifyInBrowser(draw).find((check) => check.label === 'Randomness comes from the dice')!.ok).toBe(false)
  })

  it('treats a draw without randomness as not recomputable', () => {
    const draw = sampleDraw()
    draw.evidence.external.randomness = null
    expect(verifyInBrowser(draw)).toEqual([{ label: 'Manual draw: no cryptographic evidence to recompute', ok: null }])
  })

  it('catches a changed start list and a changed rule set', () => {
    const draw = sampleDraw()
    draw.evidence.start_list = draw.evidence.start_list.slice(1)
    draw.rule_set = { ...draw.rule_set, seeding_order: 'desc' }
    const byLabel = Object.fromEntries(verifyInBrowser(draw).map((check) => [check.label, check.ok]))
    expect(byLabel['Start list hash']).toBe(false)
    expect(byLabel['Rule set hash']).toBe(false)
  })

  it('reports the engine error when the evidence cannot be drawn', () => {
    const draw = sampleDraw()
    draw.rule_set = resolveRuleSet({ tie_policy: 'reject' })
    draw.evidence.start_list = normalizeStartList(athleteRows().map((athlete, index) => (index === 7 ? { ...athlete, fis_points: 21 } : athlete)))
    const check = verifyInBrowser(draw).find((candidate) => candidate.label === 'Start order recomputed')!
    expect(check.ok).toBe(false)
    expect(check.detail).toMatch(/boundary of group 1/)
  })
})
