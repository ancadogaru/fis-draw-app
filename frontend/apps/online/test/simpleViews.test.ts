import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import type { Component } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '../src/api/http'
import { session, signIn, signOut } from '../src/stores/auth'
import DrawListView from '../src/views/DrawListView.vue'
import DrawView from '../src/views/DrawView.vue'
import LoginView from '../src/views/LoginView.vue'
import OperationsView from '../src/views/OperationsView.vue'
import { admin, official, sampleDraw } from './support/fixtures'
import { testRouter } from './support/router'

const api = vi.hoisted(() => ({
  listDraws: vi.fn(), getDraw: vi.fn(), acknowledgeDraw: vi.fn(), verifyDraw: vi.fn(),
  login: vi.fn(), logout: vi.fn(),
  getOperations: vi.fn(), listAuditEvents: vi.fn(), listAuditActors: vi.fn(),
}))
vi.mock('../src/api/draws', () => ({ listDraws: api.listDraws, getDraw: api.getDraw, acknowledgeDraw: api.acknowledgeDraw, verifyDraw: api.verifyDraw }))
vi.mock('../src/api/auth', () => ({ login: api.login, logout: api.logout }))
vi.mock('../src/api/operations', () => ({ getOperations: api.getOperations, listAuditEvents: api.listAuditEvents, listAuditActors: api.listAuditActors }))

beforeEach(() => {
  Object.values(api).forEach((mock) => mock.mockReset())
  signOut()
})
afterEach(() => signOut())

async function mountAt(component: Component, path = '/', props: Record<string, unknown> = {}) {
  const router = await testRouter(path)
  const wrapper: VueWrapper = mount(component, { props, global: { plugins: [router] } })
  await flushPromises()
  return { w: wrapper, router }
}

describe('DrawListView', () => {
  const row = (over = {}) => ({
    id: '01JLIST000000000000000ROW001', mode: 'official', source: 'automatic', status: 'completed', acknowledged: true,
    verification: 'reproducible', competition: { name: 'Slalom', codex: '0042', date: '2026-12-20' },
    created_at: '2026-12-13T10:00:00Z', drawn_at: null, athletes: 12, ...over,
  })

  it('lists the draws with their state', async () => {
    api.listDraws.mockResolvedValue([
      row(),
      row({ id: '01JLIST000000000000000ROW002', competition: null, mode: 'test', acknowledged: false, verification: 'witnessed_dice' }),
      row({ id: '01JLIST000000000000000ROW003', status: 'superseded', acknowledged: false }),
    ])
    const { w } = await mountAt(DrawListView)
    expect(api.listDraws).toHaveBeenCalledWith('')
    const rows = w.findAll('tbody tr')
    expect(rows).toHaveLength(3)
    expect(rows[0]!.text()).toContain('Slalom')
    expect(rows[0]!.text()).toContain('reproducible (public beacon)')
    expect(rows[1]!.text()).toContain('Draw ROW002')
    expect(rows[1]!.text()).toContain('test')
    expect(rows[1]!.text()).toContain('not confirmed')
    expect(rows[1]!.text()).toContain('witnessed dice')
    expect(rows[2]!.find('.pill.bad').text()).toBe('superseded')
    expect(rows[2]!.text()).not.toContain('not confirmed') // only a completed draw waits for confirmation
    expect(rows[0]!.find('a').attributes('href')).toBe('/draws/01JLIST000000000000000ROW001')
  })

  it('filters by codex', async () => {
    api.listDraws.mockResolvedValue([])
    const { w } = await mountAt(DrawListView)
    expect(w.text()).toContain('No draws yet.')
    await w.find('input').setValue('0042')
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(api.listDraws).toHaveBeenLastCalledWith('0042')
  })

  it('shows a load error', async () => {
    api.listDraws.mockRejectedValue(new Error('Server down'))
    const { w } = await mountAt(DrawListView)
    expect(w.find('.notice.bad').text()).toBe('Server down')
  })
})

describe('DrawView', () => {
  it('shows the draw, its groups and its start order', async () => {
    const draw = sampleDraw()
    api.getDraw.mockResolvedValue(draw)
    const { w } = await mountAt(DrawView, '/', { id: draw.id })
    expect(api.getDraw).toHaveBeenCalledWith(draw.id)
    expect(w.find('h1').text()).toBe("Men's Giant Slalom")
    expect(w.text()).toContain('Group 1: ranks 1–7')
    expect(w.findAll('h2').map((heading) => heading.text())).toEqual(['Start order', 'Check this draw', 'Evidence'])
    expect(w.find('tbody tr').exists()).toBe(true)
  })

  it('titles a draw without a competition by its id and marks a test draw', async () => {
    api.getDraw.mockResolvedValue(sampleDraw({ overrides: { competition: null, mode: 'test' } }))
    const { w } = await mountAt(DrawView, '/', { id: '01JDRAW0000000000000ABCDEF' })
    expect(w.find('h1').text()).toBe('Draw ABCDEF test draw')
  })

  it('explains a 404: missing, or not confirmed yet', async () => {
    api.getDraw.mockRejectedValue(new ApiError(404, 'Not found'))
    const { w } = await mountAt(DrawView, '/', { id: 'x' })
    expect(w.find('.notice.bad').text()).toContain('not public yet')
    api.getDraw.mockRejectedValue(new ApiError(500, 'Server error'))
    const other = await mountAt(DrawView, '/', { id: 'x' })
    expect(other.w.find('.notice.bad').text()).toBe('Server error')
  })

  it('lets the official confirm an unconfirmed draw', async () => {
    signIn('t', official, null)
    const draw = sampleDraw({ overrides: { acknowledged: false } })
    api.getDraw.mockResolvedValue(draw)
    api.acknowledgeDraw.mockResolvedValue({ ...draw, acknowledged: true })
    const { w } = await mountAt(DrawView, '/', { id: draw.id })
    const confirm = w.findAll('button').find((found) => found.text().includes('confirm'))!
    await confirm.trigger('click')
    await flushPromises()
    expect(api.acknowledgeDraw).toHaveBeenCalledWith(draw.id)
    expect(w.text()).not.toContain('Not confirmed yet.')
  })

  it('reloads and shows the error when confirming fails', async () => {
    signIn('t', official, null)
    const draw = sampleDraw({ overrides: { acknowledged: false } })
    api.getDraw.mockResolvedValue(draw)
    api.acknowledgeDraw.mockRejectedValue(new ApiError(403, 'Only the official who drew may confirm.'))
    const { w } = await mountAt(DrawView, '/', { id: draw.id })
    await w.findAll('button').find((found) => found.text().includes('confirm'))!.trigger('click')
    await flushPromises()
    expect(api.getDraw).toHaveBeenCalledTimes(2)
    expect(w.text()).toContain('Not confirmed yet.')
  })

  it('does not offer to confirm to someone who is not signed in', async () => {
    api.getDraw.mockResolvedValue(sampleDraw({ overrides: { acknowledged: false } }))
    const { w } = await mountAt(DrawView, '/', { id: 'x' })
    expect(w.findAll('button').some((found) => found.text().includes('confirm'))).toBe(false)
  })

  it('prints, and loads again when the id changes', async () => {
    const print = vi.spyOn(window, 'print').mockImplementation(() => undefined)
    api.getDraw.mockResolvedValue(sampleDraw())
    const { w } = await mountAt(DrawView, '/', { id: 'a' })
    await w.findAll('button').find((found) => found.text() === 'Print')!.trigger('click')
    expect(print).toHaveBeenCalledOnce()
    await w.setProps({ id: 'b' })
    await flushPromises()
    expect(api.getDraw).toHaveBeenLastCalledWith('b')
  })
})

describe('LoginView', () => {
  async function fill(wrapper: VueWrapper) {
    await wrapper.find('#email').setValue('td@example.org')
    await wrapper.find('#password').setValue('secret')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
  }

  it('signs in and goes to the page that asked for it', async () => {
    api.login.mockResolvedValue({ token: 'tok', expires_at: null, user: official })
    const { w, router } = await mountAt(LoginView, '/login?next=/draws/new')
    await fill(w)
    expect(api.login).toHaveBeenCalledWith('td@example.org', 'secret')
    expect(session.token).toBe('tok')
    expect(router.currentRoute.value.fullPath).toBe('/draws/new')
  })

  it('goes to the draw list by default', async () => {
    api.login.mockResolvedValue({ token: 'tok', expires_at: null, user: official })
    const { w, router } = await mountAt(LoginView, '/login')
    await fill(w)
    expect(router.currentRoute.value.fullPath).toBe('/draws')
  })

  it('shows why signing in failed', async () => {
    api.login.mockRejectedValue(new ApiError(422, 'These credentials do not match our records.'))
    const { w, router } = await mountAt(LoginView, '/login')
    await fill(w)
    expect(w.find('.notice.bad').text()).toBe('These credentials do not match our records.')
    expect(session.token).toBeNull()
    expect(router.currentRoute.value.fullPath).toBe('/login')
    expect(w.find('button').attributes('disabled')).toBeUndefined()

    api.login.mockRejectedValue('offline')
    await fill(w)
    expect(w.find('.notice.bad').text()).toBe('offline')
  })
})

describe('OperationsView', () => {
  const report = {
    incidents: [
      { id: 1, severity: 'critical', opened_at: '2026-12-13T09:00:00Z', resolved_at: null, last_error: 'drand timeout', monitor: { name: 'drand' } },
      { id: 2, severity: 'warning', opened_at: '2026-12-12T09:00:00Z', resolved_at: '2026-12-12T09:05:00Z', last_error: 'slow', monitor: { name: 'db' } },
    ],
    draw_failures: [{ id: 'f1', occurred_at: '2026-12-13T09:00:00Z', stage: 'beacon', mode: 'official', message: 'drand unreachable' }],
    spool_lines: 3,
    audit: { events: 120, head: 'abc', first_broken_row: null },
  }

  beforeEach(() => {
    signIn('t', admin, null)
    api.listAuditActors.mockResolvedValue([])
    api.listAuditEvents.mockResolvedValue({ data: [], meta: { page: 1, last_page: 1, per_page: 25, total: 0 } })
  })

  it('shows the audit state, incidents and failures', async () => {
    api.getOperations.mockResolvedValue(report)
    const { w } = await mountAt(OperationsView)
    expect(w.text()).toContain('120 events')
    expect(w.find('.pill.ok').text()).toBe('chain intact')
    expect(w.text()).toContain('failure spool: 3 lines')
    const text = w.text()
    expect(text).toContain('drand timeout')
    expect(text).toContain('open')
    expect(text).toContain('drand unreachable')
  })

  it('warns when the audit chain is broken, and says None for empty tables', async () => {
    api.getOperations.mockResolvedValue({ ...report, incidents: [], draw_failures: [], audit: { events: 5, head: null, first_broken_row: 4 } })
    const { w } = await mountAt(OperationsView)
    expect(w.find('.pill.bad').text()).toBe('chain broken at row 4')
    expect(w.findAll('td.muted').map((cell) => cell.text())).toEqual(['No events.', 'None.', 'None.'])
  })

  it('shows a load error', async () => {
    api.getOperations.mockRejectedValue(new ApiError(403, 'Forbidden.'))
    const { w } = await mountAt(OperationsView)
    expect(w.find('.notice.bad').text()).toBe('Forbidden.')
  })
})
