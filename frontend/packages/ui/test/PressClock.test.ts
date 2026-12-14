import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import PressClock from '../src/components/PressClock.vue'

afterEach(() => vi.useRealTimers())

describe('PressClock', () => {
  it('runs on the server clock and stops at the recorded press time', async () => {
    vi.useFakeTimers()
    vi.setSystemTime(new Date(2027, 0, 9, 10, 0, 0, 0)) // the device clock
    const serverTime = new Date(2027, 0, 9, 10, 0, 5, 0).toISOString() // the server is 5 s ahead
    const wrapper = mount(PressClock, { props: { serverTime, pressedAt: null } })
    expect(wrapper.find('.time').text()).toBe('10:00:05.000')
    expect(wrapper.find('.label').text()).toBe('Time of day')

    await vi.advanceTimersByTimeAsync(1302) // 42 ticks of 31 ms
    expect(wrapper.find('.time').text()).toBe('10:00:06.302')

    const pressedAt = new Date(2027, 0, 9, 10, 0, 6, 420).toISOString()
    await wrapper.setProps({ pressedAt })
    await vi.advanceTimersByTimeAsync(2000)
    expect(wrapper.find('.time').text()).toBe('10:00:06.420')
    expect(wrapper.find('.label').text()).toBe('Button pressed at')
    expect(wrapper.text()).toContain('not part of the draw')
    wrapper.unmount()
  })

  it('runs on the device clock without a server, and names the clock', () => {
    vi.useFakeTimers()
    vi.setSystemTime(new Date(2027, 0, 9, 10, 0, 0, 0))
    const wrapper = mount(PressClock, { props: { pressedAt: null, clock: 'laptop clock', large: true } })
    expect(wrapper.find('.time').text()).toBe('10:00:00.000')
    expect(wrapper.find('.label').text()).toBe('Time of day (laptop clock)')
    expect(wrapper.classes()).toContain('large')
    wrapper.unmount()
  })
})
