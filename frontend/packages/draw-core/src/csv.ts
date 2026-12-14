/**
 * Start list pasted from a spreadsheet: one athlete per line,
 * FIS code; name; nation; birth year; then any seeding values named in the header.
 * Separators: tab, semicolon or comma. A header line is required.
 */
export function parseStartList(text: string): { athletes: Record<string, string | number>[]; errors: string[] } {
  const lines = text.split(/\r?\n/).map((line) => line.trim()).filter(Boolean)
  const errors: string[] = []
  if (lines.length < 2) return { athletes: [], errors: ['Paste a header line and at least one athlete.'] }
  const sep = lines[0]!.includes('\t') ? '\t' : lines[0]!.includes(';') ? ';' : ','
  const header = lines[0]!.split(sep).map((cell) => cell.trim().toLowerCase().replace(/\s+/g, '_'))
  for (const need of ['fis_code', 'name', 'nation', 'birth_year']) {
    if (!header.includes(need)) errors.push(`Header must include ${need}.`)
  }
  if (errors.length) return { athletes: [], errors }

  const athletes = lines.slice(1).map((line, row) => {
    const cells = line.split(sep).map((cell) => cell.trim())
    const athlete: Record<string, string | number> = {}
    header.forEach((field, column) => {
      const value = cells[column] ?? ''
      if (value === '') return
      athlete[field] = ['fis_code', 'name', 'nation'].includes(field) ? value : Number(value.replace(',', '.'))
      if (typeof athlete[field] === 'number' && Number.isNaN(athlete[field])) errors.push(`Line ${row + 2}: ${field} is not a number.`)
    })
    return athlete
  })
  return { athletes, errors }
}
