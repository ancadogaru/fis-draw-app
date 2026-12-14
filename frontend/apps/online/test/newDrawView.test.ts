import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '../src/api/http'
import { StorageKey } from '../src/storage/keys'
import { loadPending } from '../src/storage/pendingRequests'
import NewDrawView from '../src/views/NewDrawView.vue'
import { athleteRows } from './support/fixtures'
import { testRouter } from './support/router'

const api = vi.hoisted(() => ({
  listRuleSets: vi.fn(), listAthletes: vi.fn(), createDraw: vi.fn(), createDrawWithDice: vi.fn(), newIdempotencyKey: vi.fn(),
}))
vi.mock('../src/api/catalog', () => ({ listRuleSets: api.listRuleSets, listAthletes: api.listAthletes }))
vi.mock('../src/api/draws', () => ({ createDraw: api.createDraw, createDrawWithDice: api.createDrawWithDice, newIdempotencyKey: api.newIdempotencyKey }))

const ruleSets = [
  { id: 7, key: 'reject', version: 2, name: 'Refuse ties', sector: null, discipline: null, definition: { tie_policy: 'reject' }, is_example: true },
  { id: 8, key: 'wcsl', version: 1, name: 'World Cup points', sector: null, discipline: null, definition: { seeding_field: 'wc_points', seeding_order: 'desc' }, is_example: true },
]
const CSV = 'fis_code;name;nation;birth_year;fis_points\n' + athleteRows(10).map((athlete) => [athlete.fis_code, athlete.name, athlete.nation, athlete.birth_year, athlete.fis_points].join(';')).join('\n')
const offer = { failure_id: 'f-1', expires_at: '2026-12-14T18:00:00Z', dice_rolls: 15, dice_faces: 6 }

let keyN = 0
beforeEach(() => {
  localStorage.clear()
  Object.values(api).forEach((mock) => mock.mockReset())
  api.listRuleSets.mockResolvedValue(ruleSets)
  api.newIdempotencyKey.mockImplementation(() => `web-${++keyN}`)
})
afterEach(() => vi.useRealTimers())

async function setup() {
  const router = await testRouter('/draws/new')
  const wrapper = mount(NewDrawView, { global: { plugins: [router] } })
  await flushPromises()
  return { w: wrapper, router }
}

const button = (wrapper: VueWrapper, text: string) => wrapper.findAll('button').find((found) => found.text() === text)!

async function pasteList(wrapper: VueWrapper, csv = CSV) {
  await wrapper.find('textarea').setValue(csv)
  await button(wrapper, 'Use pasted list').trigger('click')
}

async function start(wrapper: VueWrapper) {
  await button(wrapper, 'START').trigger('click')
  await flushPromises()
}

describe('NewDrawView: the start list', () => {
  it('loads the rule sets and starts with START disabled', async () => {
    const { w } = await setup()
    expect(api.listRuleSets).toHaveBeenCalledOnce()
    expect(w.findAll('option').map((option) => option.text())).toContain('Refuse ties (v2)')
    expect(w.text()).toContain('Start list (0 athletes)')
    expect(button(w, 'START').attributes('disabled')).toBeDefined()
    expect(w.text()).toContain('Seeding by fis_points (asc), ties: fis.')
  })

  it('uses a pasted list', async () => {
    const { w } = await setup()
    await pasteList(w)
    expect(w.text()).toContain('Start list (10 athletes)')
    expect(w.findAll('table tbody tr')).toHaveLength(10)
    expect(button(w, 'START').attributes('disabled')).toBeUndefined()
  })

  it('shows the errors of a bad paste and keeps the list it had', async () => {
    const { w } = await setup()
    await pasteList(w)
    await pasteList(w, 'fis_code,name\n1,A')
    expect(w.findAll('.notice.bad').map((notice) => notice.text())).toEqual(['Header must include nation.', 'Header must include birth_year.'])
    expect(w.text()).toContain('Start list (10 athletes)')
  })

  it('loads the example athletes without the catalog-only fields', async () => {
    api.listAthletes.mockResolvedValue(athleteRows(3).map((athlete) => ({ ...athlete, gender: 'M', sector: 'AL' })))
    const { w } = await setup()
    await button(w, 'Load the example athletes').trigger('click')
    await flushPromises()
    expect(w.text()).toContain('Start list (3 athletes)')
    expect(w.text()).not.toContain('AL')
  })

  it('warns about a possible duplicate person without blocking', async () => {
    const { w } = await setup()
    await pasteList(w, 'fis_code;name;nation;birth_year\n1;Same Name;AUT;2000\n2;Same Name;AUT;2000')
    expect(w.find('.notice.warn').text()).toContain('FIS codes 1, 2 have the same name')
    expect(button(w, 'START').attributes('disabled')).toBeUndefined()
  })

  it('refuses before sending a list the rules cannot draw', async () => {
    const { w } = await setup()
    await pasteList(w, CSV.replace('6540008;Athlete 7;AUT;1999;24', '6540008;Athlete 7;AUT;1999;21'))
    await w.findAll('select')[1]!.setValue(7)
    expect(w.text()).toContain('ties: reject')
    expect(w.find('.notice.bad').text()).toMatch(/^This list cannot be drawn with these rules: .*boundary of group 1/)
    expect(button(w, 'START').attributes('disabled')).toBeDefined()
  })

  it('refuses a list with the same FIS code twice', async () => {
    const { w } = await setup()
    await pasteList(w, 'fis_code;name;nation;birth_year\n1;A;AUT;2000\n1;B;AUT;2001')
    expect(w.find('.notice.bad').text()).toContain('FIS code 1 appears more than once')
  })
})

describe('NewDrawView: drawing', () => {
  it('sends the draw with a remembered key and opens it', async () => {
    api.createDraw.mockImplementation(async () => {
      expect(loadPending().map((request) => request.key)).toEqual(['web-' + keyN]) // remembered before the answer
      return { id: 'D1' }
    })
    const { w, router } = await setup()
    await w.findAll('input')[0]!.setValue('Slalom')
    await w.findAll('input')[1]!.setValue('0042')
    await w.findAll('select')[0]!.setValue('official')
    await w.findAll('select')[1]!.setValue(8)
    await pasteList(w)
    await start(w)
    const [body, key] = api.createDraw.mock.calls[0]!
    expect(key).toBe('web-' + keyN)
    expect(body).toMatchObject({ mode: 'official', competition: { name: 'Slalom', codex: '0042' }, rule_set_id: 8 })
    expect(body.athletes).toHaveLength(10)
    expect(loadPending()).toEqual([])
    expect(router.currentRoute.value.fullPath).toBe('/draws/D1')
  })

  it('leaves out an empty competition and the default rule set', async () => {
    api.createDraw.mockResolvedValue({ id: 'D2' })
    const { w } = await setup()
    await pasteList(w)
    await start(w)
    const body = api.createDraw.mock.calls[0]![0]
    expect(body).toEqual({ athletes: expect.any(Array), mode: 'test' })
  })

  it('keeps the request after no answer, and resends it with the same key', async () => {
    api.createDraw.mockRejectedValueOnce(new ApiError(0, 'No answer'))
    const { w, router } = await setup()
    await pasteList(w)
    await start(w)
    expect(w.text()).toContain('The draw may already be stored. Retry')
    expect(w.text()).toContain('Unfinished request: Draw: 10 athletes')
    expect(w.text()).toContain('Button pressed at') // the clock stays stopped: the draw may exist

    api.createDraw.mockResolvedValueOnce({ id: 'D3' })
    await button(w, 'Resend').trigger('click')
    await flushPromises()
    expect(api.createDraw.mock.calls[1]![1]).toBe(api.createDraw.mock.calls[0]![1])
    expect(router.currentRoute.value.fullPath).toBe('/draws/D3')
    expect(loadPending()).toEqual([])
  })

  it('shows a request left over from before a reload, and can discard it', async () => {
    localStorage.setItem(StorageKey.PendingRequests, JSON.stringify([{ key: 'web-old', path: '/draws', body: {}, startedAt: '2026-12-13T10:00:00Z', label: 'Draw: Slalom' }]))
    const { w } = await setup()
    expect(w.text()).toContain('Unfinished request: Draw: Slalom')
    await button(w, 'Discard').trigger('click')
    expect(w.text()).not.toContain('Unfinished request')
    expect(loadPending()).toEqual([])
  })

  it('forgets a refused request and runs the clock again', async () => {
    api.createDraw.mockRejectedValueOnce(new ApiError(422, 'The start list is invalid.'))
    const { w } = await setup()
    await pasteList(w)
    await start(w)
    expect(w.text()).toContain('The start list is invalid.')
    expect(w.text()).not.toContain('Unfinished request')
    expect(w.text()).toContain('Time of day')
    expect(loadPending()).toEqual([])
    expect(w.text()).not.toContain('Draw with dice instead')
  })
})

describe('NewDrawView: dice when the beacon is down', () => {
  async function failOver() {
    api.createDraw.mockRejectedValueOnce(new ApiError(503, 'The randomness beacon is unreachable.', { failure_id: 'f-1', dice_fallback: offer }))
    const setupResult = await setup()
    await pasteList(setupResult.w)
    await start(setupResult.w)
    return setupResult
  }

  async function fillDice(wrapper: VueWrapper, option: { dice?: string; again?: string; reason?: string; witnesses?: string } = {}) {
    const panel = wrapper.find('section.card.notice.warn')
    const inputs = panel.findAll('input')
    await inputs[0]!.setValue(option.dice ?? '31625 41632 54163')
    await inputs[1]!.setValue(option.again ?? '316254163254163')
    await inputs[2]!.setValue(option.reason ?? '  drand unreachable at the meeting  ')
    await panel.find('textarea').setValue(option.witnesses ?? 'Jury A\n\n  Jury B  \n')
  }

  it('offers the dice panel with the server numbers', async () => {
    const { w } = await failOver()
    expect(w.text()).toContain('Draw with dice instead')
    expect(w.text()).toContain('Roll an ordinary 6-sided die 15 times')
    expect(button(w, 'Draw with these dice').attributes('disabled')).toBeDefined()
  })

  it.each([
    ['too few rolls', { dice: '31625', again: '31625' }],
    ['a 7 on a six-sided die', { dice: '316254163254167', again: '316254163254167' }],
    ['a typo in the second entry', { again: '316254163254164' }],
    ['no witness', { witnesses: '  \n ' }],
    ['a short reason', { reason: 'down' }],
  ])('keeps the button off with %s', async (_why, option) => {
    const { w } = await failOver()
    await fillDice(w, option)
    expect(button(w, 'Draw with these dice').attributes('disabled')).toBeDefined()
  })

  it('draws with the dice, the witnesses and the trimmed reason', async () => {
    api.createDrawWithDice.mockResolvedValue({ id: 'DICE1' })
    const { w, router } = await failOver()
    await fillDice(w)
    await button(w, 'Draw with these dice').trigger('click')
    await flushPromises()
    const [body, entry] = api.createDrawWithDice.mock.calls[0]!
    expect(body).toEqual(api.createDraw.mock.calls[0]![0])
    expect(entry).toEqual({ failure_id: 'f-1', dice: '316254163254163', witnesses: ['Jury A', 'Jury B'], reason: 'drand unreachable at the meeting' })
    expect(router.currentRoute.value.fullPath).toBe('/draws/DICE1')
  })

  it('asks to send the same dice again after no answer, and shows a refusal as it is', async () => {
    api.createDrawWithDice.mockRejectedValueOnce(new ApiError(0, 'x'))
    const { w } = await failOver()
    await fillDice(w)
    await button(w, 'Draw with these dice').trigger('click')
    await flushPromises()
    expect(w.text()).toContain('Send the same dice again')

    api.createDrawWithDice.mockRejectedValueOnce(new ApiError(410, 'The offer has expired.'))
    await button(w, 'Draw with these dice').trigger('click')
    await flushPromises()
    expect(w.text()).toContain('The offer has expired.')
  })

  it('closes the dice panel when a new draw is started', async () => {
    const { w } = await failOver()
    api.createDraw.mockResolvedValueOnce({ id: 'D9' })
    await start(w)
    expect(w.text()).not.toContain('Draw with dice instead')
  })
})
