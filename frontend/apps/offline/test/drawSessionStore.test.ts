import { nextTick } from 'vue'
import { describe, expect, it, vi } from 'vitest'
import { RULE_SETS } from '../src/data/ruleSets'
import { Phase } from '../src/domain/enums'
import type { Session } from '../src/domain/session'
import { MemoryStore } from '../src/storage/keyValueStore'
import { SessionRepository } from '../src/storage/sessionRepository'
import { createDrawSessionStore, StorageMessage } from '../src/stores/drawSession'

const LIST = 'fis_code;name;nation;birth_year;fis_points\n6500001;A;SUI;2000;10\n6500002;B;AUT;2001;12\n6500003;C;ITA;2002;14'

function setup() {
  let now = new Date('2027-01-09T09:30:00Z')
  const repository = new SessionRepository(new MemoryStore<Session>())
  const store = createDrawSessionStore(repository, RULE_SETS, () => now)
  return { store, repository, advance: (sec: number) => { now = new Date(now.getTime() + sec * 1000) } }
}

describe('draw session store', () => {
  it('runs the ceremony through its actions and autosaves every change', async () => {
    const { store, repository, advance } = setup()
    await store.init()
    expect(store.ruleSetKey.value).toBe('example-brief')

    expect(store.usePastedStartList(LIST)).toBe(true)
    expect(store.lock()).toBe(true)
    expect(store.session.value.phase).toBe(Phase.Locked)
    advance(30)
    expect(store.enterDice('123456123456123', '123456123456124')).toBe(false)
    expect(store.error.value).toMatch(/differ/)
    expect(store.enterDice('123456123456123', '123456123456123')).toBe(true)
    expect(store.error.value).toBe('')
    advance(30)
    store.press()
    expect(store.session.value.phase).toBe(Phase.Drawn)

    await nextTick()
    expect((await repository.load())?.phase).toBe(Phase.Drawn)
  })

  it('shows a refused pasted list instead of throwing', () => {
    const { store } = setup()
    expect(store.usePastedStartList('fis_code,name\n1,A')).toBe(false)
    expect(store.listErrors.value).toContain('Header must include nation.')
    expect(store.session.value.athletes).toEqual([])
  })

  it('warns when the browser keeps nothing', async () => {
    const repository = new SessionRepository(new MemoryStore<Session>())
    vi.spyOn(repository, 'load').mockRejectedValue(new Error('blocked'))
    const store = createDrawSessionStore(repository)
    await store.init()
    expect(store.error.value).toBe(StorageMessage.NotKept)
    expect(store.loaded.value).toBe(true)
  })

  it('New draw keeps the current draw in the browser and starts an empty one', async () => {
    const { store, repository } = setup()
    await store.init()
    store.session.value.competition.codex = '0042'
    store.usePastedStartList(LIST)
    store.lock()
    store.enterDice('123456123456123', '123456123456123')
    store.press()
    const archive = vi.spyOn(repository, 'archive')
    await store.newDraw()
    expect(archive).toHaveBeenCalledOnce()
    expect(store.session.value.phase).toBe(Phase.Setup)
    expect(store.session.value.competition).toEqual({ name: '', codex: '' })
    expect(store.exported.value).toBeNull()
  })

  it('New draw on an empty page archives nothing', async () => {
    const { store, repository } = setup()
    await store.init()
    const archive = vi.spyOn(repository, 'archive')
    await store.newDraw()
    expect(archive).not.toHaveBeenCalled()
  })
})
