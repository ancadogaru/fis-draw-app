/** A small async key-value store: the session repository depends on this, not on IndexedDB. */
export interface KeyValueStore<T> {
  get(key: string): Promise<T | null>
  put(key: string, value: T): Promise<void>
  delete(key: string): Promise<void>
}

/** Kept in memory only: for tests, and for a browser that refuses to store anything. */
export class MemoryStore<T> implements KeyValueStore<T> {
  private readonly items = new Map<string, T>()

  async get(key: string): Promise<T | null> {
    return this.items.get(key) ?? null
  }

  async put(key: string, value: T): Promise<void> {
    this.items.set(key, value)
  }

  async delete(key: string): Promise<void> {
    this.items.delete(key)
  }
}
