import { MS_PER_DAY, MS_PER_SECOND } from '../config/constants'

const CLOCK_TIME = /^(\d{1,2}):(\d{2})(?::(\d{2}))?$/
const MAX_HOUR = 23
const MAX_MINUTE_OR_SECOND = 59

interface ClockTime { hours: number; minutes: number; seconds: number }

/** HH:MM or HH:MM:SS as read off the official clock, or null when it is not a valid time of day. */
export function parseClockTime(text: string): ClockTime | null {
  const m = CLOCK_TIME.exec(text.trim())
  if (!m) return null
  const time = { hours: +m[1]!, minutes: +m[2]!, seconds: +(m[3] ?? 0) }
  if (time.hours > MAX_HOUR || time.minutes > MAX_MINUTE_OR_SECOND || time.seconds > MAX_MINUTE_OR_SECOND) return null
  return time
}

/**
 * The official moment of the press: the typed time of day on the laptop's date.
 * Around midnight the nearest day is meant.
 */
export function officialMoment(laptopIso: string, time: ClockTime): Date {
  const laptop = new Date(laptopIso)
  const official = new Date(laptop)
  official.setHours(time.hours, time.minutes, time.seconds, 0)
  const halfDay = MS_PER_DAY / 2
  if (official.getTime() - laptop.getTime() > halfDay) official.setTime(official.getTime() - MS_PER_DAY)
  if (laptop.getTime() - official.getTime() > halfDay) official.setTime(official.getTime() + MS_PER_DAY)
  return official
}

/** Seconds from the laptop clock to the official clock (positive: the official clock is later). */
export function secondsBetween(laptopIso: string, official: Date): number {
  return Math.round((official.getTime() - new Date(laptopIso).getTime()) / MS_PER_SECOND)
}

/** The gap the typed time would give, for a live hint; null while the text is not a time yet. */
export function previewTimeDifference(laptopIso: string | null, text: string): number | null {
  const time = parseClockTime(text)
  if (!laptopIso || !time) return null
  return secondsBetween(laptopIso, officialMoment(laptopIso, time))
}
