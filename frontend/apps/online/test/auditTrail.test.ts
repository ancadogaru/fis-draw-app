import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import AuditTrail from '../src/components/AuditTrail.vue'

const calls: string[] = []
vi.mock('../src/api/client', async () => {
  const { withQuery } = await import('../src/api/http')
  return {
    apiClient: {
      get: vi.fn(async (base: string, query?: Record<string, string | number | undefined>) => {
        const path = withQuery(base, query)
        calls.push(path)
        if (path === '/audit-events/actors') {
          return { status: 200, headers: new Headers(), data: { data: [{ actor: 'admin@x.org', events: 1 }, { actor: 'td@x.org', events: 30 }] } }
        }
        const params = new URLSearchParams(path.split('?')[1])
        const page = Number(params.get('page'))
        const total = params.get('actor') === 'admin@x.org' ? 1 : 30
        return {
          status: 200, headers: new Headers(),
          data: {
            data: [{ id: 100 - page, occurred_at: '2026-12-13T18:00:00.000000+00:00', action: 'draw.created', actor_label: params.get('actor') ?? 'td@x.org', subject_id: 'd' }],
            meta: { page, last_page: Math.ceil(total / 25), per_page: 25, total },
          },
        }
      }),
    },
  }
})

afterEach(() => { calls.length = 0 })

describe('AuditTrail', () => {
  it('pages through the trail and filters by who', async () => {
    const wrapper = mount(AuditTrail)
    await flushPromises()
    expect(calls).toEqual(['/audit-events/actors', '/audit-events?page=1&per_page=25'])
    expect(wrapper.findAll('[data-test=actor] option').map((option) => option.text())).toEqual(['Everyone', 'admin@x.org (1)', 'td@x.org (30)'])
    expect(wrapper.find('[data-test=page]').text()).toBe('Page 1 of 2 · 30 events')
    expect(wrapper.find('[data-test=prev]').attributes('disabled')).toBeDefined()

    await wrapper.find('[data-test=next]').trigger('click')
    await flushPromises()
    expect(calls.at(-1)).toBe('/audit-events?page=2&per_page=25')
    expect(wrapper.find('[data-test=page]').text()).toBe('Page 2 of 2 · 30 events')
    expect(wrapper.find('[data-test=next]').attributes('disabled')).toBeDefined()

    await wrapper.find('[data-test=actor]').setValue('admin@x.org')
    await flushPromises()
    expect(calls.at(-1)).toBe('/audit-events?page=1&per_page=25&actor=admin%40x.org')
    expect(wrapper.find('[data-test=page]').text()).toBe('Page 1 of 1 · 1 event')
  })
})
