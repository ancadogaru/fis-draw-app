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

export interface Draw {
  id: string
  mode: 'official' | 'test'
  source: 'automatic' | 'offline' | 'manual'
  status: 'completed' | 'superseded'
  acknowledged: boolean
  warnings?: { code: string; fis_codes: string[]; message: string }[]
  verification: 'reproducible' | 'committed' | 'offline' | 'manual'
  ceremony_id: string | null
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

export interface Ceremony {
  id: string
  mode: 'official' | 'test'
  status: 'committed' | 'open' | 'pressed' | 'completed' | 'abandoned'
  competition: Draw['competition']
  start_list_hash: string
  rule_set_hash: string
  rule_set: ResolvedRuleSet
  commitment: string
  athletes: number
  window_minutes: number
  window_opens_at: string | null
  window_closes_at: string | null
  triggered_at: string | null
  drand_round: number | null
  draw_id: string | null
  draw_acknowledged: boolean | null
  server_secret: string | null
  server_time: string
}

export interface RuleSetVersion { id: number; key: string; version: number; name: string; sector: string | null; discipline: string | null; definition: Record<string, unknown>; is_example: boolean }
export interface AthleteRow { fis_code: string; name: string; birth_year: number; nation: string; gender: string | null; sector: string; [seeding: string]: unknown }
