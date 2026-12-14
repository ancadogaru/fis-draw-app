import type { Role } from '../domain/enums'

export interface SessionUser { id: number; name: string; email: string; role: Role }

/** POST /auth/token */
export interface TokenResponse { token: string; expires_at: string | null; user: SessionUser }
