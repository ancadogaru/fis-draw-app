import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { router } from '../src/router'
import { signIn, signOut } from '../src/stores/auth'
import { admin, official, viewer } from './support/fixtures'

beforeEach(async () => {
  signOut()
  await router.push('/draws')
})
afterEach(() => signOut())

const at = () => router.currentRoute.value.fullPath

describe('router guard', () => {
  it('sends / to the draw list, which anyone can see', async () => {
    await router.push('/')
    expect(at()).toBe('/draws')
    await router.push('/draws/01ABC')
    expect(at()).toBe('/draws/01ABC')
    expect(router.currentRoute.value.params.id).toBe('01ABC')
  })

  it('sends a signed-out visitor to sign in, then back where they were going', async () => {
    await router.push('/draws/new')
    expect(at()).toBe('/login?next=/draws/new')
    await router.push('/operations')
    expect(at()).toBe('/login?next=/operations')
  })

  it('keeps a viewer out of drawing pages and operations', async () => {
    signIn('t', viewer, null)
    await router.push('/draws/new')
    expect(at()).toBe('/draws')
    await router.push('/draws/import')
    expect(at()).toBe('/draws')
    await router.push('/operations')
    expect(at()).toBe('/draws')
  })

  it('lets an official draw and import, but not see operations', async () => {
    signIn('t', official, null)
    await router.push('/draws/new')
    expect(at()).toBe('/draws/new')
    await router.push('/draws/import')
    expect(at()).toBe('/draws/import')
    await router.push('/operations')
    expect(at()).toBe('/draws')
  })

  it('lets an admin everywhere', async () => {
    signIn('t', admin, null)
    for (const p of ['/draws/new', '/draws/import', '/operations']) {
      await router.push(p)
      expect(at()).toBe(p)
    }
  })
})
