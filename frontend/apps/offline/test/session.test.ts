import { computeSeed, diceRandomness, draw, exportHashMatches, DrawInputError } from '@fis-draw/draw-core'
import { describe, expect, it } from 'vitest'
import { MAX_GAP_SECONDS } from '../src/config/constants'
import { RULE_SETS } from '../src/data/ruleSets'
import { enterDice, lock, press, reopen, setOfficialTime, windowOpen } from '../src/domain/ceremony'
import { newSession, SessionError, type Session } from '../src/domain/session'
import { buildExport, exportFileName, protocolCode } from '../src/io/drawFile'

const SECRET = 'a3f1c2d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90'
const T0 = new Date('2027-01-09T09:30:00Z')
const at = (sec: number) => new Date(T0.getTime() + sec * 1000)

function athletes(n: number) {
  return Array.from({ length: n }, (_, i) => ({
    fis_code: String(6500000 + i), name: `ATHLETE ${i}`, nation: 'SUI', birth_year: 2000, fis_points: 10 + i,
  }))
}

function ready(): Session {
  const s = newSession()
  s.competition = { name: 'Example GS', codex: '0042', place: 'Adelboden', date: '2027-01-09' }
  s.rule_set = RULE_SETS.find((r) => r.key === 'example-brief')!.ruleSet
  s.athletes = athletes(20)
  s.operator = 'TD'
  return s
}

function drawn(): Session {
  const s = ready()
  lock(s, T0, SECRET)
  enterDice(s, at(60), '3141592653', '31415 92653')
  press(s, at(120))
  return s
}

describe('offline session', () => {
  it('builds the example rule sets the server loads', () => {
    expect(RULE_SETS.map((r) => r.key)).toContain('example-brief')
    expect(RULE_SETS).toHaveLength(6)
  })

  it('runs lock, dice, press, official time, and the file recomputes', () => {
    const s = drawn()
    setOfficialTime(s, at(130), timeOf(at(125)), null)
    const e = buildExport(s)

    expect(exportHashMatches(e)).toBe(true)
    expect(e.format).toBe('fis-draw-offline/1')
    expect(e.time_difference_seconds).toBe(5)
    expect(e.gap_warning).toBe(false)
    // What the server does on import: recompute the seed from the secret and the dice, then the order.
    const seed = computeSeed(e.start_list_hash, e.rule_set_hash, e.server_secret, diceRandomness(e.dice), 0)
    expect(seed).toBe(e.seed)
    expect(draw(e.start_list, e.rule_set, seed).results.map((r) => [r.fis_code, r.start_order]))
      .toEqual(e.results.map((r) => [r.fis_code, r.start_order]))
    expect(e.event_log.map((x) => x.step)).toEqual(['locked', 'dice_entered', 'pressed', 'official_time'])
    expect(protocolCode(e)).toContain(e.export_hash)
    expect(exportFileName(e)).toBe(`0042-${e.official_draw_time.slice(0, 10)}-${e.export_hash.slice(0, 8)}.fisdraw.json`)
  })

  it('refuses a start list with the same FIS code twice at the lock', () => {
    const s = ready()
    s.athletes = [...athletes(3), { ...athletes(3)[0]!, fis_points: 99 }]
    expect(() => lock(s, T0, SECRET)).toThrow(DrawInputError)
    expect(s.phase).toBe('setup')
  })

  it('refuses a tie the rule set rejects at the lock, before any commitment', () => {
    const s = ready()
    s.rule_set = RULE_SETS.find((r) => r.key === 'example-reject-ties')!.ruleSet
    s.athletes[6]!.fis_points = s.athletes[7]!.fis_points
    expect(() => lock(s, T0, SECRET)).toThrow(DrawInputError)
    expect(s.commitment).toBeNull()
  })

  it('needs the dice typed twice the same, as ten digits', () => {
    const s = ready()
    lock(s, T0, SECRET)
    expect(() => enterDice(s, at(5), '3141592653', '3141592654')).toThrow(/differ/)
    expect(() => enterDice(s, at(5), '314159265', '314159265')).toThrow(/exactly 10 digits/)
    expect(() => press(s, at(6))).toThrow(/dice first/)
  })

  it('allows one press only', () => {
    const s = drawn()
    expect(() => press(s, at(130))).toThrow(SessionError)
  })

  it('closes the window after 10 minutes; reopening keeps the old commitment in the file', () => {
    const s = ready()
    lock(s, T0, SECRET)
    expect(windowOpen(s, at(600))).toBe(true)
    expect(() => enterDice(s, at(601), '3141592653', '3141592653')).toThrow(/window has closed/)
    const first = s.commitment
    reopen(s, at(700), 'b'.repeat(64))
    expect(s.commitment).not.toBe(first)
    expect(s.superseded).toMatchObject([{ commitment: first, reason: 'window_expired' }])
    enterDice(s, at(710), '1111111111', '1111111111')
    press(s, at(720))
    setOfficialTime(s, at(721), timeOf(at(720)), null)
    expect(buildExport(s).superseded).toHaveLength(1)
  })

  it('needs a reason when the official time is more than 60 s from the laptop', () => {
    const s = drawn()
    expect(() => setOfficialTime(s, at(200), timeOf(at(120 + MAX_GAP_SECONDS + 30)), null)).toThrow(/Explain/)
    setOfficialTime(s, at(200), timeOf(at(120 + MAX_GAP_SECONDS + 30)), 'Laptop clock is not synchronised')
    const e = buildExport(s)
    expect(e.gap_warning).toBe(true)
    expect(e.gap_reason).toBe('Laptop clock is not synchronised')
  })

  it('never lets the official time change the draw', () => {
    const a = drawn()
    const b = drawn()
    setOfficialTime(a, at(130), timeOf(at(121)), null)
    setOfficialTime(b, at(130), timeOf(at(400)), 'Official clock read late by the timekeeper')
    expect(buildExport(a).seed).toBe(buildExport(b).seed)
    expect(buildExport(a).results).toEqual(buildExport(b).results)
  })

  it('cannot export before the official time is typed', () => {
    expect(() => buildExport(drawn())).toThrow(/official time/)
  })
})

/** HH:MM:SS of a moment in the test machine's local time zone, as the TD would read it. */
function timeOf(d: Date): string {
  return [d.getHours(), d.getMinutes(), d.getSeconds()].map((n) => String(n).padStart(2, '0')).join(':')
}
