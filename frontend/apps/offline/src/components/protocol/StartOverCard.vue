<script setup lang="ts">
import { ref } from 'vue'
import { RESTART_CONFIRMATION_WORD } from '../../config/constants'
import { isRestartConfirmed } from '../../domain/ceremony'

const emit = defineEmits<{ restart: [confirmation: string] }>()
const word = ref('')
</script>

<template>
  <div class="card no-print">
    <h3>Start a new draw</h3>
    <p class="muted">This draw stays stored in this browser. Type {{ RESTART_CONFIRMATION_WORD }} to start another.</p>
    <p><input v-model="word" class="short" /> <button class="secondary" :disabled="!isRestartConfirmed(word)" @click="emit('restart', word)">Start a new draw</button></p>
  </div>
</template>
