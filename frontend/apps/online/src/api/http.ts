export const HttpMethod = { Get: 'GET', Post: 'POST' } as const
export type HttpMethod = (typeof HttpMethod)[keyof typeof HttpMethod]

export const HttpStatus = { NoAnswer: 0, Unauthorized: 401, NotFound: 404, BadGateway: 502 } as const

const Header = {
  Accept: 'Accept',
  Authorization: 'Authorization',
  ContentType: 'Content-Type',
  IdempotencyKey: 'Idempotency-Key',
} as const

const JSON_MIME = 'application/json'
export const DEFAULT_TIMEOUT_MS = 30_000

export class ApiError extends Error {
  constructor(public readonly status: number, message: string, public readonly body: Record<string, unknown> = {}) {
    super(message)
  }

  /**
   * The request never got an answer: the draw may or may not exist on the server.
   * A recorded failure (failure_id) is a known outcome: nothing was stored.
   */
  get unknownOutcome(): boolean {
    return (this.status === HttpStatus.NoAnswer || this.status >= HttpStatus.BadGateway) && !this.body.failure_id
  }

  get notFound(): boolean {
    return this.status === HttpStatus.NotFound
  }
}

export type Query = Record<string, string | number | undefined | null>

export interface RequestOptions {
  method?: HttpMethod
  query?: Query
  body?: unknown
  form?: FormData
  idempotencyKey?: string
  timeoutMs?: number
}

export interface ApiResponse<T> { data: T; status: number; headers: Headers }

/** What the client needs from authentication: kept as an interface so the client does not depend on the store. */
export interface Credentials {
  token(): string | null
  onUnauthorized(): void
}

/** path?key=value for the query values that are set, in the order given. */
export function withQuery(path: string, query: Query = {}): string {
  const text = Object.entries(query)
    .filter(([, value]) => value !== undefined && value !== null && value !== '')
    .map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(String(value))}`)
    .join('&')
  return text ? `${path}?${text}` : path
}

/** The one place the app talks HTTP to the API: auth header, idempotency, timeout and error shape. */
export class ApiClient {
  constructor(
    private readonly credentials: Credentials,
    private readonly fetchImpl: typeof fetch = (...args) => fetch(...args),
    private readonly defaultTimeoutMs: number = DEFAULT_TIMEOUT_MS,
  ) {}

  get<T>(path: string, query?: Query): Promise<ApiResponse<T>> {
    return this.request<T>(path, { method: HttpMethod.Get, query })
  }

  post<T>(path: string, opts: Omit<RequestOptions, 'method'> = {}): Promise<ApiResponse<T>> {
    return this.request<T>(path, { ...opts, method: HttpMethod.Post })
  }

  async request<T>(path: string, opts: RequestOptions = {}): Promise<ApiResponse<T>> {
    const token = this.credentials.token()
    const headers: Record<string, string> = { [Header.Accept]: JSON_MIME }
    if (token) headers[Header.Authorization] = `Bearer ${token}`
    if (opts.idempotencyKey) headers[Header.IdempotencyKey] = opts.idempotencyKey
    if (opts.body !== undefined) headers[Header.ContentType] = JSON_MIME

    const controller = new AbortController()
    const timer = setTimeout(() => controller.abort(), opts.timeoutMs ?? this.defaultTimeoutMs)
    let res: Response
    try {
      res = await this.fetchImpl(withQuery(path, opts.query), {
        method: opts.method ?? (opts.body !== undefined || opts.form ? HttpMethod.Post : HttpMethod.Get),
        headers,
        body: opts.form ?? (opts.body !== undefined ? JSON.stringify(opts.body) : undefined),
        signal: controller.signal,
      })
    } catch {
      throw new ApiError(HttpStatus.NoAnswer, 'No answer from the server. The connection may have dropped.')
    } finally {
      clearTimeout(timer)
    }

    const text = await res.text()
    const data = text ? JSON.parse(text) : {}
    if (res.status === HttpStatus.Unauthorized && token) this.credentials.onUnauthorized()
    if (!res.ok) {
      const errors = data.errors ? Object.values(data.errors as Record<string, string[]>).flat().join(' ') : ''
      throw new ApiError(res.status, [data.message, errors].filter(Boolean).join(' ') || `HTTP ${res.status}`, data)
    }
    return { data: data as T, status: res.status, headers: res.headers }
  }
}
