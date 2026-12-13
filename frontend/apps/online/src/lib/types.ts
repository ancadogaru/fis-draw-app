import type { CanonicalAthlete, GroupSummary, ResolvedRuleSet } from '@fis-draw/draw-core'

export interface DrawAthlete {
  fis_code: string
  name: string
  nation: string
  birth_year: number
  start_order: number
  group: number
  position_in_group: number
  rank: number | null
  [field: string]: unknown
}

export const VERIFICATION = {
  reproducible: 'reproducible',
  witnessedDice: 'witnessed_dice',
  offline: 'offline',
  manual: 'manual',
} as const
export type Verification = (typeof VERIFICATION)[keyof typeof VERIFICATION]

export const VERIFICATION_LABEL: Record<Verification, string> = {
  reproducible: 'reproducible (public beacon)',
  witnessed_dice: 'witnessed dice (beacon unavailable)',
  offline: 'offline backup (dice)',
  manual: 'manual, not verifiable',
}

/** What a failed draw offers when the randomness beacon was unreachable (POST /draws/dice). */
export interface DiceFallbackOffer { failure_id: string; commitment: string; expires_at: string; dice_digits: number }

export interface Draw {
  id: string
  mode: 'official' | 'test'
  source: 'automatic' | 'offline' | 'manual'
  status: 'completed' | 'superseded'
  acknowledged: boolean
  warnings?: { code: string; fis_codes: string[]; message: string }[]
  verification: Verification
  created_at: string
  drawn_at: string | null
  created_by: string | null
  competition: { name?: string; codex?: string; place?: string; date?: string } | null
  rule_set: ResolvedRuleSet
  groups: GroupSummary[]
  athletes: DrawAthlete[]
  evidence: {
    algorithm: string
    start_list_hash: string
    rule_set_hash: string
    commitment: string | null
    server_secret: string | null
    external: { source: string; chain_hash: string | null; round: number | null; randomness: string | null; signature: string | null }
    seed: string | null
    signature: { algorithm: string; key_id: string; value: string; signed: Record<string, unknown> }
    start_list: CanonicalAthlete[]
  }
  details: Record<string, unknown> | null
  superseded_by: string | null
  supersedes_draw_id: string | null
  supersede_reason: string | null
}

export interface RuleSetVersion { id: number; key: string; version: number; name: string; sector: string | null; discipline: string | null; definition: Record<string, unknown>; is_example: boolean }
export interface AthleteRow { fis_code: string; name: string; birth_year: number; nation: string; gender: string | null; sector: string; [seeding: string]: unknown }
