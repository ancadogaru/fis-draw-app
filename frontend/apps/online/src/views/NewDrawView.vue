<script setup lang="ts">
import { draw, DrawInputError, normalizeStartList, resolveRuleSet, startListWarnings, type ResolvedRuleSet } from '@fis-draw/draw-core'
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import PressClock from '../components/PressClock.vue'
import { api, ApiError, newIdempotencyKey } from '../lib/api'
import { parseStartList } from '../lib/csv'
import { forget, loadPending, remember, type PendingRequest } from '../lib/pending'
import type { AthleteRow, RuleSetVersion } from '../lib/types'

const props = defineProps<{ ceremony?: boolean }>()
const router = useRouter()

const competition = ref({ name: '', codex: '' })
/** The moment START was clicked: the clock stops here; the server's drawn_at is the recorded time. */
const pressedAt = ref<string | null>(null)
const mode = ref<'official' | 'test'>('test')
const ruleSets = ref<RuleSetVersion[]>([])
const ruleSetId = ref<number | ''>('')
const windowMinutes = ref(10)
const csv = ref('fis_code;name;nation;birth_year;fis_points\n')
const athletes = ref<Record<string, unknown>[]>([])
const csvErrors = ref<string[]>([])
const error = ref('')
const busy = ref(false)
const pending = ref<PendingRequest[]>([])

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
    ...(props.ceremony ? { window_minutes: windowMinutes.value } : {}),
  }
}

async function send(p: PendingRequest) {
  pressedAt.value = new Date().toISOString()
  busy.value = true
  error.value = ''
  try {
    const { data } = await api<{ id: string }>(p.path, { body: p.body, idempotencyKey: p.key })
    forget(p.key)
    router.push(p.path === '/ceremonies' ? `/ceremonies/${data.id}` : `/draws/${data.id}`)
  } catch (e) {
    if (e instanceof ApiError && e.unknownOutcome) {
      error.value = 'No answer from the server. The draw may already be stored. Retry: the same request key is sent, so it cannot be drawn twice.'
      pending.value = loadPending()
    } else {
      forget(p.key)
      pending.value = loadPending()
      error.value = (e as Error).message
      pressedAt.value = null // nothing was drawn: the clock runs again
    }
  } finally {
    busy.value = false
  }
}

function submit() {
  const p: PendingRequest = {
    key: newIdempotencyKey(),
    path: props.ceremony ? '/ceremonies' : '/draws',
    body: body(),
    startedAt: new Date().toISOString(),
    label: `${props.ceremony ? 'Ceremony' : 'Draw'}: ${competition.value.name || athletes.value.length + ' athletes'}`,
  }
  remember(p)
  send(p)
}
</script>

<template>
  <h1>{{ ceremony ? 'New draw ceremony' : 'New draw' }}</h1>
  <p class="muted" v-if="ceremony">
    The server commits to a secret now and publishes its fingerprint. You then open a draw window and press once;
    the randomness comes from the drand beacon round published after your press.
  </p>
  <p class="muted" v-else>
    The randomness comes from <a href="https://drand.love" target="_blank" rel="noopener">drand</a>, a public randomness
    beacon run by independent organisations (League of Entropy). We use its
    <a href="https://api.drand.sh/52db9ba70e0cc0f6eaf7803dd07447a1f5477735fd3f661792ba94600c84e971/info" target="_blank" rel="noopener">quicknet</a>
    chain, which publishes a new signed value every 3 seconds. The draw uses the first value published after you press START,
    so nobody could know it in advance, and anyone can recompute the start order afterwards.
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
      <div><label>Competition name</label><input v-model="competition.name" placeholder="e.g. Men's Giant Slalom, FIS race" /><small class="hint">As on the FIS calendar. Shown on the big screen and the protocol.</small></div>
      <div><label>FIS codex</label><input v-model="competition.codex" placeholder="e.g. 0042" /><small class="hint">The race number from the FIS calendar. One official draw per codex per season.</small></div>
    </div>
    <div class="row">
      <div><label>Draw type</label>
        <select v-model="mode"><option value="test">Test: practice only, never public</option><option value="official">Official: the real start order</option></select></div>
      <div><label>Rule set</label>
        <select v-model="ruleSetId">
          <option value="">Default: groups 1-7, 8-15, rest (FIS points)</option>
          <option v-for="r in ruleSets" :key="r.id" :value="r.id">{{ r.name }} (v{{ r.version }})</option>
        </select></div>
      <div v-if="ceremony"><label>Draw window (minutes)</label><input v-model.number="windowMinutes" type="number" min="1" max="60" /></div>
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
  <p v-if="ceremony" class="start-row">
    <button class="start" :disabled="busy || !athletes.length || !!preflight" @click="submit">START</button>
    <small class="hint">Locks the start list and the rule set and publishes the commitment.</small>
  </p>
  <template v-else>
    <PressClock :server-time="null" :pressed-at="pressedAt" large />
    <p class="start-row">
      <button class="start" :disabled="busy || !athletes.length || !!preflight" @click="submit">START</button>
      <small class="hint">One press draws the start order.</small>
    </p>
  </template>
</template>
