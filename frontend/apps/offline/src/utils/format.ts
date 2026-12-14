import { SECONDS_PER_MINUTE } from '../config/constants'

const PLACEHOLDER = '–'

/** A stored ISO time as the laptop's local time of day, or a dash when there is none. */
export function timeOfDay(iso: string | null): string {
  return iso ? new Date(iso).toLocaleTimeString() : PLACEHOLDER
}

/** M:SS, for the window countdown. */
export function minutesSeconds(totalSeconds: number): string {
  return `${Math.floor(totalSeconds / SECONDS_PER_MINUTE)}:${String(totalSeconds % SECONDS_PER_MINUTE).padStart(2, '0')}`
}

/** The message shown for a refused step, with the field details a DrawInputError carries. */
export function describeError(e: unknown): string {
  const details = (e as { errors?: Record<string, string[]> }).errors
  const extra = details ? Object.values(details).flat().join(' ') : ''
  return `${(e as Error).message} ${extra}`.trim()
}

export function splitHash(hash: string, chunk: number, parts: number): string {
  return Array.from({ length: parts }, (_, i) => hash.slice(i * chunk, (i + 1) * chunk)).join(' ')
}
