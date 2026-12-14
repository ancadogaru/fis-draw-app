import type { KeyValueStore } from './keyValueStore'

const SCHEMA_VERSION = 1

const Mode = { Read: 'readonly', Write: 'readwrite' } as const satisfies Record<string, IDBTransactionMode>

/** One object store in one IndexedDB database; each call opens and closes the database. */
export class IndexedDbStore<T> implements KeyValueStore<T> {
  constructor(private readonly database: string, private readonly store: string) {}

  async get(key: string): Promise<T | null> {
    return ((await this.run(Mode.Read, (s) => s.get(key))) as T | undefined) ?? null
  }

  async put(key: string, value: T): Promise<void> {
    await this.run(Mode.Write, (s) => s.put(value, key))
  }

  async delete(key: string): Promise<void> {
    await this.run(Mode.Write, (s) => s.delete(key))
  }

  private open(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
      const req = indexedDB.open(this.database, SCHEMA_VERSION)
      req.onupgradeneeded = () => req.result.createObjectStore(this.store)
      req.onsuccess = () => resolve(req.result)
      req.onerror = () => reject(req.error)
    })
  }

  private async run<R>(mode: IDBTransactionMode, fn: (s: IDBObjectStore) => IDBRequest<R>): Promise<R> {
    const db = await this.open()
    try {
      return await new Promise<R>((resolve, reject) => {
        const tx = db.transaction(this.store, mode)
        const req = fn(tx.objectStore(this.store))
        tx.oncomplete = () => resolve(req.result)
        tx.onerror = () => reject(tx.error)
        tx.onabort = () => reject(tx.error)
      })
    } finally {
      db.close()
    }
  }
}
