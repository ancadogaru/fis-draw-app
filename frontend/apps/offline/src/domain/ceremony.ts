import {
  canonicalHash, computeSeed, DICE_FACES, DICE_ROLLS, diceRandomness, draw, isValidDice, normalizeDice, normalizeStartList, resolveRuleSet,
  startListHash, startListWarnings, type StartListWarning,
} from '@fis-draw/draw-core'
import {
  DICE_ROUND, DRY_RUN_SEED, RESTART_CONFIRMATION_WORD,
} from '../config/constants'
import { EventStep, Phase } from './enums'
import { SessionError, isProtocolPhase, type Session } from './session'

/**
 * The steps of the offline ceremony. Each one checks the session is in the
 * right phase, changes it and writes an entry to the event log.
 */


function log(s: Session, now: Date, step: EventStep, values: Record<string, unknown> = {}): void {
  s.event_log.push({ at: now.toISOString(), step, values })
}

export function warnings(s: Session): StartListWarning[] {
  return startListWarnings(s.athletes)
}

/**
 * Fixes the start list and the rule set before the dice are rolled, and shows the
 * start list's fingerprint to read out: the list cannot change once the dice are known.
 */
export function lock(s: Session, now: Date): void {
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
  s.locked_at = now.toISOString()
  s.phase = Phase.Locked
  log(s, now, EventStep.Locked, {
    athletes: startList.length, start_list_hash: s.start_list_hash, rule_set_hash: s.rule_set_hash,
    warnings: warnings(s).map((w) => w.fis_codes),
  })
}

/** The rolls are typed twice, by two people if possible; both entries must match. */
export function enterDice(s: Session, now: Date, first: string, second: string): void {
  if (s.phase !== Phase.Locked) throw new SessionError('Lock the start list first.')
  const a = normalizeDice(first)
  const b = normalizeDice(second)
  if (!isValidDice(a)) throw new SessionError(`Enter exactly ${DICE_ROLLS} rolls, each a number from 1 to ${DICE_FACES}.`)
  if (a !== b) throw new SessionError('The two entries differ. Read the dice again and retype both.')
  s.dice = a
  log(s, now, EventStep.DiceEntered, { dice: a })
}

/** The one press. Cannot be repeated: the order is fixed from here on. */
export function press(s: Session, now: Date): void {
  if (s.phase !== Phase.Locked) throw new SessionError(s.phase === Phase.Setup ? 'Lock the start list first.' : 'The draw was already made.')
  if (!s.dice) throw new SessionError('Enter the dice first.')
  const seed = computeSeed(s.start_list_hash!, s.rule_set_hash!, diceRandomness(s.dice), DICE_ROUND)
  const { results, groups } = draw(s.start_list!, s.rule_set!, seed)
  s.seed = seed
  s.results = results
  s.groups = groups
  s.laptop_draw_time = now.toISOString()
  s.phase = Phase.Drawn
  log(s, now, EventStep.Pressed, { seed })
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
