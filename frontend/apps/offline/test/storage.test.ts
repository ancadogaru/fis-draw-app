import 'fake-indexeddb/auto'
import { describe, expect, it } from 'vitest'
import { newSession } from '../src/domain/session'
import { browserSessionRepository } from '../src/storage/sessionRepository'

describe('autosave', () => {
  it('keeps the session across a reload and archives it before a new draw', async () => {
    const repository = browserSessionRepository()
    expect(await repository.load()).toBeNull()
    const session = newSession()
    session.competition.codex = '0042'
    await repository.save(session)
    expect((await browserSessionRepository().load())?.competition.codex).toBe('0042')

    session.seed = 'f'.repeat(64)
    await repository.archive(session)
    expect(await repository.load()).toBeNull()
  })
})
