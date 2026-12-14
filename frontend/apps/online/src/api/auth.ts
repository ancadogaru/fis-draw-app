import type { TokenResponse } from '../types/auth'
import { apiClient } from './client'
import { ApiPath } from './paths'

/** Sent as device_name: names the token on the server. */
const DEVICE_NAME = 'web'

export async function login(email: string, password: string): Promise<TokenResponse> {
  return (await apiClient.post<TokenResponse>(ApiPath.AuthToken, { body: { email, password, device_name: DEVICE_NAME } })).data
}

export async function logout(): Promise<void> {
  await apiClient.post(ApiPath.AuthLogout)
}
