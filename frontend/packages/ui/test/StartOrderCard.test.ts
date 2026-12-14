import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import StartOrderCard from '../src/components/StartOrderCard.vue'
import type { StartOrderRow } from '../src/types'

const row = (start_order: number, group: number, rank: number | null): StartOrderRow =>
  ({ fis_code: String(start_order), name: 'N' + start_order, nation: 'AUT', birth_year: 2000, start_order, group, rank })
const groups = [
  { group: 1, from_rank: 1, to_rank: 2, order: 'random', extended: false },
  { group: 2, from_rank: 3, to_rank: 3, order: 'random', extended: true },
]

describe('StartOrderCard', () => {
  it('lists athletes by start order, marks where a new group starts, and prints', async () => {
    const wrapper = mount(StartOrderCard, { props: { athletes: [row(3, 2, null), row(1, 1, 2), row(2, 1, 1)], groups } })
    const rows = wrapper.findAll('tbody tr')
    expect(rows.map((tableRow) => tableRow.find('td').text())).toEqual(['1', '2', '3'])
    expect(rows.map((tableRow) => tableRow.classes('group-start'))).toEqual([false, false, true])
    expect(rows[2]!.findAll('td').at(-1)!.text()).toBe('–')
    expect(wrapper.text()).toContain('Group 1: ranks 1–2, random.')
    expect(wrapper.text()).toContain('(extended for a tie)')
    const print = vi.spyOn(window, 'print').mockImplementation(() => undefined)
    await wrapper.find('button').trigger('click')
    expect(print).toHaveBeenCalledOnce()
  })
})
