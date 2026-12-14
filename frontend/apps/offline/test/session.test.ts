import { computeSeed, diceRandomness, draw, exportHashMatches, DrawInputError } from '@fis-draw/draw-core'
import { describe, expect, it } from 'vitest'
import { MAX_GAP_SECONDS } from '../src/config/constants'
import { RULE_SETS } from '../src/data/ruleSets'
import { enterDice, lock, press, setOfficialTime } from '../src/domain/ceremony'
import { newSession, SessionError, type Session } from '../src/domain/session'
import { buildExport, exportFileName, protocolCode } from '../src/io/drawFile'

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
  lock(s, T0)
  enterDice(s, at(60), '316254162534126', '31625 41625 34126')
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
    expect(e.format).toBe('fis-draw-offline/2')
    expect(e).not.toHaveProperty('server_secret')
    expect(e.locked_at).toBe(T0.toISOString())
    expect(e.time_difference_seconds).toBe(5)
    expect(e.gap_warning).toBe(false)
    // What the server does on import: recompute the seed from the dice, then the order.
    const seed = computeSeed(e.start_list_hash, e.rule_set_hash, diceRandomness(e.dice), 0)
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
    expect(() => lock(s, T0)).toThrow(DrawInputError)
    expect(s.phase).toBe('setup')
  })

  it('refuses a tie the rule set rejects at the lock, before anything is read out', () => {
    const s = ready()
    s.rule_set = RULE_SETS.find((r) => r.key === 'example-reject-ties')!.ruleSet
    s.athletes[6]!.fis_points = s.athletes[7]!.fis_points
    expect(() => lock(s, T0)).toThrow(DrawInputError)
    expect(s.start_list_hash).toBeNull()
  })

  it('needs the dice typed twice the same, as 15 rolls of 1 to 6', () => {
    const s = ready()
    lock(s, T0)
    expect(() => enterDice(s, at(5), '316254162534126', '316254162534125')).toThrow(/differ/)
    expect(() => enterDice(s, at(5), '31625416253412', '31625416253412')).toThrow(/exactly 15 rolls/)
    expect(() => enterDice(s, at(5), '316254162534120', '316254162534120')).toThrow(/1 to 6/)
    expect(() => press(s, at(6))).toThrow(/dice first/)
  })

  it('allows one press only', () => {
    const s = drawn()
    expect(() => press(s, at(130))).toThrow(SessionError)
  })

  it('has no time limit between the lock and the press', () => {
    const s = ready()
    lock(s, T0)
    enterDice(s, at(3600), '111111111111111', '111111111111111')
    press(s, at(3601))
    expect(s.phase).toBe('drawn')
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
