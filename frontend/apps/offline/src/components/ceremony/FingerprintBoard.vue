<script setup lang="ts">
import { computed } from 'vue'
import { splitHash } from '../../utils/format'

const props = defineProps<{ startListHash: string | null; ruleSetHash: string | null }>()

// The first 16 characters, in two groups of 8, are what is read out and written on the board.
const READ_OUT_GROUP_LENGTH = 8
const READ_OUT_GROUPS = 2
const readOut = computed(() => splitHash(props.startListHash ?? '', READ_OUT_GROUP_LENGTH, READ_OUT_GROUPS))
</script>

<template>
  <p><strong>Start list hash (SHA-256), first 16 characters.</strong> Read it out and write it on the board <strong>before</strong> the dice are rolled.
    Any change to the list (an athlete, a rank) gives a different hash, so everyone can check the list was not changed afterwards.</p>
  <p class="big mono">{{ readOut }}</p>
  <p class="muted mono">Start list hash (SHA-256): {{ startListHash }}<br />Rule set hash (SHA-256): {{ ruleSetHash }}</p>
</template>
