import { canonicalHash } from './canonicalJson'
import { ALGORITHM, type DrawResult } from './engine'
import type { ResolvedRuleSet } from './ruleSet'
import type { CanonicalAthlete } from './startList'

export const OFFLINE_FORMAT = 'fis-draw-offline/1'

export interface OfflineEvent { at: string; step: string; values: Record<string, unknown> }

/** The .fisdraw.json file the offline app writes and POST /draws/offline imports. */
export interface OfflineExport {
  format: typeof OFFLINE_FORMAT
  app_version: string
  app_sha256: string | null
  mode: 'official' | 'test'
  competition: { name?: string; codex?: string; place?: string; date?: string } | null
  start_list: CanonicalAthlete[]
  rule_set: ResolvedRuleSet
  start_list_hash: string
  rule_set_hash: string
  commitment: string
  server_secret: string
  dice: string
  seed: string
  algorithm: typeof ALGORITHM
  results: Pick<DrawResult, 'fis_code' | 'start_order' | 'group'>[]
  window_opened_at: string | null
  laptop_draw_time: string
  official_draw_time: string
  time_difference_seconds: number
  gap_warning: boolean
  gap_reason: string | null
  operator: string | null
  witness: string | null
  event_log: OfflineEvent[]
  superseded: unknown[]
  export_hash: string
}

/** export_hash = SHA-256 of the canonical JSON of everything else in the file. */
export function sealExport(e: Omit<OfflineExport, 'export_hash'>): OfflineExport {
  return { ...e, export_hash: canonicalHash(e) }
}

export function exportHashMatches(e: OfflineExport): boolean {
  const { export_hash, ...rest } = e
  return canonicalHash(rest) === export_hash
}
