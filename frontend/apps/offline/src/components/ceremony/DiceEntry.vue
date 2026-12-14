<script setup lang="ts">
import { DICE_FACES, DICE_ROLLS } from '@fis-draw/draw-core'
import { ref } from 'vue'

const emit = defineEmits<{ record: [first: string, second: string] }>()
const first = ref('')
const second = ref('')
</script>

<template>
  <h3>Roll an ordinary six-sided die {{ DICE_ROLLS }} times in public</h3>
  <p class="muted">Type each roll (1 to {{ DICE_FACES }}) in the order rolled, for example <span class="mono">31625 41625 34126</span>; spaces are ignored.
    Rolling several dice at once is fine: read them left to right.</p>
  <div class="grid">
    <label>Rolls, first entry <input v-model="first" inputmode="numeric" autocomplete="off" class="mono" /></label>
    <label>Rolls, second entry (another person) <input v-model="second" inputmode="numeric" autocomplete="off" class="mono" /></label>
  </div>
  <p><button @click="emit('record', first, second)">Record the dice</button></p>
</template>
