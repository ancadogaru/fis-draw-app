<script setup lang="ts">
/** The rolls, typed twice (by two people if possible) so a typo is caught. Spaces are ignored. */
defineProps<{ rolls: number; faces: number; disabled?: boolean }>()
const first = defineModel<string>('first', { required: true })
const second = defineModel<string>('second', { required: true })
</script>

<template>
  <div class="row">
    <div><label for="dice-first">Rolls ({{ rolls }}, each 1 to {{ faces }})</label>
      <input id="dice-first" v-model="first" :disabled="disabled" inputmode="numeric" autocomplete="off" class="mono" placeholder="e.g. 31625 41625 34126" /></div>
    <div><label for="dice-second">Rolls again, typed by another person (to catch a typo)</label>
      <input id="dice-second" v-model="second" :disabled="disabled" inputmode="numeric" autocomplete="off" class="mono" /></div>
  </div>
</template>
