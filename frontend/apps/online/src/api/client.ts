import { session, signOut } from '../stores/auth'
import { ApiClient } from './http'

/** The client every resource module uses, signed in with the current session's token. */
export const apiClient = new ApiClient({
  token: () => session.token,
  onUnauthorized: signOut,
})
