import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import AuditTrail from '../src/components/AuditTrail.vue'
import { testRouter } from './support/router'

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
            data: [
              { id: 100 - page, occurred_at: '2026-12-13T18:00:00.000000+00:00', action: 'draw.created', actor_label: params.get('actor') ?? 'td@x.org', subject_type: 'draw', subject_id: '01abc', subject_label: 'Sölden GS (1234)' },
              { id: 50, occurred_at: '2026-12-13T17:00:00.000000+00:00', action: 'auth.token_created', actor_label: 'td@x.org', subject_type: 'user', subject_id: '7', subject_label: null },
              { id: 49, occurred_at: '2026-12-13T16:00:00.000000+00:00', action: 'rule_set.published', actor_label: null, subject_type: null, subject_id: null, subject_label: null },
            ],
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
    const wrapper = mount(AuditTrail, { global: { plugins: [await testRouter()] } })
    await flushPromises()
    expect(calls).toEqual(['/audit-events/actors', '/audit-events?page=1&per_page=25'])
    expect(wrapper.findAll('[data-test=actor] option').map((option) => option.text())).toEqual(['Everyone', 'admin@x.org (1)', 'td@x.org (30)'])
    expect(wrapper.find('[data-test=page]').text()).toBe('Page 1 of 2 · 30 events')
    expect(wrapper.find('[data-test=prev]').attributes('disabled')).toBeDefined()

    const subjects = wrapper.findAll('[data-test=subject]')
    expect(subjects.map((cell) => cell.find('.subject-type').exists() ? cell.find('.subject-type').text() : '')).toEqual(['Draw', 'User', ''])
    expect(subjects[0].find('a').text()).toBe('Sölden GS (1234)')
    expect(subjects[1].text()).toContain('7')
    expect(subjects[0].find('a').attributes('href')).toBe('/draws/01abc')
    expect(subjects[1].find('a').exists()).toBe(false)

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
