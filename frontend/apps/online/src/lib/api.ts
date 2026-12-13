import { session, signOut } from './session'

export class ApiError extends Error {
  constructor(public readonly status: number, message: string, public readonly body: Record<string, unknown> = {}) {
    super(message)
  }

  /**
   * The request never got an answer: the draw may or may not exist on the server.
   * A recorded failure (failure_id) is a known outcome: nothing was stored.
   */
  get unknownOutcome(): boolean {
    return (this.status === 0 || this.status >= 502) && !this.body.failure_id
  }
}

interface Options { method?: string; body?: unknown; idempotencyKey?: string; form?: FormData; timeoutMs?: number }

export async function api<T = Record<string, unknown>>(path: string, opts: Options = {}): Promise<{ data: T; status: number; headers: Headers }> {
  const headers: Record<string, string> = { Accept: 'application/json' }
  if (session.token) headers.Authorization = `Bearer ${session.token}`
  if (opts.idempotencyKey) headers['Idempotency-Key'] = opts.idempotencyKey
  if (opts.body !== undefined) headers['Content-Type'] = 'application/json'

  const controller = new AbortController()
  const timer = setTimeout(() => controller.abort(), opts.timeoutMs ?? 30_000)
  let res: Response
  try {
    res = await fetch(path, {
      method: opts.method ?? (opts.body !== undefined || opts.form ? 'POST' : 'GET'),
      headers,
      body: opts.form ?? (opts.body !== undefined ? JSON.stringify(opts.body) : undefined),
      signal: controller.signal,
    })
  } catch {
    throw new ApiError(0, 'No answer from the server. The connection may have dropped.')
  } finally {
    clearTimeout(timer)
  }

  const text = await res.text()
  const data = text ? JSON.parse(text) : {}
  if (res.status === 401 && session.token) signOut()
  if (!res.ok) {
    const errors = data.errors ? Object.values(data.errors as Record<string, string[]>).flat().join(' ') : ''
    throw new ApiError(res.status, [data.message, errors].filter(Boolean).join(' ') || `HTTP ${res.status}`, data)
  }
  return { data: data as T, status: res.status, headers: res.headers }
}

export function newIdempotencyKey(): string {
  return 'web-' + crypto.randomUUID()
}
