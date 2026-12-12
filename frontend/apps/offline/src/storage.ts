import type { Session } from './session'

/** Autosave in IndexedDB: survives a closed tab, a crash or a reboot of the venue laptop. */
const DB = 'fis-draw-offline'
const STORE = 'sessions'
const KEY = 'current'

function open(): Promise<IDBDatabase> {
  return new Promise((resolve, reject) => {
    const req = indexedDB.open(DB, 1)
    req.onupgradeneeded = () => req.result.createObjectStore(STORE)
    req.onsuccess = () => resolve(req.result)
    req.onerror = () => reject(req.error)
  })
}

async function run<T>(mode: IDBTransactionMode, fn: (s: IDBObjectStore) => IDBRequest<T>): Promise<T> {
  const db = await open()
  try {
    return await new Promise<T>((resolve, reject) => {
      const tx = db.transaction(STORE, mode)
      const req = fn(tx.objectStore(STORE))
      tx.oncomplete = () => resolve(req.result)
      tx.onerror = () => reject(tx.error)
      tx.onabort = () => reject(tx.error)
    })
  } finally {
    db.close()
  }
}

export async function saveSession(s: Session): Promise<void> {
  await run('readwrite', (st) => st.put(JSON.parse(JSON.stringify(s)), KEY))
}

export async function loadSession(): Promise<Session | null> {
  return ((await run('readonly', (st) => st.get(KEY))) as Session | undefined) ?? null
}

/** A finished draw is archived under its seed before a new one starts; nothing is deleted. */
export async function archiveSession(s: Session): Promise<void> {
  await run('readwrite', (st) => st.put(JSON.parse(JSON.stringify(s)), `archive:${s.seed ?? s.commitment ?? Date.now()}`))
  await run('readwrite', (st) => st.delete(KEY))
}
