/**
 * A request that changes something is remembered with its Idempotency-Key until
 * the answer arrives. If the page reloads or the connection drops, the app
 * sends the same request again with the same key: the API then returns the
 * stored draw instead of drawing a second time.
 */
export interface PendingRequest { key: string; path: string; body: unknown; startedAt: string; label: string }

const KEY = 'fis-draw.pending'

export function loadPending(): PendingRequest[] {
  return JSON.parse(localStorage.getItem(KEY) ?? '[]') as PendingRequest[]
}

export function remember(p: PendingRequest): void {
  localStorage.setItem(KEY, JSON.stringify([...loadPending().filter((x) => x.key !== p.key), p]))
}

export function forget(key: string): void {
  localStorage.setItem(KEY, JSON.stringify(loadPending().filter((x) => x.key !== key)))
}
