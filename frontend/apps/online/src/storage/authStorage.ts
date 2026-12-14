import type { SessionUser } from '../types/auth'
import { JsonStorage } from './jsonStorage'
import { StorageKey } from './keys'

export interface StoredAuth { token: string; user: SessionUser; expiresAt: string | null }

/** The API token lives in sessionStorage: it is gone when the tab closes. */
export const authStorage = new JsonStorage<StoredAuth>(StorageKey.Session, () => sessionStorage)
