import { describe, expect, it } from 'vitest'
import { DICE_FACES, DICE_ROLLS, isValidDice, normalizeDice } from '../src'

describe('dice', () => {
  it('takes 15 rolls of a six-sided die', () => {
    expect([DICE_ROLLS, DICE_FACES]).toEqual([15, 6])
    expect(isValidDice('316254162534126')).toBe(true)
  })
  it('refuses a roll a six-sided die cannot show, and the wrong number of rolls', () => {
    expect(isValidDice('016254162534126')).toBe(false)
    expect(isValidDice('716254162534126')).toBe(false)
    expect(isValidDice('31625416253412')).toBe(false)
    expect(isValidDice('3162541625341261')).toBe(false)
  })
  it('ignores spaces typed between groups of rolls', () => {
    expect(normalizeDice('31625 41625 34126')).toBe('316254162534126')
  })
  it('takes the counts the server offers', () => {
    expect(isValidDice('1234', 4, 4)).toBe(true)
    expect(isValidDice('1235', 4, 4)).toBe(false)
  })
})
