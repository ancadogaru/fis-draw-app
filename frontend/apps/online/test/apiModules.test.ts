import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { login, logout } from '../src/api/auth'
import { listAthletes, listRuleSets } from '../src/api/catalog'
import {
  acknowledgeDraw, createDraw, createDrawWithDice, getDraw, importOfflineDraw, listDraws, newIdempotencyKey, verifyDraw,
} from '../src/api/draws'
import { HttpStatus } from '../src/api/http'
import { getOperations, listAuditActors, listAuditEvents } from '../src/api/operations'
import { session, signIn, signOut } from '../src/stores/auth'
import { official } from './support/fixtures'

type Call = { url: string; init: RequestInit }
let calls: Call[]
let reply: { status: number; body: unknown }

beforeEach(() => {
  calls = []
  reply = { status: 200, body: {} }
  vi.stubGlobal('fetch', vi.fn(async (url: string, init: RequestInit) => {
    calls.push({ url, init })
    return new Response(reply.body === undefined ? null : JSON.stringify(reply.body), { status: reply.status })
  }))
  signIn('tok-1', official, null)
})
afterEach(() => {
  vi.unstubAllGlobals()
  signOut()
})

const last = () => calls.at(-1)!
const headers = () => last().init.headers as Record<string, string>

describe('auth API', () => {
  it('logs in with the device name and returns the token', async () => {
    reply.body = { token: 't', expires_at: null, user: official }
    expect(await login('td@example.org', 'pw')).toEqual({ token: 't', expires_at: null, user: official })
    expect(last().url).toBe('/auth/token')
    expect(last().init.method).toBe('POST')
    expect(JSON.parse(last().init.body as string)).toEqual({ email: 'td@example.org', password: 'pw', device_name: 'web' })
  })

  it('revokes the token on logout', async () => {
    reply = { status: 204, body: undefined }
    await logout()
    expect(last().url).toBe('/auth/logout')
    expect(headers().Authorization).toBe('Bearer tok-1')
  })

  it('signs the session out when the server answers 401', async () => {
    reply = { status: HttpStatus.Unauthorized, body: { message: 'Unauthenticated.' } }
    await expect(listDraws()).rejects.toMatchObject({ status: 401 })
    expect(session.token).toBeNull()
    expect(session.user).toBeNull()
  })
})

describe('catalog API', () => {
  it('unwraps the data envelope', async () => {
    reply.body = { data: [{ id: 1, name: 'Default' }] }
    expect(await listRuleSets()).toEqual([{ id: 1, name: 'Default' }])
    expect(last().url).toBe('/rule-sets')
    reply.body = { data: [{ fis_code: '1' }] }
    expect(await listAthletes()).toEqual([{ fis_code: '1' }])
    expect(last().url).toBe('/athletes')
  })
})

describe('draws API', () => {
  it('makes idempotency keys that are prefixed and unique', () => {
    const key = newIdempotencyKey()
    expect(key).toMatch(/^web-[0-9a-f-]{36}$/)
    expect(newIdempotencyKey()).not.toBe(key)
  })

  it('lists draws, filtered by codex when given', async () => {
    reply.body = { data: [] }
    await listDraws()
    expect(last().url).toBe('/draws')
    await listDraws('0042')
    expect(last().url).toBe('/draws?codex=0042')
  })

  it('reads, confirms and verifies one draw', async () => {
    reply.body = { id: 'd1' }
    await getDraw('d1')
    expect([last().url, last().init.method]).toEqual(['/draws/d1', 'GET'])
    await acknowledgeDraw('d1')
    expect([last().url, last().init.method]).toEqual(['/draws/d1/acknowledge', 'POST'])
    reply.body = { verified: true }
    expect(await verifyDraw('d1')).toEqual({ verified: true })
    expect(last().url).toBe('/draws/d1/verify')
  })

  it('creates a draw with the Idempotency-Key header', async () => {
    reply = { status: 201, body: { id: 'd2' } }
    const body = { athletes: [], mode: 'test' as const }
    expect(await createDraw(body, 'web-k')).toEqual({ id: 'd2' })
    expect(headers()['Idempotency-Key']).toBe('web-k')
    expect(JSON.parse(last().init.body as string)).toEqual(body)
  })

  it('sends the dice with the failed request', async () => {
    reply = { status: 201, body: { id: 'd3' } }
    const entry = { failure_id: 'f1', dice: '123456123456123', witnesses: ['A'], reason: 'drand is down today' }
    await createDrawWithDice({ athletes: [{ fis_code: '1' }], mode: 'official' }, entry)
    expect(last().url).toBe('/draws/dice')
    expect(JSON.parse(last().init.body as string)).toEqual({ athletes: [{ fis_code: '1' }], mode: 'official', dice_fallback: entry })
  })

  it('uploads an offline export as multipart, with the protocol when given', async () => {
    reply = { status: 201, body: { id: 'd4' } }
    const exportFile = new File(['{}'], 'x.fisdraw.json')
    const protocol = new File(['%PDF'], 'p.pdf')
    await importOfflineDraw({ exportFile, protocol, supersedeReason: 'TD asked' })
    expect(last().url).toBe('/draws/offline?supersede_reason=TD%20asked')
    expect(last().init.method).toBe('POST')
    const form = last().init.body as FormData
    expect(form.get('export')).toBeInstanceOf(File)
    expect(form.get('protocol')).toBeInstanceOf(File)
    expect(headers()['Content-Type']).toBeUndefined() // the browser sets the multipart boundary

    await importOfflineDraw({ exportFile, protocol: null, supersedeReason: '' })
    expect(last().url).toBe('/draws/offline')
    expect((last().init.body as FormData).has('protocol')).toBe(false)
  })
})

describe('operations API', () => {
  it('reads the report, the audit page and the actors', async () => {
    reply.body = { spool_lines: 0 }
    expect(await getOperations()).toEqual({ spool_lines: 0 })
    expect(last().url).toBe('/operations')

    reply.body = { data: [], meta: { page: 2, last_page: 2, per_page: 25, total: 26 } }
    await listAuditEvents({ page: 2, perPage: 25 })
    expect(last().url).toBe('/audit-events?page=2&per_page=25')
    await listAuditEvents({ page: 1, perPage: 25, actor: 'a@b.c' })
    expect(last().url).toBe('/audit-events?page=1&per_page=25&actor=a%40b.c')

    reply.body = { data: [{ actor: 'a', events: 1 }] }
    expect(await listAuditActors()).toEqual([{ actor: 'a', events: 1 }])
    expect(last().url).toBe('/audit-events/actors')
  })
})
