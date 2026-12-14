<script setup lang="ts">
import { computed, ref } from 'vue'
import { needsGapReason } from '../../domain/ceremony'
import { previewTimeDifference } from '../../domain/officialTime'
import { timeOfDay } from '../../utils/format'

const props = defineProps<{ laptopDrawTime: string | null }>()
const emit = defineEmits<{ record: [time: string, reason: string] }>()

const officialTime = ref('')
const gapReason = ref('')
const gap = computed(() => previewTimeDifference(props.laptopDrawTime, officialTime.value))
</script>

<template>
  <div class="card no-print">
    <h2>3. Official time of the press</h2>
    <p>Laptop clock at the press: <strong>{{ timeOfDay(laptopDrawTime) }}</strong>. Type the time on the official clock.</p>
    <div class="grid">
      <label>Official time (HH:MM:SS) <input v-model="officialTime" placeholder="10:31:05" class="mono" /></label>
      <label v-if="gap !== null && needsGapReason(gap)">Why {{ Math.abs(gap) }} s apart? <input v-model="gapReason" /></label>
    </div>
    <p class="muted">The time is recorded only. It is never part of the draw.</p>
    <p><button @click="emit('record', officialTime, gapReason)">Record the time</button></p>
  </div>
</template>
