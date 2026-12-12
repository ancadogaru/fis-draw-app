import { computed, onUnmounted, ref, type Ref } from 'vue'

/** Seconds left until `until`, corrected by the server clock offset. */
export function useCountdown(until: Ref<string | null>, serverTime: Ref<string | null>) {
  const now = ref(Date.now())
  const offset = computed(() => (serverTime.value ? new Date(serverTime.value).getTime() - Date.now() : 0))
  const timer = setInterval(() => (now.value = Date.now()), 250)
  onUnmounted(() => clearInterval(timer))
  return computed(() => {
    if (!until.value) return null
    const s = Math.ceil((new Date(until.value).getTime() - (now.value + offset.value)) / 1000)
    return Math.max(0, s)
  })
}

export function mmss(s: number | null): string {
  if (s === null) return '–'
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`
}
