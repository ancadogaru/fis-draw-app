import { RouterLinkStub, flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import StartOrderTable from '../src/components/StartOrderTable.vue'
import DrawEvidence from '../src/components/draw/DrawEvidence.vue'
import DrawStatusNotices from '../src/components/draw/DrawStatusNotices.vue'
import DrawVerification from '../src/components/draw/DrawVerification.vue'
import type { DrawAthlete } from '../src/types/draw'
import { QUICKNET_CHAIN, sampleDraw } from './support/fixtures'

const verifyDraw = vi.fn()
vi.mock('../src/api/draws', () => ({ verifyDraw: (id: string) => verifyDraw(id) }))

const global = { stubs: { RouterLink: RouterLinkStub } }

describe('StartOrderTable', () => {
  it('lists athletes by start order and marks where a new group starts', () => {
    const a = (start_order: number, group: number, rank: number | null): DrawAthlete =>
      ({ fis_code: String(start_order), name: 'N' + start_order, nation: 'AUT', birth_year: 2000, start_order, group, position_in_group: 1, rank })
    const w = mount(StartOrderTable, { props: { athletes: [a(3, 2, null), a(1, 1, 2), a(2, 1, 1)] } })
    const rows = w.findAll('tbody tr')
    expect(rows.map((r) => r.find('td').text())).toEqual(['1', '2', '3'])
    expect(rows.map((r) => r.classes('group-start'))).toEqual([false, false, true])
    expect(rows[2]!.findAll('td').at(-1)!.text()).toBe('–')
  })
})

describe('DrawEvidence', () => {
  it('shows the drand round with a link to check it', () => {
    const d = sampleDraw()
    const w = mount(DrawEvidence, { props: { d } })
    expect(w.text()).toContain('START pressed at')
    expect(w.text()).toContain('Round 42, published')
    expect(w.find('a').attributes('href')).toBe(`https://api.drand.sh/${QUICKNET_CHAIN}/public/42`)
    expect(w.text()).toContain('drand random value')
    expect(w.text()).toContain(d.evidence.seed!)
    expect(w.text()).toContain('FIS-DRAW-v2')
  })

  it('labels dice randomness and has no drand round', () => {
    const w = mount(DrawEvidence, { props: { d: sampleDraw({ source: 'dice' }) } })
    expect(w.text()).toContain('Dice random value')
    expect(w.text()).toContain('SHA-256 of the dice rolls')
    expect(w.text()).not.toContain('drand round')
  })

  it('explains the time of an offline and of a manual draw', () => {
    const offline = mount(DrawEvidence, { props: { d: sampleDraw({ overrides: { source: 'offline', details: { laptop_draw_time: '2026-12-13T10:00:02Z' } } }) } })
    expect(offline.text()).toContain('Official time of the press')
    expect(offline.text()).toContain('Typed by the TD. Laptop clock:')
    const manual = mount(DrawEvidence, { props: { d: sampleDraw({ overrides: { source: 'manual' } }) } })
    expect(manual.text()).toContain('Entered by the TD.')
  })
})

describe('DrawStatusNotices', () => {
  const mountWith = (overrides: Parameters<typeof sampleDraw>[0], mayConfirm = false, confirming = false) =>
    mount(DrawStatusNotices, { props: { d: sampleDraw(overrides), mayConfirm, confirming }, global })

  it('shows nothing for a confirmed draw', () => {
    expect(mountWith({}).text()).toBe('')
  })

  it('asks the TD to confirm and emits confirm', async () => {
    const w = mountWith({ overrides: { acknowledged: false } }, true)
    expect(w.text()).toContain('Not confirmed yet.')
    await w.find('button').trigger('click')
    expect(w.emitted('confirm')).toHaveLength(1)
  })

  it('disables the button while confirming, and explains who may confirm', () => {
    expect(mountWith({ overrides: { acknowledged: false } }, true, true).find('button').attributes('disabled')).toBeDefined()
    const other = mountWith({ overrides: { acknowledged: false } }, false)
    expect(other.find('button').exists()).toBe(false)
    expect(other.text()).toContain('Only the official who made the draw, or an admin, can confirm it.')
  })

  it('links to the draw that superseded this one, and to the one it replaces', () => {
    const w = mountWith({ overrides: { status: 'superseded', superseded_by: '01NEWDRAW00000000000XYZ123', supersedes_draw_id: '01OLD000000000000000OLD999', supersede_reason: 'Network lost' } })
    const links = w.findAllComponents(RouterLinkStub)
    expect(links.map((l) => l.props('to'))).toEqual(['/draws/01NEWDRAW00000000000XYZ123', '/draws/01OLD000000000000000OLD999'])
    expect(w.text()).toContain('Superseded.')
    expect(w.text()).toContain('draw XYZ123')
    expect(w.text()).toContain('Reason: Network lost')
  })

  it('shows the witnessed dice and the start list warnings', () => {
    const w = mountWith({ source: 'dice', overrides: { warnings: [{ code: 'possible_duplicate_person', fis_codes: ['1', '2'], message: 'Same person?' }] } })
    expect(w.text()).toContain('Witnessed dice.')
    expect(w.text()).toContain('316254163254163')
    expect(w.text()).toContain('Witnesses: Jury A, Jury B')
    expect(w.text()).toContain('Same person?')
  })
})

describe('DrawVerification', () => {
  it('recomputes in the browser and shows the server answer', async () => {
    verifyDraw.mockResolvedValueOnce({ verified: true, level: 'full', checks: {}, note: 'All checks passed.' })
    const d = sampleDraw()
    const w = mount(DrawVerification, { props: { d } })
    expect(w.find('table').exists()).toBe(false)
    await w.find('button').trigger('click')
    await flushPromises()
    expect(verifyDraw).toHaveBeenCalledWith(d.id)
    const pills = w.findAll('tbody .pill').map((p) => p.text())
    expect(pills).toEqual(['ok', 'ok', 'ok', 'ok', 'ok'])
    expect(w.text()).toContain('verified')
    expect(w.text()).toContain('All checks passed.')
  })

  it('marks failures, n/a for a manual draw and an unverifiable server answer', async () => {
    verifyDraw.mockResolvedValue({ verified: false, level: 'none', checks: {}, note: 'Manual draw.' })
    const tampered = sampleDraw()
    tampered.evidence.seed = '0'.repeat(64)
    const w = mount(DrawVerification, { props: { d: tampered } })
    await w.find('button').trigger('click')
    await flushPromises()
    expect(w.findAll('tbody .pill.bad').map((p) => p.text())).toContain('FAILED')
    expect(w.text()).toContain('not verifiable')

    const manual = mount(DrawVerification, { props: { d: sampleDraw({ overrides: { verification: 'manual' } }) } })
    await manual.find('button').trigger('click')
    await flushPromises()
    expect(manual.find('tbody .pill').text()).toBe('n/a')
  })
})
