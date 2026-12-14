const PLACEHOLDER = '–'
const MS_DIGITS = 3

/** Date and time in the browser's locale. */
export function localDateTime(iso: string): string {
  return new Date(iso).toLocaleString()
}

/** Full human-readable time to the millisecond, with the day and the time zone offset. */
export function stamp(iso: string | null): string {
  if (!iso) return PLACEHOLDER
  const t = new Date(iso)
  if (Number.isNaN(t.getTime())) return PLACEHOLDER
  const day = t.toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
  const time = t.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false })
  const zone = new Intl.DateTimeFormat(undefined, { timeZoneName: 'longOffset' }).formatToParts(t).find((p) => p.type === 'timeZoneName')?.value ?? ''
  return `${day}, ${time}.${String(t.getMilliseconds()).padStart(MS_DIGITS, '0')} (${zone})`
}

/** The last characters of an id, as shown in titles and links. */
export const SHORT_ID_LENGTH = 6
export function shortId(id: string): string {
  return id.slice(-SHORT_ID_LENGTH)
}

export function errorMessage(e: unknown): string {
  return (e as Error).message
}
