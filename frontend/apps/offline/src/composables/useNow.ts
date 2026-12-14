import { onMounted, onUnmounted, ref, type Ref } from 'vue'
import { CLOCK_TICK_MS } from '../config/constants'

/** The current time, refreshed every tick while the component is mounted. */
export function useNow(tickMs: number = CLOCK_TICK_MS): Ref<Date> {
  const now = ref(new Date())
  let timer: number | undefined
  onMounted(() => { timer = window.setInterval(() => (now.value = new Date()), tickMs) })
  onUnmounted(() => window.clearInterval(timer))
  return now
}
