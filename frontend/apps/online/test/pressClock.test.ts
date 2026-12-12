import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import PressClock from '../src/components/PressClock.vue'

afterEach(() => vi.useRealTimers())

describe('PressClock', () => {
  it('runs on the server clock and stops at the recorded press time', async () => {
    vi.useFakeTimers()
    vi.setSystemTime(new Date(2027, 0, 9, 10, 0, 0, 0)) // the device clock
    const serverTime = new Date(2027, 0, 9, 10, 0, 5, 0).toISOString() // the server is 5 s ahead
    const w = mount(PressClock, { props: { serverTime, pressedAt: null } })
    expect(w.find('.time').text()).toBe('10:00:05.0')
    expect(w.find('.label').text()).toBe('Live time')

    await vi.advanceTimersByTimeAsync(1300)
    expect(w.find('.time').text()).toBe('10:00:06.3')

    const pressedAt = new Date(2027, 0, 9, 10, 0, 6, 420).toISOString()
    await w.setProps({ pressedAt })
    await vi.advanceTimersByTimeAsync(2000)
    expect(w.find('.time').text()).toBe('10:00:06.4')
    expect(w.find('.label').text()).toBe('Button pressed at')
    expect(w.text()).toContain('not part of the draw')
  })
})
