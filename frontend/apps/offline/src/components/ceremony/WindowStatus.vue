<script setup lang="ts">
import { WINDOW_MINUTES } from '../../config/constants'
import { timeOfDay } from '../../utils/format'

defineProps<{ open: boolean; remaining: string; openedAt: string | null; closesAt: Date | null }>()
const emit = defineEmits<{ reopen: [] }>()
</script>

<template>
  <p :class="['notice', open ? 'warn' : 'bad']">
    <template v-if="open">Window open: {{ remaining }} left ({{ WINDOW_MINUTES }} minutes from {{ timeOfDay(openedAt) }}).</template>
    <template v-else>The window closed at {{ closesAt?.toLocaleTimeString() }}. Reopen it: a new commitment is made and the old one stays in the file.</template>
  </p>
  <p v-if="!open"><button @click="emit('reopen')">Reopen with a new commitment</button></p>
</template>
