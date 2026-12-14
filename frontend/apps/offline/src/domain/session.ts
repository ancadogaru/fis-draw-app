import type {
  AthleteInput, CanonicalAthlete, DrawResult, GroupSummary, OfflineEvent, ResolvedRuleSet,
} from '@fis-draw/draw-core'
import { DrawMode, Phase, type SupersedeReason } from './enums'

export interface Competition { name?: string; codex?: string; place?: string; date?: string }

/** A locked start list whose window ran out before the press: kept in the file, never deleted. */
export interface SupersededLock {
  commitment: string
  server_secret: string
  window_opened_at: string
  reason: SupersedeReason
  at: string
}

/**
 * Everything the offline app knows, as plain JSON: autosaved after every step,
 * so a crash or a closed tab resumes where it stopped.
 */
export interface Session {
  phase: Phase
  mode: DrawMode
  competition: Competition
  operator: string
  witness: string
  rule_set: ResolvedRuleSet | null
  athletes: AthleteInput[]
  // From the lock on:
  start_list: CanonicalAthlete[] | null
  start_list_hash: string | null
  rule_set_hash: string | null
  server_secret: string | null
  commitment: string | null
  window_opened_at: string | null
  dice: string | null
  // From the press on:
  seed: string | null
  results: DrawResult[] | null
  groups: GroupSummary[] | null
  laptop_draw_time: string | null
  official_draw_time: string | null
  time_difference_seconds: number | null
  gap_reason: string | null
  superseded: SupersededLock[]
  event_log: OfflineEvent[]
}

/** A step was refused: the message is shown to the TD as it is. */
export class SessionError extends Error {}

export function newSession(): Session {
  return {
    phase: Phase.Setup, mode: DrawMode.Official, competition: {}, operator: '', witness: '', rule_set: null, athletes: [],
    start_list: null, start_list_hash: null, rule_set_hash: null, server_secret: null, commitment: null,
    window_opened_at: null, dice: null, seed: null, results: null, groups: null, laptop_draw_time: null,
    official_draw_time: null, time_difference_seconds: null, gap_reason: null, superseded: [], event_log: [],
  }
}

/** A deep copy as plain JSON: what is stored, and what a probe may change freely. */
export function cloneSession(s: Session): Session {
  return JSON.parse(JSON.stringify(s)) as Session
}

export function isProtocolPhase(phase: Phase): boolean {
  return phase === Phase.Drawn || phase === Phase.Exported
}
