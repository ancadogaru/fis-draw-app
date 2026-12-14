import { JsonStorage } from './jsonStorage'
import { StorageKey } from './keys'

/**
 * A request that changes something is remembered with its Idempotency-Key until
 * the answer arrives. If the page reloads or the connection drops, the app
 * sends the same request again with the same key: the API then returns the
 * stored draw instead of drawing a second time.
 */
export interface PendingRequest { key: string; path: string; body: unknown; startedAt: string; label: string }

const store = new JsonStorage<PendingRequest[]>(StorageKey.PendingRequests, () => localStorage)

export function loadPending(): PendingRequest[] {
  return store.read() ?? []
}

export function remember(request: PendingRequest): void {
  store.write([...loadPending().filter((stored) => stored.key !== request.key), request])
}

export function forget(key: string): void {
  store.write(loadPending().filter((stored) => stored.key !== key))
}
