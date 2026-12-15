import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { reloadOnStaleBuild } from '../src/router/reloadOnStaleBuild'

const assign = vi.fn()

function routerWithPage(load: () => Promise<unknown>) {
  const router = createRouter({
    history: createMemoryHistory('/app/'),
    routes: [
      { path: '/draws', component: { template: '<p />' } },
      { path: '/operations', component: load },
    ],
  })
  reloadOnStaleBuild(router)
  return router
}

const missingChunk = () => Promise.reject(new TypeError('Failed to fetch dynamically imported module: /app/assets/OperationsView-old.js'))

beforeEach(() => {
  sessionStorage.clear()
  vi.stubGlobal('location', { assign })
})
afterEach(() => {
  vi.unstubAllGlobals()
  assign.mockReset()
})

describe('reloadOnStaleBuild', () => {
  it('loads the page in full when its file is gone after a rebuild', async () => {
    const router = routerWithPage(missingChunk)
    await router.push('/draws')
    await router.push('/operations').catch(() => {})
    expect(assign).toHaveBeenCalledWith('/app/operations')
  })

  it('reloads only once for the same page, so a missing file cannot loop', async () => {
    const router = routerWithPage(missingChunk)
    await router.push('/operations').catch(() => {})
    await router.push('/operations').catch(() => {})
    expect(assign).toHaveBeenCalledTimes(1)
  })

  it('leaves other errors alone', async () => {
    const router = routerWithPage(() => Promise.reject(new Error('boom')))
    await router.push('/operations').catch(() => {})
    expect(assign).not.toHaveBeenCalled()
  })
})
