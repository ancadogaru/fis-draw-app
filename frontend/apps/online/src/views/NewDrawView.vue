<script setup lang="ts">
import { isValidDice, normalizeDice, parseStartList, preflight as dryRun, resolveRuleSet, startListWarnings, type AthleteInput, type ResolvedRuleSet } from '@fis-draw/draw-core'
import { CompetitionCard, DiceInputs, DrawNotices, PressClock, StartButton, StartListCard, type RuleSetOption } from '@fis-draw/ui'
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { listAthletes, listRuleSets } from '../api/catalog'
import { createDraw, createDrawWithDice, newIdempotencyKey } from '../api/draws'
import { ApiError } from '../api/http'
import { ApiPath } from '../api/paths'
import { DrawMode } from '../domain/enums'
import { RoutePath } from '../router/routes'
import { forget, loadPending, remember, type PendingRequest } from '../storage/pendingRequests'
import type { RuleSetVersion } from '../types/catalog'
import type { DiceFallbackOffer, NewDrawRequest } from '../types/draw'
import { errorMessage } from '../utils/format'

const NO_RULE_SET = ''
const DEFAULT_RULE_SET_LABEL = 'Default: groups 1-7, 8-15, rest (FIS points)'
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
const ruleSetId = ref<string | number>(NO_RULE_SET)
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
const witnessList = computed(() => witnesses.value.split('\n').map((witness) => witness.trim()).filter(Boolean))
const diceRolls = computed(() => normalizeDice(dice.value))
const diceReady = computed(() => !!diceOffer.value && isValidDice(diceRolls.value, diceOffer.value.offer.dice_rolls, diceOffer.value.offer.dice_faces)
  && diceRolls.value === normalizeDice(diceAgain.value)
  && witnessList.value.length >= MIN_WITNESSES && diceReason.value.trim().length >= MIN_REASON_LENGTH)

onMounted(async () => {
  pending.value = loadPending()
  ruleSets.value = await listRuleSets()
})

async function loadExampleAthletes() {
  athletes.value = (await listAthletes()).map(({ gender, sector, ...athlete }) => athlete)
  csvErrors.value = []
}

function useCsv(text: string) {
  const parsed = parseStartList(text)
  csvErrors.value = parsed.errors
  if (!parsed.errors.length) athletes.value = parsed.athletes
}

const ruleSetOptions = computed<RuleSetOption[]>(() => [
  { value: NO_RULE_SET, label: DEFAULT_RULE_SET_LABEL },
  ...ruleSets.value.map((ruleSetVersion) => ({ value: ruleSetVersion.id, label: `${ruleSetVersion.name} (v${ruleSetVersion.version})` })),
])
const selectedRuleSet = computed(() => ruleSets.value.find((ruleSetVersion) => ruleSetVersion.id === ruleSetId.value))
const resolved = computed<ResolvedRuleSet | null>(() => {
  try { return resolveRuleSet(selectedRuleSet.value?.definition as never) } catch { return null }
})

/** A dry run in the browser, with a fixed seed: catches an undrawable list (for example a refused tie) before sending. */
const preflight = computed(() => dryRun(athletes.value as unknown as AthleteInput[], resolved.value))

/** Probable mistakes that do not block the draw (the API returns the same warnings). */
const warnings = computed(() => startListWarnings(athletes.value as never))

function body(): NewDrawRequest {
  const competitionFields = Object.fromEntries(Object.entries(competition.value).filter(([, value]) => value !== ''))
  return {
    athletes: athletes.value,
    mode: mode.value,
    ...(Object.keys(competitionFields).length ? { competition: competitionFields } : {}),
    ...(ruleSetId.value !== NO_RULE_SET ? { rule_set_id: Number(ruleSetId.value) } : {}),
  }
}

async function send(request: PendingRequest) {
  pressedAt.value = new Date().toISOString()
  busy.value = true
  error.value = ''
  try {
    const { id } = await createDraw(request.body as NewDrawRequest, request.key)
    forget(request.key)
    router.push(RoutePath.draw(id))
  } catch (failure) {
    if (failure instanceof ApiError && failure.unknownOutcome) {
      error.value = UNKNOWN_OUTCOME
      pending.value = loadPending()
    } else {
      forget(request.key)
      pending.value = loadPending()
      error.value = errorMessage(failure)
      pressedAt.value = null // nothing was drawn: the clock runs again
      const offer = failure instanceof ApiError ? (failure.body.dice_fallback as DiceFallbackOffer | undefined) : undefined
      if (offer) diceOffer.value = { offer, body: request.body as NewDrawRequest }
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
  } catch (failure) {
    error.value = failure instanceof ApiError && failure.unknownOutcome ? DICE_UNKNOWN_OUTCOME : errorMessage(failure)
  } finally {
    busy.value = false
  }
}

function submit() {
  diceOffer.value = null
  const request: PendingRequest = {
    key: newIdempotencyKey(),
    path: ApiPath.Draws,
    body: body(),
    startedAt: new Date().toISOString(),
    label: `Draw: ${competition.value.name || athletes.value.length + ' athletes'}`,
  }
  remember(request)
  send(request)
}
</script>

<template>
  <h1>New draw</h1>
  <p class="muted">
    How the order is drawn: when you press START, the draw waits for the next random number published by drand,
    a public randomness service run by independent organisations (the League of Entropy,
    <a href="https://drand.love" target="_blank" rel="noopener">https://drand.love</a>). drand publishes a new number every few seconds,
    and nobody, including us, can know or choose it before it is published. That number is combined with the start list and the
    rule set to shuffle each group. The draw page shows the drand number used, so anyone can check it on drand and recompute the same order.
  </p>

  <section v-for="request in pending" :key="request.key" class="card notice warn">
    <strong>Unfinished request:</strong> {{ request.label }}, started {{ new Date(request.startedAt).toLocaleString() }}.
    The answer never arrived. Resend it with the same key: if it was stored, you get the stored result, never a second draw.
    <p><button :disabled="busy" @click="send(request)">Resend</button>
      <button class="secondary" @click="forget(request.key); pending = loadPending()">Discard</button></p>
  </section>

  <CompetitionCard v-model:competition="competition" v-model:mode="mode" v-model:rule-set="ruleSetId"
    :rule-set-options="ruleSetOptions" :resolved="resolved" :disabled="busy" />
  <StartListCard :athletes="athletes" :errors="csvErrors" :disabled="busy" @use="useCsv">
    <template #actions><p><button class="secondary" @click="loadExampleAthletes">Load the example athletes</button></p></template>
  </StartListCard>
  <DrawNotices :warnings="warnings" :preflight="preflight" :error="error" />
  <section v-if="diceOffer" class="card notice warn">
    <h2>Draw with dice instead</h2>
    <p>The randomness beacon could not be reached, so nothing was drawn. You can draw the same start list with dice rolled in front of the jury.
      The dice are the only randomness: anyone can recompute the order from them.</p>
    <ol>
      <li>Roll an ordinary {{ diceOffer.offer.dice_faces }}-sided die {{ diceOffer.offer.dice_rolls }} times in front of the jury. Rolling several dice at once is fine: read them left to right.</li>
      <li>Type each roll (1 to {{ diceOffer.offer.dice_faces }}) in the order rolled, twice; spaces are ignored. They can be entered once: there is no second try.</li>
      <li>Available until {{ new Date(diceOffer.offer.expires_at).toLocaleTimeString() }}. After that, start a new draw.</li>
    </ol>
    <DiceInputs v-model:first="dice" v-model:second="diceAgain" :rolls="diceOffer.offer.dice_rolls" :faces="diceOffer.offer.dice_faces" />
    <label>Reason</label><input v-model="diceReason" />
    <label>Witnesses (one per line)</label>
    <textarea v-model="witnesses" rows="3" placeholder="Jury member names" />
    <p><button :disabled="busy || !diceReady" @click="drawWithDice">Draw with these dice</button></p>
  </section>
  <PressClock :pressed-at="pressedAt" large />
  <StartButton :disabled="busy || !athletes.length || !!preflight" @press="submit" />
</template>
