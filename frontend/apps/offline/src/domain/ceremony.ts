import {
  canonicalHash, commitment, computeSeed, diceRandomness, draw, newServerSecret, normalizeStartList, resolveRuleSet,
  startListHash, startListWarnings, type StartListWarning,
} from '@fis-draw/draw-core'
import {
  DICE_DIGITS, DRY_RUN_SEED, RESTART_CONFIRMATION_WORD, MAX_GAP_SECONDS, MIN_GAP_REASON_LENGTH, MS_PER_SECOND, SECONDS_PER_MINUTE, WINDOW_MINUTES,
} from '../config/constants'
import { EventStep, Phase, SupersedeReason } from './enums'
import { officialMoment, parseClockTime, secondsBetween } from './officialTime'
import { SessionError, isProtocolPhase, type Session } from './session'

/**
 * The steps of the offline ceremony. Each one checks the session is in the
 * right phase, changes it and writes an entry to the event log.
 */

const WINDOW_CLOSED = 'The 10-minute window has closed. Reopen it with a new commitment.'
const DICE_PATTERN = new RegExp(`^[0-9]{${DICE_DIGITS}}$`)
const WHITESPACE = /\s+/g

function log(s: Session, now: Date, step: EventStep, values: Record<string, unknown> = {}): void {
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
  if (s.phase !== Phase.Setup) throw new SessionError('The start list is already locked.')
  if (!s.rule_set) throw new SessionError('Choose a rule set.')
  if (s.athletes.length === 0) throw new SessionError('Load the start list.')
  const ruleSet = resolveRuleSet(s.rule_set)
  const startList = normalizeStartList(s.athletes) // DrawInputError for a duplicate FIS code or a bad value
  draw(startList, ruleSet, DRY_RUN_SEED) // dry run: a tie the rule set refuses fails here, before anything is published

  s.rule_set = ruleSet
  s.start_list = startList
  s.start_list_hash = startListHash(startList)
  s.rule_set_hash = canonicalHash(ruleSet)
  s.server_secret = secret
  s.commitment = commitment(secret)
  s.window_opened_at = now.toISOString()
  s.phase = Phase.Locked
  log(s, now, EventStep.Locked, {
    athletes: startList.length, start_list_hash: s.start_list_hash, rule_set_hash: s.rule_set_hash, commitment: s.commitment,
    warnings: warnings(s).map((w) => w.fis_codes),
  })
}

export function windowClosesAt(s: Session): Date | null {
  return s.window_opened_at
    ? new Date(Date.parse(s.window_opened_at) + WINDOW_MINUTES * SECONDS_PER_MINUTE * MS_PER_SECOND)
    : null
}

export function windowOpen(s: Session, now: Date): boolean {
  const closes = windowClosesAt(s)
  return s.phase === Phase.Locked && closes !== null && now.getTime() <= closes.getTime()
}

/** Whole seconds left in the window, never below zero; null before the lock. */
export function secondsLeft(s: Session, now: Date): number | null {
  const closes = windowClosesAt(s)
  return closes ? Math.max(0, Math.floor((closes.getTime() - now.getTime()) / MS_PER_SECOND)) : null
}

/** The window ran out: the old secret goes into the file as superseded, and a new one is committed. */
export function reopen(s: Session, now: Date, secret: string = newServerSecret()): void {
  if (s.phase !== Phase.Locked) throw new SessionError('Only a locked start list can be reopened.')
  if (windowOpen(s, now)) throw new SessionError('The window is still open.')
  s.superseded.push({
    commitment: s.commitment!, server_secret: s.server_secret!, window_opened_at: s.window_opened_at!,
    reason: SupersedeReason.WindowExpired, at: now.toISOString(),
  })
  s.server_secret = secret
  s.commitment = commitment(secret)
  s.window_opened_at = now.toISOString()
  s.dice = null
  log(s, now, EventStep.Reopened, { reason: SupersedeReason.WindowExpired, commitment: s.commitment })
}

/** The digits are typed twice, by two people if possible; both entries must match. */
export function enterDice(s: Session, now: Date, first: string, second: string): void {
  if (s.phase !== Phase.Locked) throw new SessionError('Lock the start list first.')
  if (!windowOpen(s, now)) throw new SessionError(WINDOW_CLOSED)
  const a = first.replace(WHITESPACE, '')
  const b = second.replace(WHITESPACE, '')
  if (!DICE_PATTERN.test(a)) throw new SessionError(`Enter exactly ${DICE_DIGITS} digits, 0 to 9.`)
  if (a !== b) throw new SessionError('The two entries differ. Read the dice again and retype both.')
  s.dice = a
  log(s, now, EventStep.DiceEntered, { dice: a })
}

/** The one press. Cannot be repeated: the order is fixed from here on. */
export function press(s: Session, now: Date): void {
  if (s.phase !== Phase.Locked) throw new SessionError(s.phase === Phase.Setup ? 'Lock the start list first.' : 'The draw was already made.')
  if (!s.dice) throw new SessionError('Enter the dice first.')
  if (!windowOpen(s, now)) throw new SessionError(WINDOW_CLOSED)
  const seed = computeSeed(s.start_list_hash!, s.rule_set_hash!, s.server_secret!, diceRandomness(s.dice), 0)
  const { results, groups } = draw(s.start_list!, s.rule_set!, seed)
  s.seed = seed
  s.results = results
  s.groups = groups
  s.laptop_draw_time = now.toISOString()
  s.phase = Phase.Drawn
  log(s, now, EventStep.Pressed, { seed })
}

/** A gap between the two clocks that has to be explained. */
export function needsGapReason(differenceSeconds: number): boolean {
  return Math.abs(differenceSeconds) > MAX_GAP_SECONDS
}

/**
 * The TD reads the official clock at the press and types it (HH:MM or HH:MM:SS).
 * It is recorded only: the time is never part of the seed. A gap over 60 s needs a reason.
 */
export function setOfficialTime(s: Session, now: Date, hhmmss: string, reason: string | null): void {
  if (s.phase !== Phase.Drawn) throw new SessionError('Make the draw first.')
  const time = parseClockTime(hhmmss)
  if (!time) throw new SessionError('Type the official time as HH:MM:SS.')
  const official = officialMoment(s.laptop_draw_time!, time)
  const diff = secondsBetween(s.laptop_draw_time!, official)
  const why = reason?.trim() || null
  if (needsGapReason(diff) && (!why || why.length < MIN_GAP_REASON_LENGTH)) {
    throw new SessionError(`The official time is ${Math.abs(diff)} s from the laptop clock. Explain the difference (at least ${MIN_GAP_REASON_LENGTH} characters).`)
  }
  s.official_draw_time = official.toISOString()
  s.time_difference_seconds = diff
  s.gap_reason = needsGapReason(diff) ? why : null
  log(s, now, EventStep.OfficialTime, { official_draw_time: s.official_draw_time, time_difference_seconds: diff, gap_reason: s.gap_reason })
}

/** The file was saved to disk: logged, so the file and the printed protocol name the same moment. */
export function markFileSaved(s: Session, now: Date, exportHash: string): void {
  if (!isProtocolPhase(s.phase)) throw new SessionError('Make the draw first.')
  s.phase = Phase.Exported
  log(s, now, EventStep.FileSaved, { export_hash: exportHash })
}

/** Whether the word typed to start over is the confirmation word. */
export function isRestartConfirmed(word: string): boolean {
  return word.trim().toUpperCase() === RESTART_CONFIRMATION_WORD
}
