import { describe, expect, it } from 'vitest'
import * as ui from '../src'

describe('@fis-draw/ui', () => {
  it('exports every shared component', () => {
    expect(Object.keys(ui).sort()).toEqual([
      'AppHeader', 'CompetitionCard', 'DiceInputs', 'DrawNotices', 'PressClock', 'StartButton', 'StartListCard', 'StartOrderCard',
    ])
    for (const c of Object.values(ui)) expect(c).toHaveProperty('render')
  })
})
