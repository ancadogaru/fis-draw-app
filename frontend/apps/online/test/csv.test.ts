import { describe, expect, it } from 'vitest'
import { parseStartList } from '@fis-draw/draw-core'

describe('parseStartList', () => {
  it('reads semicolon, tab or comma lists with a header', () => {
    const { athletes, errors } = parseStartList('FIS code;Name;Nation;Birth year;FIS points\n6540001;BRENNER Lukas;usa;2003;0,73\n6540002;KESSLER Marco;SUI;2001;')
    expect(errors).toEqual([])
    expect(athletes).toEqual([
      { fis_code: '6540001', name: 'BRENNER Lukas', nation: 'usa', birth_year: 2003, fis_points: 0.73 },
      { fis_code: '6540002', name: 'KESSLER Marco', nation: 'SUI', birth_year: 2001 },
    ])
    expect(parseStartList('fis_code\tname\tnation\tbirth_year\n1\tA\tAUT\t2000').athletes).toHaveLength(1)
  })
  it('needs the four identity columns', () => {
    expect(parseStartList('fis_code,name\n1,A').errors).toContain('Header must include nation.')
  })
  it('reports a value that is not a number', () => {
    expect(parseStartList('fis_code,name,nation,birth_year,fis_points\n1,A,AUT,2000,abc').errors[0]).toMatch(/Line 2: fis_points/)
  })
})
