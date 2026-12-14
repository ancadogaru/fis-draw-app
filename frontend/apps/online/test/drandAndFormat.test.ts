import { describe, expect, it } from 'vitest'
import { QUICKNET, drandRoundInfo } from '../src/domain/drand'
import { errorMessage, localDateTime, shortId, stamp } from '../src/utils/format'

describe('drandRoundInfo', () => {
  const external = { source: 'drand' as const, chain_hash: QUICKNET.chain, round: 1, randomness: 'r', signature: 's' }

  it('gives the publication time of a quicknet round and a link to check it', () => {
    expect(drandRoundInfo(external)).toEqual({
      round: 1,
      publishedAt: new Date(QUICKNET.genesisSeconds * 1000).toISOString(),
      url: `https://api.drand.sh/${QUICKNET.chain}/public/1`,
    })
    expect(drandRoundInfo({ ...external, round: 21 })!.publishedAt).toBe(new Date((QUICKNET.genesisSeconds + 60) * 1000).toISOString())
  })

  it('leaves the time out for another chain', () => {
    expect(drandRoundInfo({ ...external, chain_hash: 'ab', round: 5 })).toEqual({ round: 5, publishedAt: null, url: 'https://api.drand.sh/ab/public/5' })
  })

  it('is null for dice, a missing round or no evidence', () => {
    expect(drandRoundInfo({ ...external, source: 'dice' })).toBeNull()
    expect(drandRoundInfo({ ...external, round: null })).toBeNull()
    expect(drandRoundInfo(undefined)).toBeNull()
  })
})

describe('format', () => {
  it('stamps a time to the millisecond with the zone', () => {
    const iso = '2026-12-13T10:00:00.007Z'
    const time = new Date(iso)
    const out = stamp(iso)
    expect(out).toContain(`.${String(time.getMilliseconds()).padStart(3, '0')} (`)
    expect(out).toContain(String(time.getFullYear()))
    expect(out).toMatch(/\(.*\)$/)
  })

  it('shows a dash for a missing or unreadable time', () => {
    expect(stamp(null)).toBe('–')
    expect(stamp('')).toBe('–')
    expect(stamp('not a date')).toBe('–')
  })

  it('formats in the browser locale', () => {
    expect(localDateTime('2026-12-13T10:00:00Z')).toBe(new Date('2026-12-13T10:00:00Z').toLocaleString())
  })

  it('shortens ids and reads error messages', () => {
    expect(shortId('01JDRAW0000000000000ABCDEF')).toBe('ABCDEF')
    expect(errorMessage(new Error('boom'))).toBe('boom')
  })
})
