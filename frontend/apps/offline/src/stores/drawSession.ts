import { parseStartList, type AthleteInput, type OfflineExport } from '@fis-draw/draw-core'
import { inject, ref, watch, type InjectionKey } from 'vue'
import { defaultRuleSetKey, findRuleSet, RULE_SETS, type RuleSetChoice } from '../data/ruleSets'
import { enterDice, lock, markFileSaved, press } from '../domain/ceremony'
import { Phase } from '../domain/enums'
import { isProtocolPhase, newSession, type Session } from '../domain/session'
import { downloadJson } from '../io/browser'
import { buildExport, exportFileName } from '../io/drawFile'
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
  /** Why the pasted start list could not be read, one line per problem. */
  const listErrors = ref<string[]>([])
  const ruleSetKey = ref(defaultRuleSetKey(ruleSets))

  /** Runs one step; a refusal is shown, never thrown. Returns whether the step went through. */
  function attempt(action: () => void): boolean {
    error.value = ''
    try {
      action()
      return true
    } catch (refusal) {
      error.value = describeError(refusal)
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
    if (isProtocolPhase(session.value.phase)) exported.value = buildExport(session.value) // resumed after the press
    loaded.value = true
  }

  // Autosave after every change, from the first keystroke on.
  watch(session, (current) => {
    if (loaded.value) repository.save(current).catch(() => (error.value = StorageMessage.AutosaveFailed))
  }, { deep: true })

  return {
    session, loaded, error, exported, listErrors, ruleSetKey, ruleSets,
    init,

    /** Reads the pasted list; why it could not be read goes to listErrors. Returns whether it was read. */
    usePastedStartList(text: string): boolean {
      const { athletes, errors } = parseStartList(text)
      listErrors.value = errors
      if (!errors.length) session.value.athletes = athletes as unknown as AthleteInput[]
      return !errors.length
    },

    lock: () => attempt(() => {
      session.value.rule_set = findRuleSet(ruleSetKey.value, ruleSets)?.ruleSet ?? null
      lock(session.value, clock())
    }),

    enterDice: (first: string, second: string) => attempt(() => enterDice(session.value, clock(), first, second)),

    press: () => attempt(() => {
      press(session.value, clock())
      exported.value = buildExport(session.value)
    }),

    saveFile(): void {
      if (!exported.value) return
      downloadJson(exportFileName(exported.value), exported.value)
      markFileSaved(session.value, clock(), exported.value.export_hash)
      exported.value = buildExport(session.value) // the log entry changes the hash: keep the file and the protocol the same
    },

    /** "New draw" in the header, as in the online app: this draw stays stored in the browser, and an empty one starts. */
    async newDraw(): Promise<void> {
      const current = session.value
      if (current.phase !== Phase.Setup || current.athletes.length) await repository.archive(current)
      session.value = newSession()
      exported.value = null
      listErrors.value = []
      error.value = ''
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
