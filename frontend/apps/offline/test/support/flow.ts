/** Ten athletes as pasted from a spreadsheet. */
export const LIST = 'fis_code;name;nation;birth_year;fis_points\n' +
  Array.from({ length: 10 }, (_, index) => `${6500001 + index};Athlete ${index};${['SUI', 'AUT', 'ITA'][index % 3]};${1999 + (index % 4)};${(index + 1) * 3}`).join('\n')

export const DICE = '316254163254163'
