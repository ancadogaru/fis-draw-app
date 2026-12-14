/** Fixed values of the offline ceremony. Change them here, never inline. */
export const APP_VERSION = '1.0.0'

/** How long the dice and the press may take after the commitment is shown. */
export const WINDOW_MINUTES = 10

/** A larger gap between the laptop clock and the official clock needs a written reason. */
export const MAX_GAP_SECONDS = 60

/** The shortest reason accepted for a gap over MAX_GAP_SECONDS. */
export const MIN_GAP_REASON_LENGTH = 10

/** How many ten-sided dice are rolled. */
export const DICE_DIGITS = 10

/** The word the TD types to archive this draw and start another. */
export const RESTART_CONFIRMATION_WORD = 'NEW'

/** The rule set selected when the app opens, if it exists. */
export const DEFAULT_RULE_SET_KEY = 'example-brief'

/** The dry run at the lock uses a fixed seed: it only checks that the list can be drawn. */
export const DRY_RUN_SEED = '0'.repeat(64)

/** How often the on-screen clock and the window countdown refresh. */
export const CLOCK_TICK_MS = 1000

export const MS_PER_SECOND = 1000
export const SECONDS_PER_MINUTE = 60
export const MS_PER_DAY = 86_400_000
