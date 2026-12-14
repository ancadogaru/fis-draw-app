<script setup lang="ts">
import { draw, DrawInputError, isValidDice, normalizeDice, normalizeStartList, resolveRuleSet, startListWarnings, type ResolvedRuleSet } from '@fis-draw/draw-core'
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import PressClock from '../components/PressClock.vue'
import { listAthletes, listRuleSets } from '../api/catalog'
import { createDraw, createDrawWithDice, newIdempotencyKey } from '../api/draws'
import { ApiError } from '../api/http'
import { ApiPath } from '../api/paths'
import { parseStartList } from '@fis-draw/draw-core'
import { DrawMode } from '../domain/enums'
import { RoutePath } from '../router/routes'
import { forget, loadPending, remember, type PendingRequest } from '../storage/pendingRequests'
import type { RuleSetVersion } from '../types/catalog'
import type { DiceFallbackOffer, NewDrawRequest } from '../types/draw'
import { errorMessage } from '../utils/format'

const CSV_TEMPLATE = 'fis_code;name;nation;birth_year;fis_points\n'
/** The dry run uses a fixed seed: it only checks that the list can be drawn. */
const DRY_RUN_SEED = '0'.repeat(64)
const NO_RULE_SET = ''
/** As the API requires (StoreDiceDrawRequest). */
const MIN_WITNESSES = 1
const MIN_REASON_LENGTH = 10
const DICE_UNKNOWN_OUTCOME = 'No answer from the server. Send the same dice again: if the draw was stored, you get it back, never a second draw.'
const UNKNOWN_OUTCOME = 'No answer from the server. The draw may already be stored. Retry: the same request key is sent, so it cannot be drawn twice.'

const router = useRouter()

const competition = ref({ name: '', codex: '' })
/** The moment START was clicked: the clock stops here; the server's drawn_at is the recorded time. */
const pressedAt = ref<string | null>(null)
const mode = ref<DrawMode>(DrawMode.Test)
const ruleSets = ref<RuleSetVersion[]>([])
const ruleSetId = ref<number | typeof NO_RULE_SET>(NO_RULE_SET)
const csv = ref(CSV_TEMPLATE)
const athletes = ref<Record<string, unknown>[]>([])
const csvErrors = ref<string[]>([])
const error = ref('')
const busy = ref(false)
const pending = ref<PendingRequest[]>([])

/** The beacon was unreachable: the failed request, and the server's offer to draw it with witnessed dice instead. */
const diceOffer = ref<{ offer: DiceFallbackOffer; body: NewDrawRequest } | null>(null)
const dice = ref('')
const diceAgain = ref('')
const witnesses = ref('')
const diceReason = ref('')
const witnessList = computed(() => witnesses.value.split('\n').map((w) => w.trim()).filter(Boolean))
const diceRolls = computed(() => normalizeDice(dice.value))
const diceReady = computed(() => !!diceOffer.value && isValidDice(diceRolls.value, diceOffer.value.offer.dice_rolls, diceOffer.value.offer.dice_faces)
  && diceRolls.value === normalizeDice(diceAgain.value)
  && witnessList.value.length >= MIN_WITNESSES && diceReason.value.trim().length >= MIN_REASON_LENGTH)

onMounted(async () => {
  pending.value = loadPending()
  ruleSets.value = await listRuleSets()
})

async function loadExampleAthletes() {
  athletes.value = (await listAthletes()).map(({ gender, sector, ...a }) => a)
  csvErrors.value = []
}

function useCsv() {
  const parsed = parseStartList(csv.value)
  csvErrors.value = parsed.errors
  if (!parsed.errors.length) athletes.value = parsed.athletes
}

const selectedRuleSet = computed(() => ruleSets.value.find((r) => r.id === ruleSetId.value))
const resolved = computed<ResolvedRuleSet | null>(() => {
  try { return resolveRuleSet(selectedRuleSet.value?.definition as never) } catch { return null }
})

/** A dry run in the browser, with a fixed seed: catches an undrawable list (for example a refused tie) before sending. */
const preflight = computed(() => {
  if (!athletes.value.length || !resolved.value) return ''
  try {
    draw(normalizeStartList(athletes.value as never), resolved.value, DRY_RUN_SEED)
    return ''
  } catch (e) {
    if (!(e instanceof DrawInputError)) return String(e)
    const details = Object.values(e.errors).flat()
    return details.length ? `${e.message} ${details.join(' ')}` : e.message
  }
})

/** Probable mistakes that do not block the draw (the API returns the same warnings). */
const warnings = computed(() => startListWarnings(athletes.value as never))

function body(): NewDrawRequest {
  const c = Object.fromEntries(Object.entries(competition.value).filter(([, v]) => v !== ''))
  return {
    athletes: athletes.value,
    mode: mode.value,
    ...(Object.keys(c).length ? { competition: c } : {}),
    ...(ruleSetId.value !== NO_RULE_SET ? { rule_set_id: ruleSetId.value } : {}),
  }
}

async function send(p: PendingRequest) {
  pressedAt.value = new Date().toISOString()
  busy.value = true
  error.value = ''
  try {
    const { id } = await createDraw(p.body as NewDrawRequest, p.key)
    forget(p.key)
    router.push(RoutePath.draw(id))
  } catch (e) {
    if (e instanceof ApiError && e.unknownOutcome) {
      error.value = UNKNOWN_OUTCOME
      pending.value = loadPending()
    } else {
      forget(p.key)
      pending.value = loadPending()
      error.value = errorMessage(e)
      pressedAt.value = null // nothing was drawn: the clock runs again
      const offer = e instanceof ApiError ? (e.body.dice_fallback as DiceFallbackOffer | undefined) : undefined
      if (offer) diceOffer.value = { offer, body: p.body as NewDrawRequest }
    }
  } finally {
    busy.value = false
  }
}

async function drawWithDice() {
  if (!diceOffer.value) return
  const { offer, body: failed } = diceOffer.value
  busy.value = true
  error.value = ''
  try {
    const { id } = await createDrawWithDice(failed, {
      failure_id: offer.failure_id, dice: diceRolls.value, witnesses: witnessList.value, reason: diceReason.value.trim(),
    })
    router.push(RoutePath.draw(id))
  } catch (e) {
    error.value = e instanceof ApiError && e.unknownOutcome ? DICE_UNKNOWN_OUTCOME : errorMessage(e)
  } finally {
    busy.value = false
  }
}

function submit() {
  diceOffer.value = null
  const p: PendingRequest = {
    key: newIdempotencyKey(),
    path: ApiPath.Draws,
    body: body(),
    startedAt: new Date().toISOString(),
    label: `Draw: ${competition.value.name || athletes.value.length + ' athletes'}`,
  }
  remember(p)
  send(p)
}
</script>

<template>
  <h1>New draw</h1>
  <p class="muted">
    The randomness comes from drand, a public randomness beacon run by independent organisations (League of Entropy):
    <a href="https://drand.love" target="_blank" rel="noopener">https://drand.love</a>
  </p>

  <section v-for="p in pending" :key="p.key" class="card notice warn">
    <strong>Unfinished request:</strong> {{ p.label }}, started {{ new Date(p.startedAt).toLocaleString() }}.
    The answer never arrived. Resend it with the same key: if it was stored, you get the stored result, never a second draw.
    <p><button :disabled="busy" @click="send(p)">Resend</button>
      <button class="secondary" @click="forget(p.key); pending = loadPending()">Discard</button></p>
  </section>

  <section class="card">
    <h2>Competition</h2>
    <div class="row">
      <div><label>Competition name</label><input v-model="competition.name" placeholder="e.g. Men's Giant Slalom, FIS race" /></div>
      <div><label>FIS codex</label><input v-model="competition.codex" placeholder="e.g. 0042" /></div>
    </div>
    <div class="row">
      <div><label>Draw type</label>
        <select v-model="mode"><option :value="DrawMode.Test">Test</option><option :value="DrawMode.Official">Official</option></select></div>
      <div><label>Rule set</label>
        <select v-model="ruleSetId">
          <option :value="NO_RULE_SET">Default: groups 1-7, 8-15, rest (FIS points)</option>
          <option v-for="r in ruleSets" :key="r.id" :value="r.id">{{ r.name }} (v{{ r.version }})</option>
        </select></div>
    </div>
    <p v-if="resolved" class="muted">
      Seeding by {{ resolved.seeding_field }} ({{ resolved.seeding_order }}), ties: {{ resolved.tie_policy }}.
      Groups: <span v-for="g in resolved.groups" :key="g.from">{{ g.from }}–{{ g.to ?? 'end' }} {{ g.order }}; </span>
    </p>
  </section>

  <section class="card">
    <h2>Start list ({{ athletes.length }} athletes)</h2>
    <p><button class="secondary" @click="loadExampleAthletes">Load the example athletes</button></p>
    <label>Or paste from a spreadsheet (header line first)</label>
    <textarea v-model="csv" rows="6" />
    <p><button class="secondary" @click="useCsv">Use pasted list</button></p>
    <p v-for="e in csvErrors" :key="e" class="notice bad">{{ e }}</p>
    <table v-if="athletes.length">
      <thead><tr><th>FIS code</th><th>Name</th><th>Nation</th><th>Born</th><th class="num">FIS points</th></tr></thead>
      <tbody>
        <tr v-for="a in athletes" :key="String(a.fis_code)">
          <td>{{ a.fis_code }}</td><td>{{ a.name }}</td><td>{{ a.nation }}</td><td>{{ a.birth_year }}</td>
          <td class="num">{{ a.fis_points ?? '–' }}</td>
        </tr>
      </tbody>
    </table>
  </section>

  <p v-for="w in warnings" :key="w.fis_codes.join()" class="notice warn">{{ w.message }}</p>
  <p v-if="preflight" class="notice bad">This list cannot be drawn with these rules: {{ preflight }}</p>
  <p v-if="error" class="notice bad">{{ error }}</p>
  <section v-if="diceOffer" class="card notice warn">
    <h2>Draw with dice instead</h2>
    <p>The randomness beacon could not be reached, so nothing was drawn. You can draw the same start list with dice rolled in front of the jury.
      The dice are the only randomness: anyone can recompute the order from them.</p>
    <ol>
      <li>Roll an ordinary {{ diceOffer.offer.dice_faces }}-sided die {{ diceOffer.offer.dice_rolls }} times in front of the jury. Rolling several dice at once is fine: read them left to right.</li>
      <li>Type each roll (1 to {{ diceOffer.offer.dice_faces }}) in the order rolled, twice; spaces are ignored. They can be entered once: there is no second try.</li>
      <li>Available until {{ new Date(diceOffer.offer.expires_at).toLocaleTimeString() }}. After that, start a new draw.</li>
    </ol>
    <div class="row">
      <div><label>Rolls ({{ diceOffer.offer.dice_rolls }}, each 1 to {{ diceOffer.offer.dice_faces }})</label>
        <input v-model="dice" inputmode="numeric" autocomplete="off" /></div>
      <div><label>Dice again (to catch a typo)</label>
        <input v-model="diceAgain" inputmode="numeric" autocomplete="off" /></div>
    </div>
    <label>Reason</label><input v-model="diceReason" placeholder="e.g. drand unreachable at the team captains' meeting" />
    <label>Witnesses (one per line)</label>
    <textarea v-model="witnesses" rows="3" placeholder="Jury member names" />
    <p><button :disabled="busy || !diceReady" @click="drawWithDice">Draw with these dice</button></p>
  </section>
  <PressClock :server-time="null" :pressed-at="pressedAt" large />
  <p class="start-row">
    <button class="start" :disabled="busy || !athletes.length || !!preflight" @click="submit">START</button>
  </p>
</template>
