import type { Created, Envelope } from '../types/common'
import type { DiceFallbackEntry, Draw, DrawSummary, NewDrawRequest, ServerVerification } from '../types/draw'
import { apiClient } from './client'
import { ApiPath } from './paths'

const IDEMPOTENCY_PREFIX = 'web-'

export function newIdempotencyKey(): string {
  return IDEMPOTENCY_PREFIX + crypto.randomUUID()
}

export async function listDraws(codex?: string): Promise<DrawSummary[]> {
  return (await apiClient.get<Envelope<DrawSummary[]>>(ApiPath.Draws, { codex })).data.data
}

export async function getDraw(id: string): Promise<Draw> {
  return (await apiClient.get<Draw>(ApiPath.draw(id))).data
}

export async function acknowledgeDraw(id: string): Promise<Draw> {
  return (await apiClient.post<Draw>(ApiPath.acknowledgeDraw(id))).data
}

export async function verifyDraw(id: string): Promise<ServerVerification> {
  return (await apiClient.get<ServerVerification>(ApiPath.verifyDraw(id))).data
}

/** POST /draws with an Idempotency-Key: resending with the same key never draws twice. */
export async function createDraw(body: NewDrawRequest, idempotencyKey: string): Promise<Created> {
  return (await apiClient.post<Created>(ApiPath.Draws, { body, idempotencyKey })).data
}

/** After a beacon failure: the same request, drawn with witnessed dice. Sending the same dice again returns the same draw. */
export async function createDrawWithDice(body: NewDrawRequest, entry: DiceFallbackEntry): Promise<Created> {
  return (await apiClient.post<Created>(ApiPath.DiceDraws, { body: { ...body, dice_fallback: entry } })).data
}

export interface OfflineImport { exportFile: File; protocol: File | null; supersedeReason: string }

export async function importOfflineDraw(upload: OfflineImport): Promise<Created> {
  const form = new FormData()
  form.append('export', upload.exportFile)
  if (upload.protocol) form.append('protocol', upload.protocol)
  return (await apiClient.post<Created>(ApiPath.OfflineDraws, { form, query: { supersede_reason: upload.supersedeReason } })).data
}
