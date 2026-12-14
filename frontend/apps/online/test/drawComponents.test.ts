import { RouterLinkStub, flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import DrawEvidence from '../src/components/draw/DrawEvidence.vue'
import DrawStatusNotices from '../src/components/draw/DrawStatusNotices.vue'
import DrawVerification from '../src/components/draw/DrawVerification.vue'
import { QUICKNET_CHAIN, sampleDraw } from './support/fixtures'

const verifyDraw = vi.fn()
vi.mock('../src/api/draws', () => ({ verifyDraw: (id: string) => verifyDraw(id) }))

const global = { stubs: { RouterLink: RouterLinkStub } }

describe('DrawEvidence', () => {
  it('shows the drand round with a link to check it', () => {
    const draw = sampleDraw()
    const wrapper = mount(DrawEvidence, { props: { draw } })
    expect(wrapper.text()).toContain('START pressed at')
    expect(wrapper.text()).toContain('Round 42, published')
    expect(wrapper.find('a').attributes('href')).toBe(`https://api.drand.sh/${QUICKNET_CHAIN}/public/42`)
    expect(wrapper.text()).toContain('drand random value')
    expect(wrapper.text()).toContain(draw.evidence.seed!)
    expect(wrapper.text()).toContain('FIS-DRAW-v2')
  })

  it('labels dice randomness and has no drand round', () => {
    const wrapper = mount(DrawEvidence, { props: { draw: sampleDraw({ source: 'dice' }) } })
    expect(wrapper.text()).toContain('Dice random value')
    expect(wrapper.text()).toContain('SHA-256 of the dice rolls')
    expect(wrapper.text()).not.toContain('drand round')
  })

  it('explains the time of an offline and of a manual draw', () => {
    const offline = mount(DrawEvidence, { props: { draw: sampleDraw({ overrides: { source: 'offline', details: { laptop_draw_time: '2026-12-13T10:00:02Z' } } }) } })
    expect(offline.text()).toContain('Time of the press')
    expect(offline.text()).toContain('Laptop clock of the offline app. Not part of the seed.')
    const manual = mount(DrawEvidence, { props: { draw: sampleDraw({ overrides: { source: 'manual' } }) } })
    expect(manual.text()).toContain('Entered by the TD.')
  })
})

describe('DrawStatusNotices', () => {
  const mountWith = (overrides: Parameters<typeof sampleDraw>[0], mayConfirm = false, confirming = false) =>
    mount(DrawStatusNotices, { props: { draw: sampleDraw(overrides), mayConfirm, confirming }, global })

  it('shows nothing for a confirmed draw', () => {
    expect(mountWith({}).text()).toBe('')
  })

  it('asks the TD to confirm and emits confirm', async () => {
    const wrapper = mountWith({ overrides: { acknowledged: false } }, true)
    expect(wrapper.text()).toContain('Not confirmed yet.')
    await wrapper.find('button').trigger('click')
    expect(wrapper.emitted('confirm')).toHaveLength(1)
  })

  it('disables the button while confirming, and explains who may confirm', () => {
    expect(mountWith({ overrides: { acknowledged: false } }, true, true).find('button').attributes('disabled')).toBeDefined()
    const other = mountWith({ overrides: { acknowledged: false } }, false)
    expect(other.find('button').exists()).toBe(false)
    expect(other.text()).toContain('Only the official who made the draw, or an admin, can confirm it.')
  })

  it('links to the draw that superseded this one, and to the one it replaces', () => {
    const wrapper = mountWith({ overrides: { status: 'superseded', superseded_by: '01NEWDRAW00000000000XYZ123', supersedes_draw_id: '01OLD000000000000000OLD999', supersede_reason: 'Network lost' } })
    const links = wrapper.findAllComponents(RouterLinkStub)
    expect(links.map((link) => link.props('to'))).toEqual(['/draws/01NEWDRAW00000000000XYZ123', '/draws/01OLD000000000000000OLD999'])
    expect(wrapper.text()).toContain('Superseded.')
    expect(wrapper.text()).toContain('draw XYZ123')
    expect(wrapper.text()).toContain('Reason: Network lost')
  })

  it('shows the witnessed dice and the start list warnings', () => {
    const wrapper = mountWith({ source: 'dice', overrides: { warnings: [{ code: 'possible_duplicate_person', fis_codes: ['1', '2'], message: 'Same person?' }] } })
    expect(wrapper.text()).toContain('Witnessed dice.')
    expect(wrapper.text()).toContain('316254163254163')
    expect(wrapper.text()).toContain('Witnesses: Jury A, Jury B')
    expect(wrapper.text()).toContain('Same person?')
  })
})

describe('DrawVerification', () => {
  it('recomputes in the browser and shows the server answer', async () => {
    verifyDraw.mockResolvedValueOnce({ verified: true, level: 'full', checks: {}, note: 'All checks passed.' })
    const draw = sampleDraw()
    const wrapper = mount(DrawVerification, { props: { draw } })
    expect(wrapper.find('table').exists()).toBe(false)
    await wrapper.find('button').trigger('click')
    await flushPromises()
    expect(verifyDraw).toHaveBeenCalledWith(draw.id)
    const pills = wrapper.findAll('tbody .pill').map((pill) => pill.text())
    expect(pills).toEqual(['ok', 'ok', 'ok', 'ok', 'ok'])
    expect(wrapper.text()).toContain('verified')
    expect(wrapper.text()).toContain('All checks passed.')
  })

  it('marks failures, n/a for a manual draw and an unverifiable server answer', async () => {
    verifyDraw.mockResolvedValue({ verified: false, level: 'none', checks: {}, note: 'Manual draw.' })
    const tampered = sampleDraw()
    tampered.evidence.seed = '0'.repeat(64)
    const wrapper = mount(DrawVerification, { props: { draw: tampered } })
    await wrapper.find('button').trigger('click')
    await flushPromises()
    expect(wrapper.findAll('tbody .pill.bad').map((pill) => pill.text())).toContain('FAILED')
    expect(wrapper.text()).toContain('not verifiable')

    const manual = mount(DrawVerification, { props: { draw: sampleDraw({ overrides: { verification: 'manual' } }) } })
    await manual.find('button').trigger('click')
    await flushPromises()
    expect(manual.find('tbody .pill').text()).toBe('n/a')
  })
})
