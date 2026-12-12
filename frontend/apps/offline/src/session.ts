import {
  ALGORITHM, OFFLINE_FORMAT, DrawInputError, canonicalHash, commitment, computeSeed, diceRandomness, draw,
  newServerSecret, normalizeStartList, resolveRuleSet, sealExport, startListHash, startListWarnings,
  type AthleteInput, type CanonicalAthlete, type DrawResult, type GroupSummary, type OfflineEvent,
  type OfflineExport, type ResolvedRuleSet, type StartListWarning,
} from '@fis-draw/draw-core'

export const APP_VERSION = '1.0.0'
export const WINDOW_MINUTES = 10
export const MAX_GAP_SECONDS = 60
export const DICE_DIGITS = 10

export type Phase = 'setup' | 'locked' | 'drawn' | 'exported'

export interface Competition { name?: string; codex?: string; place?: string; date?: string }

/** A locked start list whose window ran out before the press: kept in the file, never deleted. */
export interface SupersededLock { commitment: string; server_secret: string; window_opened_at: string; reason: string; at: string }

/**
 * Everything the offline app knows, as plain JSON: autosaved after every step,
 * so a crash or a closed tab resumes where it stopped.
 */
export interface Session {
  phase: Phase
  mode: 'official' | 'test'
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

export class SessionError extends Error {}

export function newSession(): Session {
  return {
    phase: 'setup', mode: 'official', competition: {}, operator: '', witness: '', rule_set: null, athletes: [],
    start_list: null, start_list_hash: null, rule_set_hash: null, server_secret: null, commitment: null,
    window_opened_at: null, dice: null, seed: null, results: null, groups: null, laptop_draw_time: null,
    official_draw_time: null, time_difference_seconds: null, gap_reason: null, superseded: [], event_log: [],
  }
}

function log(s: Session, now: Date, step: string, values: Record<string, unknown> = {}): void {
  s.event_log.push({ at: now.toISOString(), step, values })
}

export function warnings(s: Session): StartListWarning[] {
  return startListWarnings(s.athletes)
}

/**
 * Fixes the start list and the rule set, draws the secret and shows its commitment.
 * Opens the 10-minute window for the dice and the one press.
 */
export function lock(s: Session, now: Date, secret: string = newServerSecret()): void {
  if (s.phase !== 'setup') throw new SessionError('The start list is already locked.')
  if (!s.rule_set) throw new SessionError('Choose a rule set.')
  if (s.athletes.length === 0) throw new SessionError('Load the start list.')
  const ruleSet = resolveRuleSet(s.rule_set)
  const startList = normalizeStartList(s.athletes) // DrawInputError for a duplicate FIS code or a bad value
  draw(startList, ruleSet, '0'.repeat(64)) // dry run: a tie the rule set refuses fails here, before anything is published

  s.rule_set = ruleSet
  s.start_list = startList
  s.start_list_hash = startListHash(startList)
  s.rule_set_hash = canonicalHash(ruleSet)
  s.server_secret = secret
  s.commitment = commitment(secret)
  s.window_opened_at = now.toISOString()
  s.phase = 'locked'
  log(s, now, 'locked', {
    athletes: startList.length, start_list_hash: s.start_list_hash, rule_set_hash: s.rule_set_hash, commitment: s.commitment,
    warnings: warnings(s).map((w) => w.fis_codes),
  })
}

export function windowClosesAt(s: Session): Date | null {
  return s.window_opened_at ? new Date(Date.parse(s.window_opened_at) + WINDOW_MINUTES * 60_000) : null
}

export function windowOpen(s: Session, now: Date): boolean {
  const closes = windowClosesAt(s)
  return s.phase === 'locked' && closes !== null && now.getTime() <= closes.getTime()
}

/** The window ran out: the old secret goes into the file as superseded, and a new one is committed. */
export function reopen(s: Session, now: Date, secret: string = newServerSecret()): void {
  if (s.phase !== 'locked') throw new SessionError('Only a locked start list can be reopened.')
  if (windowOpen(s, now)) throw new SessionError('The window is still open.')
  s.superseded.push({
    commitment: s.commitment!, server_secret: s.server_secret!, window_opened_at: s.window_opened_at!,
    reason: 'window_expired', at: now.toISOString(),
  })
  s.server_secret = secret
  s.commitment = commitment(secret)
  s.window_opened_at = now.toISOString()
  s.dice = null
  log(s, now, 'reopened', { reason: 'window_expired', commitment: s.commitment })
}

/** The digits are typed twice, by two people if possible; both entries must match. */
export function enterDice(s: Session, now: Date, first: string, second: string): void {
  if (s.phase !== 'locked') throw new SessionError('Lock the start list first.')
  if (!windowOpen(s, now)) throw new SessionError('The 10-minute window has closed. Reopen it with a new commitment.')
  const a = first.replace(/\s+/g, '')
  const b = second.replace(/\s+/g, '')
  if (!new RegExp(`^[0-9]{${DICE_DIGITS}}$`).test(a)) throw new SessionError(`Enter exactly ${DICE_DIGITS} digits, 0 to 9.`)
  if (a !== b) throw new SessionError('The two entries differ. Read the dice again and retype both.')
  s.dice = a
  log(s, now, 'dice_entered', { dice: a })
}

/** The one press. Cannot be repeated: the order is fixed from here on. */
export function press(s: Session, now: Date): void {
  if (s.phase !== 'locked') throw new SessionError(s.phase === 'setup' ? 'Lock the start list first.' : 'The draw was already made.')
  if (!s.dice) throw new SessionError('Enter the dice first.')
  if (!windowOpen(s, now)) throw new SessionError('The 10-minute window has closed. Reopen it with a new commitment.')
  const seed = computeSeed(s.start_list_hash!, s.rule_set_hash!, s.server_secret!, diceRandomness(s.dice), 0)
  const { results, groups } = draw(s.start_list!, s.rule_set!, seed)
  s.seed = seed
  s.results = results
  s.groups = groups
  s.laptop_draw_time = now.toISOString()
  s.phase = 'drawn'
  log(s, now, 'pressed', { seed })
}

/**
 * The TD reads the official clock at the press and types it (HH:MM or HH:MM:SS).
 * It is recorded only: the time is never part of the seed. A gap over 60 s needs a reason.
 */
export function setOfficialTime(s: Session, now: Date, hhmmss: string, reason: string | null): void {
  if (s.phase !== 'drawn') throw new SessionError('Make the draw first.')
  const m = /^(\d{1,2}):(\d{2})(?::(\d{2}))?$/.exec(hhmmss.trim())
  if (!m || +m[1]! > 23 || +m[2]! > 59 || +(m[3] ?? 0) > 59) throw new SessionError('Type the official time as HH:MM:SS.')
  const laptop = new Date(s.laptop_draw_time!)
  const official = new Date(laptop)
  official.setHours(+m[1]!, +m[2]!, +(m[3] ?? 0), 0)
  // Around midnight the nearest day is meant.
  const day = 86_400_000
  if (official.getTime() - laptop.getTime() > day / 2) official.setTime(official.getTime() - day)
  if (laptop.getTime() - official.getTime() > day / 2) official.setTime(official.getTime() + day)
  const diff = Math.round((official.getTime() - laptop.getTime()) / 1000)
  const why = reason?.trim() || null
  if (Math.abs(diff) > MAX_GAP_SECONDS && (!why || why.length < 10)) {
    throw new SessionError(`The official time is ${Math.abs(diff)} s from the laptop clock. Explain the difference (at least 10 characters).`)
  }
  s.official_draw_time = official.toISOString()
  s.time_difference_seconds = diff
  s.gap_reason = Math.abs(diff) > MAX_GAP_SECONDS ? why : null
  log(s, now, 'official_time', { official_draw_time: s.official_draw_time, time_difference_seconds: diff, gap_reason: s.gap_reason })
}

/** The sealed .fisdraw.json that POST /draws/offline imports and recomputes. */
export function buildExport(s: Session, appSha256: string | null = null): OfflineExport {
  if (s.phase !== 'drawn' && s.phase !== 'exported') throw new SessionError('Make the draw first.')
  if (!s.official_draw_time) throw new SessionError('Type the official time first.')
  const c = Object.fromEntries(Object.entries(s.competition).filter(([, v]) => v !== undefined && v !== ''))
  return sealExport({
    format: OFFLINE_FORMAT,
    app_version: APP_VERSION,
    app_sha256: appSha256,
    mode: s.mode,
    competition: Object.keys(c).length ? c : null,
    start_list: s.start_list!,
    rule_set: s.rule_set!,
    start_list_hash: s.start_list_hash!,
    rule_set_hash: s.rule_set_hash!,
    commitment: s.commitment!,
    server_secret: s.server_secret!,
    dice: s.dice!,
    seed: s.seed!,
    algorithm: ALGORITHM,
    results: s.results!.map((r) => ({ fis_code: r.fis_code, start_order: r.start_order, group: r.group })),
    window_opened_at: s.window_opened_at,
    laptop_draw_time: s.laptop_draw_time!,
    official_draw_time: s.official_draw_time,
    time_difference_seconds: s.time_difference_seconds!,
    gap_warning: Math.abs(s.time_difference_seconds!) > MAX_GAP_SECONDS,
    gap_reason: s.gap_reason,
    operator: s.operator.trim() || null,
    witness: s.witness.trim() || null,
    event_log: s.event_log,
    superseded: s.superseded,
  })
}

export function exportFileName(e: OfflineExport): string {
  const codex = (e.competition?.codex ?? 'draw').replace(/[^0-9A-Za-z_-]/g, '')
  return `${codex}-${e.official_draw_time.slice(0, 10)}-${e.export_hash.slice(0, 8)}.fisdraw.json`
}

/** What the QR code on the printed protocol holds: enough to find and check the file. */
export function protocolCode(e: OfflineExport): string {
  return [OFFLINE_FORMAT, e.competition?.codex ?? '', e.official_draw_time, e.seed, e.export_hash].join('|')
}

export { DrawInputError }
