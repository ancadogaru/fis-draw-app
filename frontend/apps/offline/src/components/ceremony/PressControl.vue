<script setup lang="ts">
import { ref } from 'vue'

defineProps<{ dice: string }>()
const emit = defineEmits<{ press: [] }>()

/** The press button stays disabled until someone confirms everyone is ready. After the press this control is gone. */
const armed = ref(false)
</script>

<template>
  <p>Dice: <strong class="mono">{{ dice }}</strong></p>
  <label class="check"><input v-model="armed" type="checkbox" /> Everyone is ready. The next click draws the start order, once.</label>
  <p><button class="press" :disabled="!armed" @click="emit('press')">Draw the start order</button></p>
</template>
