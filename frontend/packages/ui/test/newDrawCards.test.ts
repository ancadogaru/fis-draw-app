import { DrawMode, resolveRuleSet } from '@fis-draw/draw-core'
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { defineComponent, h, ref } from 'vue'
import AppHeader from '../src/components/AppHeader.vue'
import CompetitionCard from '../src/components/CompetitionCard.vue'
import DiceInputs from '../src/components/DiceInputs.vue'
import DrawNotices from '../src/components/DrawNotices.vue'
import StartButton from '../src/components/StartButton.vue'
import StartListCard from '../src/components/StartListCard.vue'

describe('AppHeader', () => {
  it('shows the title, the navigation and the right side', () => {
    const wrapper = mount(AppHeader, { props: { title: 'FIS start order draw' }, slots: { default: '<a>Draws</a>', right: '<span>v2</span>' } })
    expect(wrapper.find('header.bar').text()).toBe('FIS start order drawDrawsv2')
  })
})

describe('CompetitionCard', () => {
  it('edits the competition, draw type and rule set, and disables them all', async () => {
    const competition = ref({ name: '', codex: '' })
    const mode = ref<DrawMode>(DrawMode.Test)
    const ruleSet = ref<string | number>('a')
    const disabled = ref(false)
    const wrapper = mount(defineComponent(() => () => h(CompetitionCard, {
      competition: competition.value, 'onUpdate:competition': (value: typeof competition.value) => (competition.value = value),
      mode: mode.value, 'onUpdate:mode': (value: DrawMode) => (mode.value = value),
      ruleSet: ruleSet.value, 'onUpdate:ruleSet': (value: string | number) => (ruleSet.value = value),
      ruleSetOptions: [{ value: 'a', label: 'A' }, { value: 2, label: 'B' }], resolved: resolveRuleSet(null), disabled: disabled.value,
    })))
    await wrapper.find('#competition-name').setValue('Slalom')
    await wrapper.find('#competition-codex').setValue('0042')
    await wrapper.find('#draw-mode').setValue(DrawMode.Official)
    await wrapper.find('#rule-set').setValue(2)
    expect(competition.value).toEqual({ name: 'Slalom', codex: '0042' })
    expect(mode.value).toBe('official')
    expect(ruleSet.value).toBe(2)
    expect(wrapper.text()).toContain('Seeding by fis_points')
    disabled.value = true
    await wrapper.vm.$nextTick()
    expect(wrapper.find('fieldset').attributes('disabled')).toBeDefined()
  })
})

describe('StartListCard', () => {
  it('sends the pasted text, shows errors, and a column per seeding type present', async () => {
    const wrapper = mount(StartListCard, {
      props: { athletes: [{ fis_code: '1', name: 'A', nation: 'AUT', birth_year: 2000, rank: 3 }, { fis_code: '2', name: 'B', nation: 'SUI', birth_year: 2001 }], errors: ['Bad line 3.'] },
      slots: { actions: '<button>Load the example athletes</button>' },
    })
    expect(wrapper.find('h2').text()).toBe('Start list (2 athletes)')
    expect(wrapper.findAll('th').map((header) => header.text())).toEqual(['FIS code', 'Name', 'Nation', 'Born', 'rank'])
    expect(wrapper.findAll('tbody tr')[1]!.findAll('td').at(-1)!.text()).toBe('–')
    expect(wrapper.find('.notice.bad').text()).toBe('Bad line 3.')
    expect(wrapper.text()).toContain('Load the example athletes')
    await wrapper.find('textarea').setValue('fis_code;name\n1;A')
    await wrapper.findAll('button').find((found) => found.text() === 'Use pasted list')!.trigger('click')
    expect(wrapper.emitted('use')).toEqual([['fis_code;name\n1;A']])
  })

  it('shows no table without athletes', () => {
    const wrapper = mount(StartListCard, { props: { athletes: [], errors: [] } })
    expect(wrapper.find('table').exists()).toBe(false)
    expect((wrapper.find('textarea').element as HTMLTextAreaElement).value).toBe('fis_code;name;nation;birth_year;fis_points\n')
  })
})

describe('DrawNotices', () => {
  it('shows warnings, why the list cannot be drawn, and the error', () => {
    const wrapper = mount(DrawNotices, { props: { warnings: [{ fis_codes: ['1', '2'], message: 'Same name.' }] as never, preflight: 'Tie.', error: 'Refused.' } })
    expect(wrapper.findAll('.notice').map((notice) => notice.text())).toEqual(['Same name.', 'This list cannot be drawn with these rules: Tie.', 'Refused.'])
    expect(mount(DrawNotices, { props: { warnings: [], preflight: '', error: '' } }).find('.notice').exists()).toBe(false)
  })
})

describe('DiceInputs and StartButton', () => {
  it('types the rolls twice', async () => {
    const first = ref('')
    const second = ref('')
    const wrapper = mount(defineComponent(() => () => h(DiceInputs, {
      rolls: 15, faces: 6, first: first.value, 'onUpdate:first': (value: string) => (first.value = value),
      second: second.value, 'onUpdate:second': (value: string) => (second.value = value),
    })))
    expect(wrapper.find('label').text()).toBe('Rolls (15, each 1 to 6)')
    await wrapper.find('#dice-first').setValue('123')
    await wrapper.find('#dice-second').setValue('456')
    expect([first.value, second.value]).toEqual(['123', '456'])
  })

  it('START presses once enabled', async () => {
    const wrapper = mount(StartButton, { props: { disabled: true } })
    expect(wrapper.find('button').text()).toBe('START')
    expect(wrapper.find('button').attributes('disabled')).toBeDefined()
    await wrapper.setProps({ disabled: false })
    await wrapper.find('button').trigger('click')
    expect(wrapper.emitted('press')).toHaveLength(1)
  })
})
