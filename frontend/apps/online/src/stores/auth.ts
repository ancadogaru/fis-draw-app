import { reactive } from 'vue'
import { DRAWING_ROLES, Role } from '../domain/enums'
import { authStorage } from '../storage/authStorage'
import type { SessionUser } from '../types/auth'

const saved = authStorage.read()

/** Who is signed in. Kept in sessionStorage through authStorage, so a reload keeps it and a closed tab does not. */
export const session = reactive({
  token: saved?.token ?? null as string | null,
  user: saved?.user ?? null as SessionUser | null,
  expiresAt: saved?.expiresAt ?? null as string | null,
})

export function signIn(token: string, user: SessionUser, expiresAt: string | null): void {
  Object.assign(session, { token, user, expiresAt })
  authStorage.write({ token, user, expiresAt })
}

export function signOut(): void {
  Object.assign(session, { token: null, user: null, expiresAt: null })
  authStorage.clear()
}

export const canDraw = (): boolean => !!session.user && DRAWING_ROLES.includes(session.user.role)
export const isAdmin = (): boolean => session.user?.role === Role.Admin
