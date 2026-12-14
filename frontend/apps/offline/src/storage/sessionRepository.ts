import { cloneSession, type Session } from '../domain/session'
import { IndexedDbStore } from './indexedDbStore'
import type { KeyValueStore } from './keyValueStore'

/** Where the autosave lives. Changing these loses the sessions already saved on a laptop. */
export const SESSION_DATABASE = 'fis-draw-offline'
export const SESSION_STORE = 'sessions'
const CURRENT_KEY = 'current'
const ARCHIVE_PREFIX = 'archive:'

/** Autosave of the ceremony: survives a closed tab, a crash or a reboot of the venue laptop. */
export class SessionRepository {
  constructor(private readonly store: KeyValueStore<Session>) {}

  async save(session: Session): Promise<void> {
    await this.store.put(CURRENT_KEY, cloneSession(session))
  }

  async load(): Promise<Session | null> {
    return this.store.get(CURRENT_KEY)
  }

  /** A finished draw is archived under its seed before a new one starts; nothing is deleted. */
  async archive(session: Session): Promise<void> {
    await this.store.put(`${ARCHIVE_PREFIX}${session.seed ?? session.start_list_hash ?? Date.now()}`, cloneSession(session))
    await this.store.delete(CURRENT_KEY)
  }
}

export function browserSessionRepository(): SessionRepository {
  return new SessionRepository(new IndexedDbStore<Session>(SESSION_DATABASE, SESSION_STORE))
}
