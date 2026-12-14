import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { JsonStorage } from '../src/storage/jsonStorage'
import { StorageKey } from '../src/storage/keys'
import { forget, loadPending, remember, type PendingRequest } from '../src/storage/pendingRequests'
import { admin, official, viewer } from './support/fixtures'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
})

describe('JsonStorage', () => {
  it('reads back what it wrote and forgets it on clear', () => {
    const storage = new JsonStorage<{ a: number[] }>('k', () => localStorage)
    expect(storage.read()).toBeNull()
    storage.write({ a: [1, 2] })
    expect(localStorage.getItem('k')).toBe('{"a":[1,2]}')
    expect(storage.read()).toEqual({ a: [1, 2] })
    storage.clear()
    expect(storage.read()).toBeNull()
  })
})

describe('pending requests', () => {
  const pending = (key: string, label = key): PendingRequest => ({ key, path: '/draws', body: { n: key }, startedAt: '2026-12-13T10:00:00Z', label })

  it('remembers requests in localStorage, replacing one with the same key', () => {
    expect(loadPending()).toEqual([])
    remember(pending('a'))
    remember(pending('b'))
    remember(pending('a', 'again'))
    expect(loadPending().map((stored) => [stored.key, stored.label])).toEqual([['b', 'b'], ['a', 'again']])
    expect(JSON.parse(localStorage.getItem(StorageKey.PendingRequests)!)).toHaveLength(2)
  })

  it('forgets one request and keeps the others', () => {
    remember(pending('a'))
    remember(pending('b'))
    forget('a')
    expect(loadPending().map((stored) => stored.key)).toEqual(['b'])
    forget('missing')
    expect(loadPending().map((stored) => stored.key)).toEqual(['b'])
  })
})

describe('auth store', () => {
  afterEach(() => vi.resetModules())

  async function freshStore() {
    vi.resetModules()
    return import('../src/stores/auth')
  }

  it('signs in and out, keeping the session in sessionStorage only', async () => {
    const auth = await freshStore()
    expect(auth.session.token).toBeNull()
    auth.signIn('tok', official, '2026-12-14T00:00:00Z')
    expect(auth.session).toMatchObject({ token: 'tok', user: official, expiresAt: '2026-12-14T00:00:00Z' })
    expect(JSON.parse(sessionStorage.getItem(StorageKey.Session)!)).toMatchObject({ token: 'tok' })
    expect(localStorage.getItem(StorageKey.Session)).toBeNull()
    auth.signOut()
    expect(auth.session).toMatchObject({ token: null, user: null, expiresAt: null })
    expect(sessionStorage.getItem(StorageKey.Session)).toBeNull()
  })

  it('restores the session after a reload', async () => {
    sessionStorage.setItem(StorageKey.Session, JSON.stringify({ token: 'saved', user: admin, expiresAt: null }))
    const auth = await freshStore()
    expect(auth.session.token).toBe('saved')
    expect(auth.session.user).toEqual(admin)
  })

  it.each([
    ['nobody', null, false, false],
    ['a viewer', viewer, false, false],
    ['an official', official, true, false],
    ['an admin', admin, true, true],
  ] as const)('%s: canDraw=%s, isAdmin=%s', async (_who, user, draw, isAdmin) => {
    const auth = await freshStore()
    if (user) auth.signIn('t', user, null)
    expect(auth.canDraw()).toBe(draw)
    expect(auth.isAdmin()).toBe(isAdmin)
  })
})
