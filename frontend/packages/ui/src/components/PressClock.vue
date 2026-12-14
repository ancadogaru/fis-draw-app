<script setup lang="ts">
import { CLOCK_TICK_MS, clockTime } from '@fis-draw/draw-core'
import { computed, onUnmounted, ref } from 'vue'

/**
 * A large live clock: time of day with milliseconds. It stops at the press and then shows the
 * recorded press time. Online it follows the server's clock (serverTime); offline, the laptop's.
 * The time is evidence only: it is never part of the seed.
 */
const props = withDefaults(defineProps<{ pressedAt: string | null; serverTime?: string | null; clock?: string; large?: boolean }>(),
  { serverTime: null, clock: '', large: false })

const now = ref(Date.now())
const timer = setInterval(() => (now.value = Date.now()), CLOCK_TICK_MS)
onUnmounted(() => clearInterval(timer))

// Offset between this device and the server, from the last poll.
const offset = ref(0)
let lastServerTime: string | null = null
const shown = computed(() => {
  if (props.serverTime && props.serverTime !== lastServerTime) {
    lastServerTime = props.serverTime
    offset.value = new Date(props.serverTime).getTime() - Date.now()
  }
  return props.pressedAt ? new Date(props.pressedAt) : new Date(now.value + offset.value)
})
const text = computed(() => clockTime(shown.value))
const suffix = computed(() => (props.clock ? ` (${props.clock})` : ''))
</script>

<template>
  <div :class="['press-clock', { stopped: !!pressedAt, large }]">
    <div class="label">{{ pressedAt ? 'Button pressed at' : 'Time of day' }}{{ suffix }}</div>
    <div class="time">{{ text }}</div>
    <div v-if="pressedAt" class="note">Recorded as evidence only. It is not part of the draw.</div>
  </div>
</template>

<style scoped>
.press-clock { text-align: center; margin: 1rem 0; }
.label { font-size: .85rem; text-transform: uppercase; letter-spacing: .08em; color: #6a7584; }
.time { font: 600 2.6rem/1.1 ui-monospace, Consolas, monospace; font-variant-numeric: tabular-nums; }
.large .time { font-size: clamp(3rem, 9vw, 7rem); }
.stopped .time { color: #b3261e; }
.note { font-size: .8rem; color: #6a7584; }
</style>
