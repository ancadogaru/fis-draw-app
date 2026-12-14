/** Ten athletes as pasted from a spreadsheet. */
export const LIST = 'fis_code;name;nation;birth_year;fis_points\n' +
  Array.from({ length: 10 }, (_, i) => `${6500001 + i};Athlete ${i};${['SUI', 'AUT', 'ITA'][i % 3]};${1999 + (i % 4)};${(i + 1) * 3}`).join('\n')

export const DICE = '316254163254163'
