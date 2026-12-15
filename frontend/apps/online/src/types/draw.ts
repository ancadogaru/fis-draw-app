import type { CanonicalAthlete, GroupSummary, ResolvedRuleSet } from '@fis-draw/draw-core'
import type { DrawMode, DrawSource, DrawStatus, RandomnessSource, Verification } from '../domain/enums'

export interface Competition { name?: string; codex?: string; place?: string; date?: string }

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

export interface DrawEvidence {
  algorithm: string
  start_list_hash: string
  rule_set_hash: string
  /** The outside randomness, in terms every beacon has. source: a beacon's name (drand today), dice, or none. */
  external: { source: RandomnessSource | string; chain: string | null; round: number | null; randomness: string | null; proof: string | null }
  seed: string | null
  signature: { algorithm: string; key_id: string; value: string; signed: Record<string, unknown> }
  start_list: CanonicalAthlete[]
}

export interface Draw {
  id: string
  mode: DrawMode
  source: DrawSource
  status: DrawStatus
  acknowledged: boolean
  warnings?: { code: string; fis_codes: string[]; message: string }[]
  verification: Verification
  created_at: string
  drawn_at: string | null
  created_by: string | null
  competition: Competition | null
  rule_set: ResolvedRuleSet
  groups: GroupSummary[]
  athletes: DrawAthlete[]
  evidence: DrawEvidence
  details: Record<string, unknown> | null
  superseded_by: string | null
  supersedes_draw_id: string | null
  supersede_reason: string | null
}

/** One row of GET /draws. */
export interface DrawSummary {
  id: string
  mode: DrawMode
  source: DrawSource
  status: DrawStatus
  acknowledged: boolean
  verification: Verification
  competition: Pick<Competition, 'name' | 'codex' | 'date'> | null
  created_at: string
  drawn_at: string | null
  athletes: number
}

/** What a failed POST /draws offers when the randomness beacon was unreachable. */
export interface DiceFallbackOffer { failure_id: string; expires_at: string; dice_rolls: number; dice_faces: number }

/** POST /draws/dice: the failed request again, with the dice rolled in front of the jury. */
export interface DiceFallbackEntry { failure_id: string; dice: string; witnesses: string[]; reason: string }

/** details.randomness_fallback of a draw made with witnessed dice. */
export interface DiceFallbackDetails { failure_id: string; beacon: string; reason: string; witnesses: string[]; entered_by: string }

/** GET /draws/{id}/verify */
export interface ServerVerification { verified: boolean; level: string; checks: Record<string, boolean>; note: string }

/** POST /draws */
export interface NewDrawRequest {
  athletes: Record<string, unknown>[]
  mode: DrawMode
  competition?: Competition
  rule_set_id?: number
}
