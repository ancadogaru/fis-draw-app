import { parseStartList, type AthleteInput } from '@fis-draw/draw-core'

/** A start list pasted from a spreadsheet; throws with every problem found, so nothing half-read is used. */
export function importPastedStartList(text: string): AthleteInput[] {
  const { athletes, errors } = parseStartList(text)
  if (errors.length) throw new Error(errors.join(' '))
  return athletes as unknown as AthleteInput[]
}
