import { describe, expect, it } from 'vitest'
import { clockTime } from '../src'

describe('clockTime', () => {
  it('shows hours, minutes, seconds and milliseconds, zero-padded', () => {
    expect(clockTime(new Date(2027, 0, 9, 9, 5, 7, 42))).toBe('09:05:07.042')
  })
})
