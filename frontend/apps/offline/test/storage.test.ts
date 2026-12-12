import 'fake-indexeddb/auto'
import { describe, expect, it } from 'vitest'
import { newSession } from '../src/session'
import { archiveSession, loadSession, saveSession } from '../src/storage'

describe('autosave', () => {
  it('keeps the session across a reload and archives it before a new draw', async () => {
    expect(await loadSession()).toBeNull()
    const s = newSession()
    s.competition.codex = '0042'
    await saveSession(s)
    expect((await loadSession())?.competition.codex).toBe('0042')

    s.seed = 'f'.repeat(64)
    await archiveSession(s)
    expect(await loadSession()).toBeNull()
  })
})
