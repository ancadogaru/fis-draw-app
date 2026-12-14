/** Fixed values of the offline ceremony. Change them here, never inline. */
export const APP_VERSION = '2.0.0'

/** Dice have no beacon round: the seed takes round 0 for them, as on the server. */
export const DICE_ROUND = 0

/** The word the TD types to archive this draw and start another. */
export const RESTART_CONFIRMATION_WORD = 'NEW'

/** The rule set selected when the app opens, if it exists. */
export const DEFAULT_RULE_SET_KEY = 'example-brief'

/** The dry run at the lock uses a fixed seed: it only checks that the list can be drawn. */
export const DRY_RUN_SEED = '0'.repeat(64)

