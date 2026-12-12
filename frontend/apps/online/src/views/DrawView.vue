<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import StartOrderTable from '../components/StartOrderTable.vue'
import { api, ApiError } from '../lib/api'
import { canDraw } from '../lib/session'
import type { Draw } from '../lib/types'
import { verifyInBrowser, type Check } from '../lib/verify'

const props = defineProps<{ id: string }>()
const d = ref<Draw | null>(null)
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

/** Local date and time to the millisecond, for the evidence. */
function stamp(iso: string | null): string {
  if (!iso) return '–'
  const t = new Date(iso)
  return Number.isNaN(t.getTime()) ? '–' : `${t.toLocaleDateString()} ${t.toLocaleTimeString()}.${String(t.getMilliseconds()).padStart(3, '0')}`
}

const title = computed(() => d.value?.competition?.name ?? `Draw ${props.id.slice(-6)}`)
</script>

<template>
  <p v-if="error" class="notice bad">{{ error }}</p>
  <template v-if="d">
    <h1>{{ title }} <span v-if="d.mode === 'test'" class="pill warn">test draw</span></h1>
    <p class="muted">
      {{ d.competition?.codex }} {{ d.competition?.place }} {{ d.competition?.date }} ·
      drawn {{ new Date(d.drawn_at ?? d.created_at).toLocaleString() }} by {{ d.created_by }} ·
      {{ d.source }}, {{ d.verification }}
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
          <tr v-if="d.ceremony_id"><th>Button pressed at</th><td>{{ stamp(d.drawn_at) }} <span class="muted">(recorded only, not part of the seed)</span></td></tr>
          <tr v-else-if="d.source === 'offline'"><th>Official time of the press</th><td>{{ stamp(d.drawn_at) }} <span class="muted">(typed by the TD; laptop clock {{ stamp(String(d.details?.laptop_draw_time ?? '')) }}; not part of the seed)</span></td></tr>
          <tr v-else-if="d.source === 'manual'"><th>Drawn at</th><td>{{ stamp(d.drawn_at) }} <span class="muted">(entered by the TD)</span></td></tr>
          <tr v-else><th>Drawn at</th><td>{{ stamp(d.drawn_at) }} <span class="muted">(when the server received the request; not part of the seed)</span></td></tr>
          <tr><th>Algorithm</th><td class="hash">{{ d.evidence.algorithm }}</td></tr>
          <tr><th>Start list hash</th><td class="hash">{{ d.evidence.start_list_hash }}</td></tr>
          <tr><th>Rule set hash</th><td class="hash">{{ d.evidence.rule_set_hash }}</td></tr>
          <tr><th>Commitment</th><td class="hash">{{ d.evidence.commitment ?? '–' }}</td></tr>
          <tr><th>Server secret</th><td class="hash">{{ d.evidence.server_secret ?? '–' }}</td></tr>
          <tr><th>Outside randomness</th><td class="hash">{{ d.evidence.external.source }} round {{ d.evidence.external.round }}: {{ d.evidence.external.randomness }}</td></tr>
          <tr><th>Seed</th><td class="hash">{{ d.evidence.seed ?? '–' }}</td></tr>
          <tr><th>Signature</th><td class="hash">{{ d.evidence.signature.algorithm }}, key {{ d.evidence.signature.key_id }}</td></tr>
        </tbody>
      </table>
    </section>
  </template>
</template>
