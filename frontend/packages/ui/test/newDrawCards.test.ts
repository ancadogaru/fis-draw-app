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
    const w = mount(AppHeader, { props: { title: 'FIS start order draw' }, slots: { default: '<a>Draws</a>', right: '<span>v2</span>' } })
    expect(w.find('header.bar').text()).toBe('FIS start order drawDrawsv2')
  })
})

describe('CompetitionCard', () => {
  it('edits the competition, draw type and rule set, and disables them all', async () => {
    const competition = ref({ name: '', codex: '' })
    const mode = ref<DrawMode>(DrawMode.Test)
    const ruleSet = ref<string | number>('a')
    const disabled = ref(false)
    const w = mount(defineComponent(() => () => h(CompetitionCard, {
      competition: competition.value, 'onUpdate:competition': (v: typeof competition.value) => (competition.value = v),
      mode: mode.value, 'onUpdate:mode': (v: DrawMode) => (mode.value = v),
      ruleSet: ruleSet.value, 'onUpdate:ruleSet': (v: string | number) => (ruleSet.value = v),
      ruleSetOptions: [{ value: 'a', label: 'A' }, { value: 2, label: 'B' }], resolved: resolveRuleSet(null), disabled: disabled.value,
    })))
    await w.find('#competition-name').setValue('Slalom')
    await w.find('#competition-codex').setValue('0042')
    await w.find('#draw-mode').setValue(DrawMode.Official)
    await w.find('#rule-set').setValue(2)
    expect(competition.value).toEqual({ name: 'Slalom', codex: '0042' })
    expect(mode.value).toBe('official')
    expect(ruleSet.value).toBe(2)
    expect(w.text()).toContain('Seeding by fis_points')
    disabled.value = true
    await w.vm.$nextTick()
    expect(w.find('fieldset').attributes('disabled')).toBeDefined()
  })
})

describe('StartListCard', () => {
  it('sends the pasted text, shows errors, and a column per seeding type present', async () => {
    const w = mount(StartListCard, {
      props: { athletes: [{ fis_code: '1', name: 'A', nation: 'AUT', birth_year: 2000, rank: 3 }, { fis_code: '2', name: 'B', nation: 'SUI', birth_year: 2001 }], errors: ['Bad line 3.'] },
      slots: { actions: '<button>Load the example athletes</button>' },
    })
    expect(w.find('h2').text()).toBe('Start list (2 athletes)')
    expect(w.findAll('th').map((t) => t.text())).toEqual(['FIS code', 'Name', 'Nation', 'Born', 'rank'])
    expect(w.findAll('tbody tr')[1]!.findAll('td').at(-1)!.text()).toBe('–')
    expect(w.find('.notice.bad').text()).toBe('Bad line 3.')
    expect(w.text()).toContain('Load the example athletes')
    await w.find('textarea').setValue('fis_code;name\n1;A')
    await w.findAll('button').find((b) => b.text() === 'Use pasted list')!.trigger('click')
    expect(w.emitted('use')).toEqual([['fis_code;name\n1;A']])
  })

  it('shows no table without athletes', () => {
    const w = mount(StartListCard, { props: { athletes: [], errors: [] } })
    expect(w.find('table').exists()).toBe(false)
    expect((w.find('textarea').element as HTMLTextAreaElement).value).toBe('fis_code;name;nation;birth_year;fis_points\n')
  })
})

describe('DrawNotices', () => {
  it('shows warnings, why the list cannot be drawn, and the error', () => {
    const w = mount(DrawNotices, { props: { warnings: [{ fis_codes: ['1', '2'], message: 'Same name.' }] as never, preflight: 'Tie.', error: 'Refused.' } })
    expect(w.findAll('.notice').map((n) => n.text())).toEqual(['Same name.', 'This list cannot be drawn with these rules: Tie.', 'Refused.'])
    expect(mount(DrawNotices, { props: { warnings: [], preflight: '', error: '' } }).find('.notice').exists()).toBe(false)
  })
})

describe('DiceInputs and StartButton', () => {
  it('types the rolls twice', async () => {
    const first = ref('')
    const second = ref('')
    const w = mount(defineComponent(() => () => h(DiceInputs, {
      rolls: 15, faces: 6, first: first.value, 'onUpdate:first': (v: string) => (first.value = v),
      second: second.value, 'onUpdate:second': (v: string) => (second.value = v),
    })))
    expect(w.find('label').text()).toBe('Rolls (15, each 1 to 6)')
    await w.find('#dice-first').setValue('123')
    await w.find('#dice-second').setValue('456')
    expect([first.value, second.value]).toEqual(['123', '456'])
  })

  it('START presses once enabled', async () => {
    const w = mount(StartButton, { props: { disabled: true } })
    expect(w.find('button').text()).toBe('START')
    expect(w.find('button').attributes('disabled')).toBeDefined()
    await w.setProps({ disabled: false })
    await w.find('button').trigger('click')
    expect(w.emitted('press')).toHaveLength(1)
  })
})
