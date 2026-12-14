/**
 * Dice rolled in public: an ordinary six-sided die, rolled DICE_ROLLS times and
 * typed in the order rolled, one character per roll (1 to DICE_FACES).
 * Mirrors App\Domain\Randomness\Dice on the server.
 */

/** An ordinary die: faces 1 to DICE_FACES. */
export const DICE_FACES = 6

/** 15 rolls of a six-sided die: 6^15, about 39 bits. */
export const DICE_ROLLS = 15

const WHITESPACE = /\s+/g

/** The pattern for `rolls` rolls of a die with `faces` faces. */
export function dicePattern(rolls: number = DICE_ROLLS, faces: number = DICE_FACES): RegExp {
  return new RegExp(`^[1-${faces}]{${rolls}}$`)
}

/** The rolls as typed, without spaces: "3162 5416" and "31625416" are the same rolls. */
export function normalizeDice(typed: string): string {
  return typed.replace(WHITESPACE, '')
}

export function isValidDice(rolls: string, count: number = DICE_ROLLS, faces: number = DICE_FACES): boolean {
  return dicePattern(count, faces).test(rolls)
}
