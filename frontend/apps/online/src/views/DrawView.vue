<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import StartOrderTable from '../components/StartOrderTable.vue'
import { api, ApiError } from '../lib/api'
import { canDraw } from '../lib/session'
import { VERIFICATION_LABEL, type Draw } from '../lib/types'
import { verifyInBrowser, type Check } from '../lib/verify'

const props = defineProps<{ id: string }>()
const d = ref<Draw | null>(null)

interface DiceFallbackDetails { failure_id: string; beacon: string; reason: string; witnesses: string[]; entered_by: string }
/** Set when the draw used witnessed dice because the randomness beacon was unreachable. */
const fallback = computed(() => (d.value?.details?.randomness_fallback as DiceFallbackDetails | undefined) ?? null)
const error = ref('')
const browserChecks = ref<Check[] | null>(null)
const serverCheck = ref<{ verified: boolean; level: string; checks: Record<string, boolean>; note: string } | null>(null)
const confirming = ref(false)

async function load() {
  error.value = ''
  try {
    d.value = (await api<Draw>(`/draws/${props.id}`)).data
  } catch (e) {
    error.value = e instanceof ApiError && e.status === 404
      ? 'This draw does not exist, or it is not public yet because the Technical Delegate has not confirmed it.'
      : (e as Error).message
  }
}
onMounted(load)
watch(() => props.id, load)

// The server decides who may confirm (the official who drew, or an admin) and answers 403 otherwise.
const mayConfirm = computed(() => !!d.value && !d.value.acknowledged && d.value.status === 'completed' && canDraw())

async function confirm() {
  confirming.value = true
  try {
    d.value = (await api<Draw>(`/draws/${props.id}/acknowledge`, { method: 'POST' })).data
  } catch (e) {
    error.value = (e as Error).message
    await load()
  } finally {
    confirming.value = false
  }
}

async function verify() {
  if (!d.value) return
  browserChecks.value = verifyInBrowser(d.value)
  serverCheck.value = (await api<typeof serverCheck.value & object>(`/draws/${props.id}/verify`)).data
}

// The page's CSP forbids inline handlers (onclick=...), so the button calls this.
function printPage(): void { window.print() }

/** Full human-readable time to the millisecond, with the day and the time zone offset. */
function stamp(iso: string | null): string {
  if (!iso) return '–'
  const t = new Date(iso)
  if (Number.isNaN(t.getTime())) return '–'
  const day = t.toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
  const time = t.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false })
  const zone = new Intl.DateTimeFormat(undefined, { timeZoneName: 'longOffset' }).formatToParts(t).find((p) => p.type === 'timeZoneName')?.value ?? ''
  return `${day}, ${time}.${String(t.getMilliseconds()).padStart(3, '0')} (${zone})`
}

// drand quicknet: round 1 at the genesis time, then one round every 3 seconds.
const QUICKNET = { chain: '52db9ba70e0cc0f6eaf7803dd07447a1f5477735fd3f661792ba94600c84e971', genesis: 1692803367, period: 3 }
const drandRound = computed(() => {
  const x = d.value?.evidence.external
  if (!x || x.source !== 'drand' || x.round === null) return null
  const known = x.chain_hash === QUICKNET.chain
  return {
    round: x.round,
    publishedAt: known ? new Date((QUICKNET.genesis + (x.round - 1) * QUICKNET.period) * 1000).toISOString() : null,
    url: `https://api.drand.sh/${x.chain_hash}/public/${x.round}`,
  }
})

const title = computed(() => d.value?.competition?.name ?? `Draw ${props.id.slice(-6)}`)
</script>

<template>
  <p v-if="error" class="notice bad">{{ error }}</p>
  <template v-if="d">
    <h1>{{ title }} <span v-if="d.mode === 'test'" class="pill warn">test draw</span></h1>
    <p class="muted">
      {{ d.competition?.codex }} {{ d.competition?.place }} {{ d.competition?.date }} ·
      drawn {{ new Date(d.drawn_at ?? d.created_at).toLocaleString() }} by {{ d.created_by }} ·
      {{ d.source }}, {{ VERIFICATION_LABEL[d.verification] ?? d.verification }}
    </p>

    <p v-for="w in d.warnings ?? []" :key="w.fis_codes.join()" class="notice warn">{{ w.message }}</p>
    <section v-if="!d.acknowledged && d.status === 'completed'" class="notice warn">
      <strong>Not confirmed yet.</strong> This draw is stored but not public until the Technical Delegate confirms it reached their screen.
      <p v-if="mayConfirm"><button :disabled="confirming" @click="confirm">I have this start order on my screen: confirm</button></p>
      <p v-else class="muted">Only the official who made the draw, or an admin, can confirm it.</p>
    </section>
    <section v-if="d.status === 'superseded'" class="notice bad">
      <strong>Superseded.</strong> This draw was replaced
      <template v-if="d.superseded_by"> by <RouterLink :to="`/draws/${d.superseded_by}`">draw {{ d.superseded_by.slice(-6) }}</RouterLink></template>.
      It stays on record.
    </section>
    <section v-if="fallback" class="notice warn">
      <strong>Witnessed dice.</strong> The randomness beacon ({{ fallback.beacon }}) could not be reached, so dice rolled in front of the jury
      were the outside randomness. Dice: <span class="hash">{{ d.details?.dice }}</span>.
      Witnesses: {{ fallback.witnesses.join(', ') }}. Entered by {{ fallback.entered_by }}. Reason: {{ fallback.reason }}
    </section>
    <section v-if="d.supersedes_draw_id" class="notice warn">
      Replaces <RouterLink :to="`/draws/${d.supersedes_draw_id}`">draw {{ d.supersedes_draw_id.slice(-6) }}</RouterLink>.
      Reason: {{ d.supersede_reason }}
    </section>

    <section class="card">
      <h2>Start order</h2>
      <p class="muted">
        <span v-for="g in d.groups" :key="g.group">Group {{ g.group }}: ranks {{ g.from_rank }}–{{ g.to_rank }}, {{ g.order }}<span v-if="g.extended"> (extended for a tie)</span>. </span>
      </p>
      <StartOrderTable :athletes="d.athletes" />
      <p><button class="secondary no-print" @click="printPage">Print</button></p>
    </section>

    <section class="card">
      <h2>Check this draw</h2>
      <p class="muted">Your browser recomputes the start order from the published evidence with its own copy of the algorithm, and the server runs its checks too.</p>
      <p><button @click="verify">Verify</button></p>
      <table v-if="browserChecks">
        <thead><tr><th>Recomputed in this browser</th><th /></tr></thead>
        <tbody>
          <tr v-for="c in browserChecks" :key="c.label">
            <td>{{ c.label }} <span class="muted">{{ c.detail }}</span></td>
            <td><span class="pill" :class="c.ok === null ? 'warn' : c.ok ? 'ok' : 'bad'">{{ c.ok === null ? 'n/a' : c.ok ? 'ok' : 'FAILED' }}</span></td>
          </tr>
        </tbody>
      </table>
      <template v-if="serverCheck">
        <p><strong>Server:</strong> <span class="pill" :class="serverCheck.verified ? 'ok' : 'warn'">{{ serverCheck.verified ? 'verified' : 'not verifiable' }}</span>
          {{ serverCheck.note }}</p>
      </template>
    </section>

    <section class="card">
      <h2>Evidence</h2>
      <table>
        <tbody>
          <tr v-if="d.source === 'offline'"><th>Official time of the press</th><td>{{ stamp(d.drawn_at) }}<br /><span class="muted">Typed by the TD. Laptop clock: {{ stamp(String(d.details?.laptop_draw_time ?? '')) }}. Not part of the seed.</span></td></tr>
          <tr v-else-if="d.source === 'manual'"><th>Drawn at</th><td>{{ stamp(d.drawn_at) }}<br /><span class="muted">Entered by the TD.</span></td></tr>
          <tr v-else><th>START pressed at</th><td>{{ stamp(d.drawn_at) }}<br /><span class="muted">Server clock when the request arrived. Recorded only, not part of the seed.</span></td></tr>
          <tr v-if="drandRound"><th>drand round</th><td>
            Round {{ drandRound.round }}<template v-if="drandRound.publishedAt">, published {{ stamp(drandRound.publishedAt) }}</template><br />
            <span class="muted">drand numbers its values: a new round every 3 seconds. The draw uses the first round published after START.
              Check it: <a :href="drandRound.url" target="_blank" rel="noopener">{{ drandRound.url }}</a></span>
          </td></tr>
          <tr><th>Algorithm</th><td><span class="hash">{{ d.evidence.algorithm }}</span><br /><span class="muted">Fisher–Yates shuffle. Hash function for every value below: SHA-256. Random numbers: SHA-256(seed, counter), unbiased by rejection sampling.</span></td></tr>
          <tr><th>Start list hash</th><td><span class="hash">{{ d.evidence.start_list_hash }}</span><br /><span class="muted">SHA-256 of the start list as canonical JSON (RFC 8785).</span></td></tr>
          <tr><th>Rule set hash</th><td><span class="hash">{{ d.evidence.rule_set_hash }}</span><br /><span class="muted">SHA-256 of the rule set as canonical JSON (RFC 8785).</span></td></tr>
          <tr><th>Commitment</th><td><span class="hash">{{ d.evidence.commitment ?? '–' }}</span><br /><span class="muted">SHA-256 of the server secret.</span></td></tr>
          <tr><th>Server secret</th><td><span class="hash">{{ d.evidence.server_secret ?? '–' }}</span><br /><span class="muted">32 random bytes chosen by the server before the randomness was known.</span></td></tr>
          <tr><th>{{ d.evidence.external.source === 'dice' ? 'Dice random value' : 'drand random value' }}</th><td><span class="hash">{{ d.evidence.external.randomness }}</span><br />
            <span class="muted">{{ d.evidence.external.source === 'dice'
              ? 'SHA-256 of the dice digits as typed. It goes into the seed.'
              : 'The random number drand published for this round: SHA-256 of the round\'s signature, so anyone can check it. It goes into the seed.' }}</span></td></tr>
          <tr><th>Seed</th><td><span class="hash">{{ d.evidence.seed ?? '–' }}</span><br /><span class="muted">SHA-256("FIS-DRAW-v1", start list hash, rule set hash, server secret, random value, round number).</span></td></tr>
          <tr><th>Signature</th><td><span class="hash">{{ d.evidence.signature.algorithm }}, key {{ d.evidence.signature.key_id }}</span><br /><span class="muted">ECDSA on the P-256 curve over SHA-256: the server signs the whole record, so any change is detectable (public key: GET /signing-key).</span></td></tr>
        </tbody>
      </table>
    </section>
  </template>
</template>
