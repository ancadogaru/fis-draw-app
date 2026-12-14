import { computeSeed, diceRandomness, draw, exportHashMatches, DrawInputError } from '@fis-draw/draw-core'
import { describe, expect, it } from 'vitest'
import { RULE_SETS } from '../src/data/ruleSets'
import { enterDice, lock, press } from '../src/domain/ceremony'
import { newSession, SessionError, type Session } from '../src/domain/session'
import { buildExport, exportFileName, protocolCode } from '../src/io/drawFile'

const START_TIME = new Date('2027-01-09T09:30:00Z')
const secondsAfterStart = (sec: number) => new Date(START_TIME.getTime() + sec * 1000)

function athletes(count: number) {
  return Array.from({ length: count }, (_, index) => ({
    fis_code: String(6500000 + index), name: `ATHLETE ${index}`, nation: 'SUI', birth_year: 2000, fis_points: 10 + index,
  }))
}

function ready(): Session {
  const session = newSession()
  session.competition = { name: 'Example GS', codex: '0042' }
  session.rule_set = RULE_SETS.find((choice) => choice.key === 'example-brief')!.ruleSet
  session.athletes = athletes(20)
  return session
}

function drawn(): Session {
  const session = ready()
  lock(session, START_TIME)
  enterDice(session, secondsAfterStart(60), '316254162534126', '31625 41625 34126')
  press(session, secondsAfterStart(120))
  return session
}

describe('offline session', () => {
  it('builds the example rule sets the server loads', () => {
    expect(RULE_SETS.map((choice) => choice.key)).toContain('example-brief')
    expect(RULE_SETS).toHaveLength(6)
  })

  it('runs lock, dice, press, and the file recomputes', () => {
    const session = drawn()
    const exported = buildExport(session)

    expect(exportHashMatches(exported)).toBe(true)
    expect(exported.format).toBe('fis-draw-offline/2')
    expect(exported).not.toHaveProperty('server_secret')
    expect(exported.locked_at).toBe(START_TIME.toISOString())
    expect(exported.laptop_draw_time).toBe(secondsAfterStart(120).toISOString())
    expect(exported).not.toHaveProperty('official_draw_time')
    // What the server does on import: recompute the seed from the dice, then the order.
    const seed = computeSeed(exported.start_list_hash, exported.rule_set_hash, diceRandomness(exported.dice), 0)
    expect(seed).toBe(exported.seed)
    expect(draw(exported.start_list, exported.rule_set, seed).results.map((choice) => [choice.fis_code, choice.start_order]))
      .toEqual(exported.results.map((choice) => [choice.fis_code, choice.start_order]))
    expect(exported.event_log.map((entry) => entry.step)).toEqual(['locked', 'dice_entered', 'pressed'])
    expect(protocolCode(exported)).toContain(exported.export_hash)
    expect(exportFileName(exported)).toBe(`0042-${exported.laptop_draw_time.slice(0, 10)}-${exported.export_hash.slice(0, 8)}.fisdraw.json`)
  })

  it('refuses a start list with the same FIS code twice at the lock', () => {
    const session = ready()
    session.athletes = [...athletes(3), { ...athletes(3)[0]!, fis_points: 99 }]
    expect(() => lock(session, START_TIME)).toThrow(DrawInputError)
    expect(session.phase).toBe('setup')
  })

  it('refuses a tie the rule set rejects at the lock, before anything is read out', () => {
    const session = ready()
    session.rule_set = RULE_SETS.find((choice) => choice.key === 'example-reject-ties')!.ruleSet
    session.athletes[6]!.fis_points = session.athletes[7]!.fis_points
    expect(() => lock(session, START_TIME)).toThrow(DrawInputError)
    expect(session.start_list_hash).toBeNull()
  })

  it('needs the dice typed twice the same, as 15 rolls of 1 to 6', () => {
    const session = ready()
    lock(session, START_TIME)
    expect(() => enterDice(session, secondsAfterStart(5), '316254162534126', '316254162534125')).toThrow(/differ/)
    expect(() => enterDice(session, secondsAfterStart(5), '31625416253412', '31625416253412')).toThrow(/exactly 15 rolls/)
    expect(() => enterDice(session, secondsAfterStart(5), '316254162534120', '316254162534120')).toThrow(/1 to 6/)
    expect(() => press(session, secondsAfterStart(6))).toThrow(/dice first/)
  })

  it('allows one press only', () => {
    const session = drawn()
    expect(() => press(session, secondsAfterStart(130))).toThrow(SessionError)
  })

  it('has no time limit between the lock and the press', () => {
    const session = ready()
    lock(session, START_TIME)
    enterDice(session, secondsAfterStart(3600), '111111111111111', '111111111111111')
    press(session, secondsAfterStart(3601))
    expect(session.phase).toBe('drawn')
  })

  it('can export right after the press', () => {
    expect(buildExport(drawn()).seed).toMatch(/^[0-9a-f]{64}$/)
  })
})
