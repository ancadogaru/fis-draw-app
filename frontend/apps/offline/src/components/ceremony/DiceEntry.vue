<script setup lang="ts">
import { ref } from 'vue'
import { DICE_DIGITS } from '../../config/constants'

const emit = defineEmits<{ record: [first: string, second: string] }>()
const first = ref('')
const second = ref('')
</script>

<template>
  <h3>Roll {{ DICE_DIGITS }} ten-sided dice in public</h3>
  <div class="grid">
    <label>Digits, first entry <input v-model="first" inputmode="numeric" autocomplete="off" class="mono" /></label>
    <label>Digits, second entry (another person) <input v-model="second" inputmode="numeric" autocomplete="off" class="mono" /></label>
  </div>
  <p><button @click="emit('record', first, second)">Record the dice</button></p>
</template>
