<script setup lang="ts">
import { computed } from 'vue'
import { splitHash } from '../../utils/format'

const props = defineProps<{ commitment: string; startListHash: string | null; ruleSetHash: string | null }>()

// The first 16 characters, in two groups of 8, are what is read out and written on the board.
const READ_OUT_GROUP_LENGTH = 8
const READ_OUT_GROUPS = 2
const readOut = computed(() => splitHash(props.commitment, READ_OUT_GROUP_LENGTH, READ_OUT_GROUPS))
</script>

<template>
  <p>Read out and write on the board <strong>before</strong> the dice are rolled:</p>
  <p class="big mono">{{ readOut }}</p>
  <p class="muted mono">Commitment {{ commitment }}<br />Start list {{ startListHash }}<br />Rule set {{ ruleSetHash }}</p>
</template>
