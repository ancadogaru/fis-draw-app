import type {
  AthleteInput, CanonicalAthlete, DrawResult, GroupSummary, OfflineEvent, ResolvedRuleSet,
} from '@fis-draw/draw-core'
import { DrawMode } from '@fis-draw/draw-core'
import { Phase } from './enums'

/** The same fields as the online app's new draw. */
export interface Competition { name: string; codex: string }

/**
 * Everything the offline app knows, as plain JSON: autosaved after every step,
 * so a crash or a closed tab resumes where it stopped.
 */
export interface Session {
  phase: Phase
  mode: DrawMode
  competition: Competition
  rule_set: ResolvedRuleSet | null
  athletes: AthleteInput[]
  // From the lock on:
  start_list: CanonicalAthlete[] | null
  start_list_hash: string | null
  rule_set_hash: string | null
  locked_at: string | null
  dice: string | null
  // From the press on:
  seed: string | null
  results: DrawResult[] | null
  groups: GroupSummary[] | null
  laptop_draw_time: string | null
  event_log: OfflineEvent[]
}

/** A step was refused: the message is shown to the TD as it is. */
export class SessionError extends Error {}

export function newSession(): Session {
  return {
    phase: Phase.Setup, mode: DrawMode.Test, competition: { name: '', codex: '' }, rule_set: null, athletes: [],
    start_list: null, start_list_hash: null, rule_set_hash: null,
    locked_at: null, dice: null, seed: null, results: null, groups: null, laptop_draw_time: null,
    event_log: [],
  }
}

/** A deep copy as plain JSON: what is stored, and what a probe may change freely. */
export function cloneSession(session: Session): Session {
  return JSON.parse(JSON.stringify(session)) as Session
}

export function isProtocolPhase(phase: Phase): boolean {
  return phase === Phase.Drawn || phase === Phase.Exported
}
