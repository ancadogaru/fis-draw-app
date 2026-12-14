<script setup lang="ts">
/** The one press that draws the start order, the same green START online and offline. */
defineProps<{ disabled: boolean }>()
const emit = defineEmits<{ press: [] }>()
</script>

<template>
  <p class="start-row">
    <button class="start" :disabled="disabled" @click="emit('press')">START</button>
  </p>
</template>
