<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import PressClock from '../components/PressClock.vue'
import StartOrderTable from '../components/StartOrderTable.vue'
import { api, ApiError, newIdempotencyKey } from '../lib/api'
import { mmss, useCountdown } from '../lib/countdown'
import type { Ceremony, Draw } from '../lib/types'

const props = defineProps<{ id: string }>()
const c = ref<Ceremony | null>(null)
const drawn = ref<Draw | null>(null)
const error = ref('')
const busy = ref(false)

// The press key survives a reload: pressing again after a lost answer sends the
// same key, and the server returns the stored draw instead of refusing a second press.
const pressKeyName = `fis-draw.press.${props.id}`
const pressKey = () => localStorage.getItem(pressKeyName) ?? (localStorage.setItem(pressKeyName, newIdempotencyKey()), localStorage.getItem(pressKeyName)!)

async function refresh() {
  try {
    c.value = (await api<Ceremony>(`/ceremonies/${props.id}`)).data
    if (c.value.draw_id && (!drawn.value || !drawn.value.acknowledged)) {
      drawn.value = (await api<Draw>(`/draws/${c.value.draw_id}`)).data
    }
  } catch (e) {
    error.value = (e as Error).message
  }
}
let timer: ReturnType<typeof setInterval>
onMounted(() => { refresh(); timer = setInterval(refresh, 2000) })
onUnmounted(() => clearInterval(timer))

const closesAt = computed(() => c.value?.window_closes_at ?? null)
const serverTime = computed(() => c.value?.server_time ?? null)
const left = useCountdown(closesAt, serverTime)

async function act(path: string, opts: Parameters<typeof api>[1] = { method: 'POST' }) {
  busy.value = true
  error.value = ''
  try {
    await api(path, opts)
  } catch (e) {
    error.value = e instanceof ApiError && e.unknownOutcome
      ? 'No answer from the server. Nothing is lost: this page reloads the ceremony state, and pressing again resends the same press.'
      : (e as Error).message
  } finally {
    busy.value = false
    await refresh()
  }
}

const open = () => act(`/ceremonies/${props.id}/open`)
const press = () => act(`/ceremonies/${props.id}/trigger`, { method: 'POST', idempotencyKey: pressKey(), timeoutMs: 60_000 })
const reveal = () => act(`/ceremonies/${props.id}/reveal`, { method: 'POST', timeoutMs: 60_000 })
const confirm = () => act(`/draws/${c.value!.draw_id}/acknowledge`)
</script>

<template>
  <h1>Draw ceremony <span v-if="c?.mode === 'test'" class="pill warn">test</span></h1>
  <p v-if="error" class="notice bad">{{ error }}</p>
  <template v-if="c">
    <section class="card">
      <p><strong>{{ c.competition?.name ?? 'Competition' }}</strong> {{ c.competition?.codex }} {{ c.competition?.date }} · {{ c.athletes }} athletes ·
        <span class="pill">{{ c.status }}</span></p>
      <p>Commitment (published before the draw): <span class="hash">{{ c.commitment }}</span></p>
      <p><RouterLink :to="`/ceremonies/${c.id}/screen`" target="_blank">Open the big screen for the room</RouterLink></p>
    </section>

    <section v-if="c.status === 'committed'" class="card">
      <p>When everyone is in the room and the big screen shows the commitment, open the draw window ({{ c.window_minutes }} minutes).</p>
      <button :disabled="busy" @click="open">Open the draw window</button>
    </section>

    <section v-if="c.status === 'open'" class="card" style="text-align: center">
      <PressClock :server-time="c.server_time" :pressed-at="null" large />
      <p>Window closes in <strong>{{ mmss(left) }}</strong>. Press once. The randomness is the first drand round published after the press.</p>
      <button class="press" :disabled="busy || left === 0" @click="press">DRAW</button>
    </section>

    <section v-if="c.status === 'pressed'" class="card">
      <PressClock :server-time="c.server_time" :pressed-at="c.triggered_at" large />
      <p>Waiting for drand round {{ c.drand_round }}.
        The round is fixed: retrying can only give the same order.</p>
      <button :disabled="busy" @click="reveal">Fetch the round again</button>
    </section>

    <section v-if="c.status === 'abandoned'" class="notice bad">
      The window ended without a press. The commitment is cancelled on record. Start a new ceremony.
    </section>

    <template v-if="c.status === 'completed' && drawn">
      <PressClock :server-time="c.server_time" :pressed-at="c.triggered_at" />
      <section v-if="!drawn.acknowledged" class="notice warn" style="text-align: center">
        <p><strong>Check the start order below.</strong> It becomes public on the big screen once you confirm it is on your screen.</p>
        <button :disabled="busy" @click="confirm">I have this start order: confirm and publish</button>
      </section>
      <section v-else class="notice ok">Confirmed and public. <RouterLink :to="`/draws/${drawn.id}`">Open the draw and its verification</RouterLink></section>
      <section class="card"><StartOrderTable :athletes="drawn.athletes" /></section>
    </template>
  </template>
</template>
