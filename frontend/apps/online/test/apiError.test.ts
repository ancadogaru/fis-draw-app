import { describe, expect, it } from 'vitest'
import { ApiError } from '../src/lib/api'

describe('ApiError.unknownOutcome', () => {
  it('is unknown when no answer or a gateway error came back', () => {
    expect(new ApiError(0, 'x').unknownOutcome).toBe(true)
    expect(new ApiError(504, 'x').unknownOutcome).toBe(true)
  })

  it('is known when the server recorded the failure: nothing was stored', () => {
    expect(new ApiError(503, 'x', { failure_id: '01abc', dice_fallback: {} }).unknownOutcome).toBe(false)
  })

  it('is known for client errors', () => {
    expect(new ApiError(422, 'x').unknownOutcome).toBe(false)
  })
})
