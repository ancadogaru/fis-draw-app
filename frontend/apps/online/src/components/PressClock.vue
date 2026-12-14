<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue'

/**
 * A large live clock: time of day on the server's clock, with milliseconds. It stops at the press and then
 * shows the recorded press time. The time is evidence only: it is never part of the seed.
 */
const props = defineProps<{ serverTime: string | null; pressedAt: string | null; large?: boolean }>()

const now = ref(Date.now())
const timer = setInterval(() => (now.value = Date.now()), 31)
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

const text = computed(() => {
  const d = shown.value
  const two = (n: number) => String(n).padStart(2, '0')
  return `${two(d.getHours())}:${two(d.getMinutes())}:${two(d.getSeconds())}.${String(d.getMilliseconds()).padStart(3, '0')}`
})
</script>

<template>
  <div :class="['press-clock', { stopped: !!pressedAt, large }]">
    <div class="label">{{ pressedAt ? 'Button pressed at' : 'Time of day' }}</div>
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
