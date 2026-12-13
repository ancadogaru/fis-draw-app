<script setup lang="ts">
import { draw, DrawInputError, normalizeStartList, resolveRuleSet, startListWarnings, type ResolvedRuleSet } from '@fis-draw/draw-core'
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import PressClock from '../components/PressClock.vue'
import { api, ApiError, newIdempotencyKey } from '../lib/api'
import { parseStartList } from '@fis-draw/draw-core'
import { forget, loadPending, remember, type PendingRequest } from '../lib/pending'
import type { AthleteRow, DiceFallbackOffer, RuleSetVersion } from '../lib/types'

const router = useRouter()

const DICE_PATH = '/draws/dice'
/** As the API requires (StoreDiceDrawRequest). */
const MIN_WITNESSES = 1
const MIN_REASON_LENGTH = 10

const competition = ref({ name: '', codex: '' })
/** The moment START was clicked: the clock stops here; the server's drawn_at is the recorded time. */
const pressedAt = ref<string | null>(null)
const mode = ref<'official' | 'test'>('test')
const ruleSets = ref<RuleSetVersion[]>([])
const ruleSetId = ref<number | ''>('')
const csv = ref('fis_code;name;nation;birth_year;fis_points\n')
const athletes = ref<Record<string, unknown>[]>([])
const csvErrors = ref<string[]>([])
const error = ref('')
const busy = ref(false)
const pending = ref<PendingRequest[]>([])

/** The beacon was unreachable: the failed request, and the server's offer to draw it with witnessed dice instead. */
const diceOffer = ref<{ offer: DiceFallbackOffer; body: unknown } | null>(null)
const dice = ref('')
const diceAgain = ref('')
const witnesses = ref('')
const diceReason = ref('')
const witnessList = computed(() => witnesses.value.split('\n').map((w) => w.trim()).filter(Boolean))
const diceReady = computed(() => !!diceOffer.value && new RegExp(`^[0-9]{${diceOffer.value.offer.dice_digits}}$`).test(dice.value)
  && dice.value === diceAgain.value
  && witnessList.value.length >= MIN_WITNESSES && diceReason.value.trim().length >= MIN_REASON_LENGTH)

onMounted(async () => {
  pending.value = loadPending()
  ruleSets.value = (await api<{ data: RuleSetVersion[] }>('/rule-sets')).data.data
})

async function loadExampleAthletes() {
  const { data } = await api<{ data: AthleteRow[] }>('/athletes')
  athletes.value = data.data.map(({ gender, sector, ...a }) => a)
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
    draw(normalizeStartList(athletes.value as never), resolved.value, '0'.repeat(64))
    return ''
  } catch (e) {
    if (!(e instanceof DrawInputError)) return String(e)
    const details = Object.values(e.errors).flat()
    return details.length ? `${e.message} ${details.join(' ')}` : e.message
  }
})

/** Probable mistakes that do not block the draw (the API returns the same warnings). */
const warnings = computed(() => startListWarnings(athletes.value as never))

function body() {
  const c = Object.fromEntries(Object.entries(competition.value).filter(([, v]) => v !== ''))
  return {
    athletes: athletes.value,
    mode: mode.value,
    ...(Object.keys(c).length ? { competition: c } : {}),
    ...(ruleSetId.value !== '' ? { rule_set_id: ruleSetId.value } : {}),
  }
}

async function send(p: PendingRequest) {
  pressedAt.value = new Date().toISOString()
  busy.value = true
  error.value = ''
  try {
    const { data } = await api<{ id: string }>(p.path, { body: p.body, idempotencyKey: p.key })
    forget(p.key)
    router.push(`/draws/${data.id}`)
  } catch (e) {
    if (e instanceof ApiError && e.unknownOutcome) {
      error.value = 'No answer from the server. The draw may already be stored. Retry: the same request key is sent, so it cannot be drawn twice.'
      pending.value = loadPending()
    } else {
      forget(p.key)
      pending.value = loadPending()
      error.value = (e as Error).message
      pressedAt.value = null // nothing was drawn: the clock runs again
      const offer = e instanceof ApiError ? (e.body.dice_fallback as DiceFallbackOffer | undefined) : undefined
      if (offer) diceOffer.value = { offer, body: p.body }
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
    const { data } = await api<{ id: string }>(DICE_PATH, {
      body: { ...(failed as object), dice_fallback: { failure_id: offer.failure_id, dice: dice.value, witnesses: witnessList.value, reason: diceReason.value.trim() } },
    })
    router.push(`/draws/${data.id}`)
  } catch (e) {
    error.value = e instanceof ApiError && e.unknownOutcome
      ? 'No answer from the server. Send the same dice again: if the draw was stored, you get it back, never a second draw.'
      : (e as Error).message
  } finally {
    busy.value = false
  }
}

function submit() {
  diceOffer.value = null
  const p: PendingRequest = {
    key: newIdempotencyKey(),
    path: '/draws',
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
        <select v-model="mode"><option value="test">Test</option><option value="official">Official</option></select></div>
      <div><label>Rule set</label>
        <select v-model="ruleSetId">
          <option value="">Default: groups 1-7, 8-15, rest (FIS points)</option>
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
      The server has already fixed its secret; this is its fingerprint (commitment), shown before anyone rolls:
      <span class="hash">{{ diceOffer.offer.commitment }}</span></p>
    <ol>
      <li>Roll a ten-sided die (0–9) {{ diceOffer.offer.dice_digits }} times in front of the jury, or {{ diceOffer.offer.dice_digits }} dice in a row from left to right.</li>
      <li>Type the digits in the order rolled. They can be entered once: there is no second try.</li>
      <li>Available until {{ new Date(diceOffer.offer.expires_at).toLocaleTimeString() }}. After that, start a new draw.</li>
    </ol>
    <div class="row">
      <div><label>Dice ({{ diceOffer.offer.dice_digits }} digits)</label>
        <input v-model="dice" inputmode="numeric" :maxlength="diceOffer.offer.dice_digits" autocomplete="off" /></div>
      <div><label>Dice again (to catch a typo)</label>
        <input v-model="diceAgain" inputmode="numeric" :maxlength="diceOffer.offer.dice_digits" autocomplete="off" /></div>
    </div>
    <div class="row">
      <div><label>Reason</label><input v-model="diceReason" placeholder="e.g. drand unreachable at the team captains' meeting" /></div>
    </div>
    <label>Witnesses (one per line)</label>
    <textarea v-model="witnesses" rows="3" placeholder="Jury member names" />
    <p><button :disabled="busy || !diceReady" @click="drawWithDice">Draw with these dice</button></p>
  </section>
  <PressClock :server-time="null" :pressed-at="pressedAt" large />
  <p class="start-row">
    <button class="start" :disabled="busy || !athletes.length || !!preflight" @click="submit">START</button>
  </p>
</template>
