/** Fixed values of the offline ceremony. Change them here, never inline. */
export const APP_VERSION = '2.0.0'

/** A larger gap between the laptop clock and the official clock needs a written reason. */
export const MAX_GAP_SECONDS = 60

/** The shortest reason accepted for a gap over MAX_GAP_SECONDS. */
export const MIN_GAP_REASON_LENGTH = 10

/** How many ten-sided dice are rolled. */
export const DICE_DIGITS = 10

/** Dice have no beacon round: the seed takes round 0 for them, as on the server. */
export const DICE_ROUND = 0

/** The word the TD types to archive this draw and start another. */
export const RESTART_CONFIRMATION_WORD = 'NEW'

/** The rule set selected when the app opens, if it exists. */
export const DEFAULT_RULE_SET_KEY = 'example-brief'

/** The dry run at the lock uses a fixed seed: it only checks that the list can be drawn. */
export const DRY_RUN_SEED = '0'.repeat(64)

export const MS_PER_SECOND = 1000
export const MS_PER_DAY = 86_400_000
