import { describe, expect, it, vi } from 'vitest'
import { ApiClient, ApiError, withQuery } from '../src/api/http'

function respond(status: number, body: unknown) {
  return vi.fn(async (_url: string, _init?: RequestInit) => new Response(JSON.stringify(body), { status }))
}

describe('ApiClient', () => {
  it('sends the token, the idempotency key and a JSON body', async () => {
    const fetchImpl = respond(201, { id: 'd1' })
    const client = new ApiClient({ token: () => 'tok', onUnauthorized: vi.fn() }, fetchImpl as unknown as typeof fetch)
    const { data } = await client.post<{ id: string }>('/draws', { body: { a: 1 }, idempotencyKey: 'web-1' })
    expect(data.id).toBe('d1')
    const [url, init] = fetchImpl.mock.calls[0]!
    expect(url).toBe('/draws')
    expect(init!.method).toBe('POST')
    expect(init!.headers).toMatchObject({ Authorization: 'Bearer tok', 'Idempotency-Key': 'web-1', 'Content-Type': 'application/json' })
    expect(init!.body).toBe('{"a":1}')
  })

  it('signs out on 401 and joins the validation messages', async () => {
    const onUnauthorized = vi.fn()
    const client = new ApiClient({ token: () => 'tok', onUnauthorized }, respond(401, { message: 'Unauthenticated.' }) as unknown as typeof fetch)
    await expect(client.get('/me')).rejects.toMatchObject({ status: 401, message: 'Unauthenticated.' })
    expect(onUnauthorized).toHaveBeenCalledOnce()

    const invalid = new ApiClient({ token: () => null, onUnauthorized }, respond(422, { message: 'Invalid.', errors: { a: ['A is wrong.'] } }) as unknown as typeof fetch)
    await expect(invalid.get('/x')).rejects.toMatchObject({ message: 'Invalid. A is wrong.' })
  })

  it('reports a dropped connection as an unknown outcome', async () => {
    const client = new ApiClient({ token: () => null, onUnauthorized: vi.fn() }, (async () => { throw new TypeError('network') }) as typeof fetch)
    const err = await client.post('/draws', { body: {} }).catch((error: ApiError) => error)
    expect(err).toBeInstanceOf(ApiError)
    expect((err as ApiError).unknownOutcome).toBe(true)
  })

  it('treats a recorded failure as a known outcome: nothing was stored', () => {
    expect(new ApiError(503, 'x', { failure_id: '01abc', dice_fallback: {} }).unknownOutcome).toBe(false)
    expect(new ApiError(504, 'x').unknownOutcome).toBe(true)
  })

  it('leaves empty query values out', () => {
    expect(withQuery('/draws', { codex: '' })).toBe('/draws')
    expect(withQuery('/draws', { codex: '0042 A', page: 2 })).toBe('/draws?codex=0042%20A&page=2')
  })
})
