import { reactive } from 'vue'

export interface SessionUser { id: number; name: string; email: string; role: 'admin' | 'official' | 'viewer' }

const KEY = 'fis-draw.session'
const saved = JSON.parse(sessionStorage.getItem(KEY) ?? 'null') as { token: string; user: SessionUser; expiresAt: string | null } | null

/** The API token lives in sessionStorage: it is gone when the tab closes. */
export const session = reactive({
  token: saved?.token ?? null as string | null,
  user: saved?.user ?? null as SessionUser | null,
  expiresAt: saved?.expiresAt ?? null as string | null,
})

export function signIn(token: string, user: SessionUser, expiresAt: string | null): void {
  Object.assign(session, { token, user, expiresAt })
  sessionStorage.setItem(KEY, JSON.stringify({ token, user, expiresAt }))
}

export function signOut(): void {
  Object.assign(session, { token: null, user: null, expiresAt: null })
  sessionStorage.removeItem(KEY)
}

export const canDraw = () => session.user?.role === 'admin' || session.user?.role === 'official'
export const isAdmin = () => session.user?.role === 'admin'
