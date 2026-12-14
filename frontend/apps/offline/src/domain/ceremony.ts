import {
  canonicalHash, computeSeed, DRY_RUN_SEED, DICE_FACES, DICE_ROLLS, diceRandomness, draw, isValidDice, normalizeDice, normalizeStartList, resolveRuleSet,
  startListHash, startListWarnings, type StartListWarning,
} from '@fis-draw/draw-core'
import { DICE_ROUND } from '../config/constants'
import { EventStep, Phase } from './enums'
import { SessionError, isProtocolPhase, type Session } from './session'

/**
 * The steps of the offline ceremony. Each one checks the session is in the
 * right phase, changes it and writes an entry to the event log.
 */


function log(session: Session, now: Date, step: EventStep, values: Record<string, unknown> = {}): void {
  session.event_log.push({ at: now.toISOString(), step, values })
}

export function warnings(session: Session): StartListWarning[] {
  return startListWarnings(session.athletes)
}

/**
 * Fixes the start list and the rule set before the dice are rolled, and shows the
 * start list's fingerprint to read out: the list cannot change once the dice are known.
 */
export function lock(session: Session, now: Date): void {
  if (session.phase !== Phase.Setup) throw new SessionError('The start list is already locked.')
  if (!session.rule_set) throw new SessionError('Choose a rule set.')
  if (session.athletes.length === 0) throw new SessionError('Load the start list.')
  const ruleSet = resolveRuleSet(session.rule_set)
  const startList = normalizeStartList(session.athletes) // DrawInputError for a duplicate FIS code or a bad value
  draw(startList, ruleSet, DRY_RUN_SEED) // dry run: a tie the rule set refuses fails here, before anything is published

  session.rule_set = ruleSet
  session.start_list = startList
  session.start_list_hash = startListHash(startList)
  session.rule_set_hash = canonicalHash(ruleSet)
  session.locked_at = now.toISOString()
  session.phase = Phase.Locked
  log(session, now, EventStep.Locked, {
    athletes: startList.length, start_list_hash: session.start_list_hash, rule_set_hash: session.rule_set_hash,
    warnings: warnings(session).map((warning) => warning.fis_codes),
  })
}

/** The rolls are typed twice, by two people if possible; both entries must match. */
export function enterDice(session: Session, now: Date, first: string, second: string): void {
  if (session.phase !== Phase.Locked) throw new SessionError('Lock the start list first.')
  const firstEntry = normalizeDice(first)
  const secondEntry = normalizeDice(second)
  if (!isValidDice(firstEntry)) throw new SessionError(`Enter exactly ${DICE_ROLLS} rolls, each a number from 1 to ${DICE_FACES}.`)
  if (firstEntry !== secondEntry) throw new SessionError('The two entries differ. Read the dice again and retype both.')
  session.dice = firstEntry
  log(session, now, EventStep.DiceEntered, { dice: firstEntry })
}

/** The one press. Cannot be repeated: the order is fixed from here on. */
export function press(session: Session, now: Date): void {
  if (session.phase !== Phase.Locked) throw new SessionError(session.phase === Phase.Setup ? 'Lock the start list first.' : 'The draw was already made.')
  if (!session.dice) throw new SessionError('Enter the dice first.')
  const seed = computeSeed(session.start_list_hash!, session.rule_set_hash!, diceRandomness(session.dice), DICE_ROUND)
  const { results, groups } = draw(session.start_list!, session.rule_set!, seed)
  session.seed = seed
  session.results = results
  session.groups = groups
  session.laptop_draw_time = now.toISOString()
  session.phase = Phase.Drawn
  log(session, now, EventStep.Pressed, { seed })
}

/** The file was saved to disk: logged, so the file and the printed protocol name the same moment. */
export function markFileSaved(session: Session, now: Date, exportHash: string): void {
  if (!isProtocolPhase(session.phase)) throw new SessionError('Make the draw first.')
  session.phase = Phase.Exported
  log(session, now, EventStep.FileSaved, { export_hash: exportHash })
}

