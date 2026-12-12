/**
 * Start list pasted from a spreadsheet: one athlete per line,
 * FIS code; name; nation; birth year; then any seeding values named in the header.
 * Separators: tab, semicolon or comma. A header line is required.
 */
export function parseStartList(text: string): { athletes: Record<string, string | number>[]; errors: string[] } {
  const lines = text.split(/\r?\n/).map((l) => l.trim()).filter(Boolean)
  const errors: string[] = []
  if (lines.length < 2) return { athletes: [], errors: ['Paste a header line and at least one athlete.'] }
  const sep = lines[0]!.includes('\t') ? '\t' : lines[0]!.includes(';') ? ';' : ','
  const header = lines[0]!.split(sep).map((h) => h.trim().toLowerCase().replace(/\s+/g, '_'))
  for (const need of ['fis_code', 'name', 'nation', 'birth_year']) {
    if (!header.includes(need)) errors.push(`Header must include ${need}.`)
  }
  if (errors.length) return { athletes: [], errors }

  const athletes = lines.slice(1).map((line, i) => {
    const cells = line.split(sep).map((c) => c.trim())
    const a: Record<string, string | number> = {}
    header.forEach((h, j) => {
      const v = cells[j] ?? ''
      if (v === '') return
      a[h] = ['fis_code', 'name', 'nation'].includes(h) ? v : Number(v.replace(',', '.'))
      if (typeof a[h] === 'number' && Number.isNaN(a[h])) errors.push(`Line ${i + 2}: ${h} is not a number.`)
    })
    return a
  })
  return { athletes, errors }
}
