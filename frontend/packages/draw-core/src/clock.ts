/** The large time-of-day clock both apps show at the press. The time is evidence only, never part of the seed. */

/** How often the clock redraws: fast enough that the milliseconds visibly run. */
export const CLOCK_TICK_MS = 31

const MS_DIGITS = 3
const TWO = 2

/** HH:MM:SS.mmm in the device's local time zone. */
export function clockTime(date: Date): string {
  const pad = (part: number, width: number = TWO) => String(part).padStart(width, '0')
  return `${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}.${pad(date.getMilliseconds(), MS_DIGITS)}`
}
