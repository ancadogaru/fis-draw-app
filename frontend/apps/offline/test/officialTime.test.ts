import { describe, expect, it } from 'vitest'
import { parseClockTime, previewTimeDifference } from '../src/domain/officialTime'

describe('official time', () => {
  it('reads HH:MM and HH:MM:SS and refuses impossible times', () => {
    expect(parseClockTime(' 9:05 ')).toEqual({ hours: 9, minutes: 5, seconds: 0 })
    expect(parseClockTime('10:31:05')).toEqual({ hours: 10, minutes: 31, seconds: 5 })
    expect(parseClockTime('24:00')).toBeNull()
    expect(parseClockTime('10:60')).toBeNull()
    expect(parseClockTime('10:3')).toBeNull()
  })

  it('previews the gap to the laptop clock, taking the nearest day around midnight', () => {
    const laptop = new Date(2027, 0, 9, 23, 59, 50).toISOString()
    expect(previewTimeDifference(laptop, '23:59:55')).toBe(5)
    expect(previewTimeDifference(laptop, '00:00:10')).toBe(20)
    expect(previewTimeDifference(laptop, '00:0')).toBeNull()
    expect(previewTimeDifference(null, '10:00')).toBeNull()
  })
})
