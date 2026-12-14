import { describe, expect, it } from 'vitest'
import * as uiExports from '../src'

describe('@fis-draw/ui', () => {
  it('exports every shared component', () => {
    expect(Object.keys(uiExports).sort()).toEqual([
      'AppHeader', 'CompetitionCard', 'DiceInputs', 'DrawNotices', 'PressClock', 'StartButton', 'StartListCard', 'StartOrderCard',
    ])
    for (const component of Object.values(uiExports)) expect(component).toHaveProperty('render')
  })
})
