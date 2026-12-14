import { afterEach, describe, expect, it, vi } from 'vitest'
import { ApiClient, ApiError } from '../src/api/http'

const creds = { token: () => null, onUnauthorized: vi.fn() }

afterEach(() => vi.useRealTimers())

describe('ApiClient edge cases', () => {
  it('gives up after the timeout and reports no answer', async () => {
    vi.useFakeTimers()
    const hang = vi.fn((_url: string, init?: RequestInit) => new Promise<Response>((_, reject) => {
      init!.signal!.addEventListener('abort', () => reject(new DOMException('aborted', 'AbortError')))
    }))
    const client = new ApiClient(creds, hang as unknown as typeof fetch, 1000)
    const pending = client.get('/slow').catch((error: ApiError) => error)
    await vi.advanceTimersByTimeAsync(1000)
    const err = await pending
    expect(err).toBeInstanceOf(ApiError)
    expect((err as ApiError).status).toBe(0)
  })

  it('names the status when the error has no message', async () => {
    const client = new ApiClient(creds, (async () => new Response('', { status: 500 })) as typeof fetch)
    const err = (await client.get('/x').catch((error) => error)) as ApiError
    expect(err.message).toBe('HTTP 500')
    expect(err.unknownOutcome).toBe(false)
    expect(err.notFound).toBe(false)
  })

  it('knows a 404', () => {
    expect(new ApiError(404, 'gone').notFound).toBe(true)
  })

  it('does not sign out on 401 when nobody was signed in', async () => {
    const onUnauthorized = vi.fn()
    const client = new ApiClient({ token: () => null, onUnauthorized }, (async () => new Response('{}', { status: 401 })) as typeof fetch)
    await client.get('/x').catch(() => undefined)
    expect(onUnauthorized).not.toHaveBeenCalled()
  })

  it('picks the method from the body when none is given', async () => {
    const fetchImpl = vi.fn(async (_url: string, _init?: RequestInit) => new Response('{}', { status: 200 }))
    const client = new ApiClient(creds, fetchImpl as unknown as typeof fetch)
    await client.request('/a')
    await client.request('/b', { body: { x: 1 } })
    await client.request('/c', { form: new FormData() })
    expect(fetchImpl.mock.calls.map((call) => call[1]!.method)).toEqual(['GET', 'POST', 'POST'])
    expect(fetchImpl.mock.calls[0]![1]!.headers).not.toHaveProperty('Authorization')
  })
})
