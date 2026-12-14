/** The large time-of-day clock both apps show at the press. The time is evidence only, never part of the seed. */

/** How often the clock redraws: fast enough that the milliseconds visibly run. */
export const CLOCK_TICK_MS = 31

const MS_DIGITS = 3
const TWO = 2

/** HH:MM:SS.mmm in the device's local time zone. */
export function clockTime(d: Date): string {
  const pad = (n: number, width: number = TWO) => String(n).padStart(width, '0')
  return `${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}.${pad(d.getMilliseconds(), MS_DIGITS)}`
}
