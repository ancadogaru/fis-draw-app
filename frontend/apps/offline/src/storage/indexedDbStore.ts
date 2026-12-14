import type { KeyValueStore } from './keyValueStore'

const SCHEMA_VERSION = 1

const Mode = { Read: 'readonly', Write: 'readwrite' } as const satisfies Record<string, IDBTransactionMode>

/** One object store in one IndexedDB database; each call opens and closes the database. */
export class IndexedDbStore<T> implements KeyValueStore<T> {
  constructor(private readonly database: string, private readonly store: string) {}

  async get(key: string): Promise<T | null> {
    return ((await this.run(Mode.Read, (objectStore) => objectStore.get(key))) as T | undefined) ?? null
  }

  async put(key: string, value: T): Promise<void> {
    await this.run(Mode.Write, (objectStore) => objectStore.put(value, key))
  }

  async delete(key: string): Promise<void> {
    await this.run(Mode.Write, (objectStore) => objectStore.delete(key))
  }

  private open(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
      const req = indexedDB.open(this.database, SCHEMA_VERSION)
      req.onupgradeneeded = () => req.result.createObjectStore(this.store)
      req.onsuccess = () => resolve(req.result)
      req.onerror = () => reject(req.error)
    })
  }

  private async run<R>(mode: IDBTransactionMode, action: (s: IDBObjectStore) => IDBRequest<R>): Promise<R> {
    const database = await this.open()
    try {
      return await new Promise<R>((resolve, reject) => {
        const transaction = database.transaction(this.store, mode)
        const req = action(transaction.objectStore(this.store))
        transaction.oncomplete = () => resolve(req.result)
        transaction.onerror = () => reject(transaction.error)
        transaction.onabort = () => reject(transaction.error)
      })
    } finally {
      database.close()
    }
  }
}
