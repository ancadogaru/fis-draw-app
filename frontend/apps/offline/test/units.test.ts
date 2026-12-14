import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import { describe, expect, it, vi } from 'vitest'
import { RULE_SETS, defaultRuleSetKey, findRuleSet } from '../src/data/ruleSets'
import { isRestartConfirmed, markFileSaved, press, setOfficialTime } from '../src/domain/ceremony'
import { Phase } from '../src/domain/enums'
import { SessionError, newSession, type Session } from '../src/domain/session'
import { buildExport, exportFileName, protocolCode } from '../src/io/drawFile'
import { qrSvg } from '../src/io/protocolQr'
import { MemoryStore } from '../src/storage/keyValueStore'
import { SessionRepository } from '../src/storage/sessionRepository'
import { DRAW_SESSION, StorageMessage, createDrawSessionStore, useDrawSession } from '../src/stores/drawSession'
import { describeError, splitHash, timeOfDay } from '../src/utils/format'
import { DICE, LIST } from './support/flow'

function drawnStore(now = new Date(2027, 0, 9, 10, 31, 0)) {
  const repository = new SessionRepository(new MemoryStore<Session>())
  const store = createDrawSessionStore(repository, RULE_SETS, () => now)
  return { store, repository }
}

async function ready(store: ReturnType<typeof drawnStore>['store']) {
  await store.init()
  store.usePastedStartList(LIST)
  store.lock()
  store.enterDice(DICE, DICE)
  store.press()
}

describe('draw session store, the file and errors', () => {
  it('builds the file when the official time is typed, and saving logs it', async () => {
    const { store } = drawnStore()
    await ready(store)
    const download = vi.fn()
    URL.createObjectURL = vi.fn(() => 'blob:x')
    URL.revokeObjectURL = download
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)

    store.saveFile()
    expect(click).not.toHaveBeenCalled() // nothing to save before the official time

    expect(store.setOfficialTime('10:31:05', '')).toBe(true)
    const before = store.exported.value!
    expect(before.time_difference_seconds).toBe(5)
    store.saveFile()
    expect(click).toHaveBeenCalledOnce()
    expect(download).toHaveBeenCalledWith('blob:x')
    expect(store.session.value.phase).toBe(Phase.Exported)
    expect(store.session.value.event_log.at(-1)).toMatchObject({ step: 'file_saved', values: { export_hash: before.export_hash } })
    expect(store.exported.value!.export_hash).not.toBe(before.export_hash) // the file now carries the save in its log
    click.mockRestore()
  })

  it('refuses to lock without a rule set it knows', async () => {
    const { store } = drawnStore()
    await store.init()
    store.usePastedStartList(LIST)
    store.ruleSetKey.value = 'no-such-rule-set'
    expect(store.lock()).toBe(false)
    expect(store.error.value).toBe('Choose a rule set.')
    expect(store.session.value.phase).toBe(Phase.Setup)
  })

  it('shows the field details of a refused start list', async () => {
    const { store } = drawnStore()
    await store.init()
    store.usePastedStartList('fis_code;name;nation;birth_year\n1;A;AUT;2000\n1;B;AUT;2001')
    expect(store.lock()).toBe(false)
    expect(store.error.value).toMatch(/^The start list has the same FIS code more than once\. FIS code 1 appears more than once/)
  })

  it('warns when an autosave fails', async () => {
    const { store, repository } = drawnStore()
    await store.init()
    vi.spyOn(repository, 'save').mockRejectedValue(new Error('quota'))
    store.session.value.operator = 'TD'
    await nextTick()
    await Promise.resolve()
    expect(store.error.value).toBe(StorageMessage.AutosaveFailed)
  })

  it('does not autosave before the saved session is read', async () => {
    const { store, repository } = drawnStore()
    const save = vi.spyOn(repository, 'save')
    store.session.value.operator = 'typed early'
    await nextTick()
    expect(save).not.toHaveBeenCalled()
  })

  it('needs the store provided by the app', () => {
    expect(() => mount({ setup: () => useDrawSession(), render: () => null })).toThrow('useDrawSession() needs the store provided by App.vue.')
    const { store } = drawnStore()
    const w = mount({ setup: () => ({ s: useDrawSession() }), render: () => null }, { global: { provide: { [DRAW_SESSION as symbol]: store } } })
    expect((w.vm as unknown as { s: unknown }).s).toBe(store)
  })
})

describe('ceremony steps refused out of order', () => {
  it('press: needs the lock, the dice, and only once', async () => {
    expect(() => press(newSession(), new Date())).toThrow('Lock the start list first.')
    const { store } = drawnStore()
    await store.init()
    store.usePastedStartList(LIST)
    store.lock()
    expect(() => press(store.session.value, new Date())).toThrow('Enter the dice first.')
    expect(store.press()).toBe(false)
    store.enterDice(DICE, DICE)
    expect(store.enterDice(DICE, DICE)).toBe(true) // the dice can be retyped until the press
    store.press()
    expect(() => press(store.session.value, new Date())).toThrow('The draw was already made.')
    expect(store.enterDice(DICE, DICE)).toBe(false)
    expect(store.error.value).toBe('Lock the start list first.')
  })

  it('official time and saving need the draw', () => {
    expect(() => setOfficialTime(newSession(), new Date(), '10:00', null)).toThrow('Make the draw first.')
    expect(() => markFileSaved(newSession(), new Date(), 'h')).toThrow(SessionError)
  })

  it('accepts the restart word in any case, with spaces', () => {
    expect(isRestartConfirmed(' new ')).toBe(true)
    expect(isRestartConfirmed('NEW')).toBe(true)
    expect(isRestartConfirmed('news')).toBe(false)
    expect(isRestartConfirmed('')).toBe(false)
  })
})

describe('the draw file', () => {
  async function exported(competition: Session['competition']) {
    const { store } = drawnStore()
    await ready(store)
    store.session.value.competition = competition
    store.session.value.operator = '  '
    store.setOfficialTime('10:31:05', '')
    return store.exported.value!
  }

  it('names the file after the codex, without unsafe characters', async () => {
    const e = await exported({ codex: '../00 42' })
    expect(exportFileName(e)).toBe(`0042-${e.official_draw_time.slice(0, 10)}-${e.export_hash.slice(0, 8)}.fisdraw.json`)
  })

  it('leaves an empty competition out, and names the file "draw"', async () => {
    const e = await exported({ name: '', codex: '' })
    expect(e.competition).toBeNull()
    expect(e.operator).toBeNull()
    expect(exportFileName(e)).toMatch(/^draw-/)
    expect(protocolCode(e).split('|')).toEqual(['fis-draw-offline/2', '', e.official_draw_time, e.seed, e.export_hash])
  })

  it('cannot be built before the draw', () => {
    expect(() => buildExport(newSession())).toThrow('Make the draw first.')
  })

  it('puts a scannable QR code on the protocol', () => {
    const svg = qrSvg('fis-draw-offline/2|0042|2027-01-09T09:31:05.000Z|seed|hash')
    expect(svg).toMatch(/^<svg[^>]*viewBox=/)
    expect(svg).toContain('<path')
    expect(qrSvg('a')).not.toBe(svg)
  })
})

describe('rule set choices', () => {
  const choice = (key: string) => ({ key, name: key, description: '', ruleSet: RULE_SETS[0]!.ruleSet })

  it('selects the default when it is built in, else the first, else nothing', () => {
    expect(defaultRuleSetKey()).toBe('example-brief')
    expect(defaultRuleSetKey([choice('b'), choice('a')])).toBe('b')
    expect(defaultRuleSetKey([])).toBe('')
    expect(findRuleSet('a', [choice('a')])?.key).toBe('a')
    expect(findRuleSet('x', [choice('a')])).toBeUndefined()
  })

  it('lists every built-in rule set by name', () => {
    const names = RULE_SETS.map((r) => r.name)
    expect(names).toEqual([...names].sort((a, b) => a.localeCompare(b)))
    expect(RULE_SETS.every((r) => r.ruleSet.name === r.name)).toBe(true)
  })
})

describe('format', () => {
  it('shows a time of day or a dash', () => {
    expect(timeOfDay(null)).toBe('–')
    expect(timeOfDay('2027-01-09T09:31:00Z')).toBe(new Date('2027-01-09T09:31:00Z').toLocaleTimeString())
  })

  it('adds the field details to the message', () => {
    expect(describeError(new Error('Refused.'))).toBe('Refused.')
    expect(describeError(Object.assign(new Error('Refused.'), { errors: { a: ['One.'], b: ['Two.', 'Three.'] } }))).toBe('Refused. One. Two. Three.')
  })

  it('splits a hash into groups to read out', () => {
    expect(splitHash('0123456789abcdef0123', 8, 2)).toBe('01234567 89abcdef')
  })
})
