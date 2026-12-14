const PLACEHOLDER = '–'

/** A stored ISO time as the laptop's local time of day, or a dash when there is none. */
export function timeOfDay(iso: string | null): string {
  return iso ? new Date(iso).toLocaleTimeString() : PLACEHOLDER
}

/** The message shown for a refused step, with the field details a DrawInputError carries. */
export function describeError(error: unknown): string {
  const details = (error as { errors?: Record<string, string[]> }).errors
  const extra = details ? Object.values(details).flat().join(' ') : ''
  return `${(error as Error).message} ${extra}`.trim()
}

export function splitHash(hash: string, chunk: number, parts: number): string {
  return Array.from({ length: parts }, (_, part) => hash.slice(part * chunk, (part + 1) * chunk)).join(' ')
}
