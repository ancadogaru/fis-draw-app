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
  <p><strong>Start list hash (SHA-256), first 16 characters.</strong> Read it out and write it on the board <strong>before</strong> the dice are rolled:</p>
  <p class="big mono">{{ readOut }}</p>
  <div class="notice info">
    <p><strong>What is this?</strong> A SHA-256 hash is a fingerprint of the data. The same start list always gives the same
      64 characters; changing anything in it (an athlete, a nation, a rank) gives completely different ones. The order of the pasted lines does not matter.</p>
    <p><strong>Why before the dice?</strong> Once the dice are known, the start order could be steered by quietly changing the list.
      With the hash on the board first, anyone can compare it with the printed protocol and the saved file afterwards and see that
      the list used for the draw is the list locked before the roll. The rule set hash does the same for the groups and the rules.</p>
  </div>
  <p class="muted mono">Start list hash (SHA-256): {{ startListHash }}<br />Rule set hash (SHA-256): {{ ruleSetHash }}</p>
</template>
