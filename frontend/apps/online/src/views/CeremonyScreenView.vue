<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import PressClock from '../components/PressClock.vue'
import StartOrderTable from '../components/StartOrderTable.vue'
import { api } from '../lib/api'
import { mmss, useCountdown } from '../lib/countdown'
import type { Ceremony, Draw } from '../lib/types'

/** Public big screen for the draw room. Polls every second; needs no sign-in. */
const props = defineProps<{ id: string }>()
const c = ref<Ceremony | null>(null)
const drawn = ref<Draw | null>(null)

async function refresh() {
  c.value = (await api<Ceremony>(`/ceremonies/${props.id}`).catch(() => ({ data: null }))).data
  if (c.value?.draw_id && !drawn.value) drawn.value = (await api<Draw>(`/draws/${c.value.draw_id}`)).data
}
let timer: ReturnType<typeof setInterval>
onMounted(() => { refresh(); timer = setInterval(refresh, 1000) })
onUnmounted(() => clearInterval(timer))

const left = useCountdown(computed(() => c.value?.window_closes_at ?? null), computed(() => c.value?.server_time ?? null))
</script>

<template>
  <div style="padding: 2rem; font-size: 1.3rem">
    <template v-if="c">
      <h1 style="font-size: 2.4rem">{{ c.competition?.name ?? 'Start order draw' }}</h1>
      <p>Commitment: <span class="hash" style="font-size: 1.1rem">{{ c.commitment }}</span></p>
      <p v-if="c.status === 'committed'">The draw window is not open yet.</p>
      <PressClock v-if="c.status !== 'committed' && c.status !== 'abandoned'" :server-time="c.server_time" :pressed-at="c.triggered_at" large />
      <p v-if="c.status === 'open'" style="font-size: 2rem; text-align: center">Window open · {{ mmss(left) }} left</p>
      <p v-if="c.status === 'pressed'" style="font-size: 2rem">Pressed. Waiting for drand round {{ c.drand_round }}…</p>
      <p v-if="c.status === 'completed' && !c.draw_id" style="font-size: 2rem">Drawn. Waiting for the Technical Delegate to confirm…</p>
      <p v-if="c.status === 'abandoned'">The window ended without a press.</p>
      <template v-if="drawn">
        <p>Secret: <span class="hash">{{ c.server_secret }}</span> · drand round {{ c.drand_round }}</p>
        <StartOrderTable :athletes="drawn.athletes" />
      </template>
    </template>
    <p v-else>Ceremony not found.</p>
  </div>
</template>
