<script setup lang="ts">
import { ref } from 'vue'

const emit = defineEmits<{ use: [text: string] }>()
const pasted = ref('')
</script>

<template>
  <p class="muted">Paste from a spreadsheet, header line first: fis_code; name; nation; birth_year; then fis_points or another seeding column.</p>
  <textarea v-model="pasted" rows="6" placeholder="fis_code;name;nation;birth_year;fis_points"></textarea>
  <p><button class="secondary" @click="emit('use', pasted)">Use pasted list</button></p>
</template>
