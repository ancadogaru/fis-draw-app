import type { OfflineExport } from '@fis-draw/draw-core'
import { inject, ref, watch, type InjectionKey } from 'vue'
import { defaultRuleSetKey, findRuleSet, RULE_SETS, type RuleSetChoice } from '../data/ruleSets'
import { enterDice, isRestartConfirmed, lock, markFileSaved, press, reopen, setOfficialTime } from '../domain/ceremony'
import { newSession, type Session } from '../domain/session'
import { downloadJson } from '../io/browser'
import { buildExport, exportFileName } from '../io/drawFile'
import { importPastedStartList } from '../io/startListImport'
import type { SessionRepository } from '../storage/sessionRepository'
import { describeError } from '../utils/format'

export const StorageMessage = {
  NotKept: 'This browser does not keep data (private mode?). Do not close the tab until the file is saved.',
  AutosaveFailed: 'Autosave failed. Do not close the tab until the file is saved.',
} as const

/**
 * The state of the offline ceremony and the actions the screens call.
 * Views read from here and never touch storage, the file system or the clock directly.
 */
export function createDrawSessionStore(
  repository: SessionRepository,
  ruleSets: readonly RuleSetChoice[] = RULE_SETS,
  clock: () => Date = () => new Date(),
) {
  const session = ref<Session>(newSession())
  const loaded = ref(false)
  const error = ref('')
  const exported = ref<OfflineExport | null>(null)
  const ruleSetKey = ref(defaultRuleSetKey(ruleSets))

  /** Runs one step; a refusal is shown, never thrown. Returns whether the step went through. */
  function attempt(fn: () => void): boolean {
    error.value = ''
    try {
      fn()
      return true
    } catch (e) {
      error.value = describeError(e)
      return false
    }
  }

  async function init(): Promise<void> {
    try {
      const saved = await repository.load()
      if (saved) session.value = saved
    } catch {
      error.value = StorageMessage.NotKept
    }
    if (session.value.official_draw_time) exported.value = buildExport(session.value) // resumed after the time was typed
    loaded.value = true
  }

  // Autosave after every change, from the first keystroke on.
  watch(session, (v) => {
    if (loaded.value) repository.save(v).catch(() => (error.value = StorageMessage.AutosaveFailed))
  }, { deep: true })

  return {
    session, loaded, error, exported, ruleSetKey, ruleSets,
    init,

    usePastedStartList: (text: string) => attempt(() => { session.value.athletes = importPastedStartList(text) }),

    lock: () => attempt(() => {
      session.value.rule_set = findRuleSet(ruleSetKey.value, ruleSets)?.ruleSet ?? null
      lock(session.value, clock())
    }),

    reopen: () => attempt(() => reopen(session.value, clock())),

    enterDice: (first: string, second: string) => attempt(() => enterDice(session.value, clock(), first, second)),

    press: () => attempt(() => press(session.value, clock())),

    setOfficialTime: (time: string, reason: string) => attempt(() => {
      setOfficialTime(session.value, clock(), time, reason)
      exported.value = buildExport(session.value)
    }),

    saveFile(): void {
      if (!exported.value) return
      downloadJson(exportFileName(exported.value), exported.value)
      markFileSaved(session.value, clock(), exported.value.export_hash)
      exported.value = buildExport(session.value) // the log entry changes the hash: keep the file and the protocol the same
    },

    /** Archives this draw and starts an empty one, once the confirmation word is typed. */
    async startOver(confirmation: string): Promise<boolean> {
      if (!isRestartConfirmed(confirmation)) return false
      await repository.archive(session.value)
      session.value = newSession()
      exported.value = null
      return true
    },
  }
}

export type DrawSessionStore = ReturnType<typeof createDrawSessionStore>

export const DRAW_SESSION: InjectionKey<DrawSessionStore> = Symbol('drawSession')

export function useDrawSession(): DrawSessionStore {
  const store = inject(DRAW_SESSION)
  if (!store) throw new Error('useDrawSession() needs the store provided by App.vue.')
  return store
}
