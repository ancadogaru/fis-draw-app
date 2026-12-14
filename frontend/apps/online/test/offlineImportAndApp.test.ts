import { sealExport, type OfflineExport } from '@fis-draw/draw-core'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import App from '../src/App.vue'
import AuditTrail from '../src/components/AuditTrail.vue'
import { session, signIn, signOut } from '../src/stores/auth'
import OfflineImportView from '../src/views/OfflineImportView.vue'
import { admin, official, viewer } from './support/fixtures'
import { testRouter } from './support/router'

const api = vi.hoisted(() => ({ importOfflineDraw: vi.fn(), logout: vi.fn(), listAuditEvents: vi.fn(), listAuditActors: vi.fn() }))
vi.mock('../src/api/draws', () => ({ importOfflineDraw: api.importOfflineDraw }))
vi.mock('../src/api/auth', () => ({ logout: api.logout }))
vi.mock('../src/api/operations', () => ({ listAuditEvents: api.listAuditEvents, listAuditActors: api.listAuditActors }))

beforeEach(() => {
  Object.values(api).forEach((f) => f.mockReset())
  signOut()
})
afterEach(() => signOut())

const sealed = sealExport({
  format: 'fis-draw-offline/2', operator: 'TD', competition: { name: 'Slalom', codex: '0042', date: '2026-12-20' },
  start_list: [{ fis_code: '1' }, { fis_code: '2' }], official_draw_time: '2026-12-20T09:00:00+01:00',
} as unknown as Omit<OfflineExport, 'export_hash'>)

/** jsdom's File has no text(), which every browser has: add it. */
function jsonFile(content: string, name = 'draw.fisdraw.json') {
  return Object.assign(new File([content], name, { type: 'application/json' }), { text: async () => content })
}

/** jsdom file inputs cannot be set by value: define the files list, then fire change. */
async function choose(input: ReturnType<VueWrapper['find']>, file: File | null) {
  Object.defineProperty(input.element, 'files', { value: file ? [file] : [], configurable: true })
  await input.trigger('change')
  await flushPromises()
}

async function mountImport() {
  const router = await testRouter('/draws/import')
  const w = mount(OfflineImportView, { global: { plugins: [router] } })
  return { w, router, importButton: () => w.findAll('button').find((b) => b.text() === 'Import')! }
}

describe('OfflineImportView', () => {
  it('checks the export in the browser and imports it', async () => {
    signIn('t', official, null)
    api.importOfflineDraw.mockResolvedValue({ id: 'OFF1' })
    const { w, router, importButton } = await mountImport()
    expect(importButton().attributes('disabled')).toBeDefined()
    const [exportInput, protocolInput] = w.findAll('input[type=file]')
    const exportFile = jsonFile(JSON.stringify(sealed))
    await choose(exportInput!, exportFile)
    expect(w.find('.notice.ok').text()).toBe('The file is unchanged since export.')
    expect(w.text()).toContain('Slalom 0042 2026-12-20 · 2 athletes · official time 2026-12-20T09:00:00+01:00')
    const scan = new File(['%PDF'], 'protocol.pdf', { type: 'application/pdf' })
    await choose(protocolInput!, scan)
    expect(w.text()).not.toContain('Admin only')
    await importButton().trigger('click')
    await flushPromises()
    expect(api.importOfflineDraw).toHaveBeenCalledWith({ exportFile, protocol: scan, supersedeReason: '' })
    expect(router.currentRoute.value.fullPath).toBe('/draws/OFF1')
  })

  it('refuses a file changed after export, and one that is not JSON', async () => {
    const { w, importButton } = await mountImport()
    const input = w.find('input[type=file]')
    await choose(input, jsonFile(JSON.stringify({ ...sealed, operator: 'Someone else' })))
    expect(w.find('.notice.bad').text()).toBe('The file was changed after export. It will be refused.')
    expect(importButton().attributes('disabled')).toBeDefined()
    await choose(input, jsonFile('not json'))
    expect(w.find('.notice.bad').text()).toBe('This is not a readable export file.')
    expect(importButton().attributes('disabled')).toBeDefined()
    await choose(input, null)
    expect(w.find('.notice').exists()).toBe(false)
  })

  it('lets an admin give a reason to replace a confirmed draw, and shows a refusal', async () => {
    signIn('t', admin, null)
    api.importOfflineDraw.mockRejectedValue(new Error('The online draw is confirmed. Give a reason.'))
    const { w, router, importButton } = await mountImport()
    await choose(w.find('input[type=file]'), jsonFile(JSON.stringify(sealed)))
    await w.find('input[placeholder="Leave empty unless asked"]').setValue('TD asked by phone')
    await importButton().trigger('click')
    await flushPromises()
    expect(api.importOfflineDraw.mock.calls[0]![0]).toMatchObject({ protocol: null, supersedeReason: 'TD asked by phone' })
    expect(w.find('.notice.bad').text()).toBe('The online draw is confirmed. Give a reason.')
    expect(router.currentRoute.value.fullPath).toBe('/draws/import')
  })
})

describe('App header', () => {
  async function mountApp(at = '/draws') {
    const router = await testRouter(at, [{ path: '/bare', meta: { bare: true } }])
    const w = mount(App, { global: { plugins: [router] } })
    await flushPromises()
    return { w, router, links: () => w.findAll('header a').map((a) => a.text()) }
  }

  it.each([
    ['signed out', null, ['Draws', 'Sign in']],
    ['a viewer', viewer, ['Draws', 'Sign out']],
    ['an official', official, ['Draws', 'New draw', 'Import offline draw', 'Sign out']],
    ['an admin', admin, ['Draws', 'New draw', 'Import offline draw', 'Operations', 'Sign out']],
  ] as const)('shows the links for %s', async (_who, user, expected) => {
    if (user) signIn('t', user, null)
    const { links, w } = await mountApp()
    expect(links()).toEqual(expected)
    if (user) expect(w.find('header').text()).toContain(`${user.name} (${user.role})`)
  })

  it('signs out even when revoking the token fails', async () => {
    signIn('t', official, null)
    api.logout.mockRejectedValue(new Error('offline'))
    const { w, router } = await mountApp()
    await w.findAll('header a').find((a) => a.text() === 'Sign out')!.trigger('click')
    await flushPromises()
    expect(api.logout).toHaveBeenCalledOnce()
    expect(session.token).toBeNull()
    expect(router.currentRoute.value.fullPath).toBe('/login')
  })

  it('hides the header on a bare page', async () => {
    const { w } = await mountApp('/bare')
    expect(w.find('header').exists()).toBe(false)
    expect(w.find('main').exists()).toBe(false)
  })
})

describe('AuditTrail errors', () => {
  it('still loads the events when the actor list fails, and shows a page error', async () => {
    api.listAuditActors.mockRejectedValue(new Error('nope'))
    api.listAuditEvents.mockRejectedValueOnce(new Error('Audit unavailable.'))
    const w = mount(AuditTrail)
    await flushPromises()
    expect(w.findAll('option').map((o) => o.text())).toEqual(['Everyone'])
    expect(w.find('.notice.bad').text()).toBe('Audit unavailable.')
    expect(w.find('table').exists()).toBe(false)
  })

  it('says when there are no events and hides the pager', async () => {
    api.listAuditActors.mockResolvedValue([])
    api.listAuditEvents.mockResolvedValue({ data: [], meta: { page: 1, last_page: 1, per_page: 25, total: 0 } })
    const w = mount(AuditTrail)
    await flushPromises()
    expect(w.find('td.muted').text()).toBe('No events.')
    expect(w.find('[data-test=page]').exists()).toBe(false)
  })

  it('shows system for an event without an actor', async () => {
    api.listAuditActors.mockResolvedValue([])
    api.listAuditEvents.mockResolvedValue({ data: [{ id: 1, occurred_at: '2026-12-13T10:00:00Z', action: 'audit.anchor', actor_label: null, subject_id: null }], meta: { page: 1, last_page: 1, per_page: 25, total: 1 } })
    const w = mount(AuditTrail)
    await flushPromises()
    expect(w.find('tbody tr').text()).toContain('system')
  })
})
