<script setup lang="ts">
import { ref } from 'vue'

defineProps<{ dice: string }>()
const emit = defineEmits<{ press: [] }>()

/** The press button stays disabled until someone confirms everyone is ready. After the press this control is gone. */
const armed = ref(false)
</script>

<template>
  <div class="press-box">
    <p>Dice recorded: <strong class="mono">{{ dice }}</strong></p>
    <label class="check confirm">
      <input v-model="armed" type="checkbox" />
      <span><strong>Step 1.</strong> Tick this box when everyone is ready to watch the draw.</span>
    </label>
    <p>
      <button class="press" :disabled="!armed" @click="emit('press')">Step 2. Draw the start order</button>
    </p>
    <p class="muted small">{{ armed
      ? 'One click draws the start order. It can only be done once.'
      : 'The button unlocks when the box in step 1 is ticked.' }}</p>
  </div>
</template>
