<script setup lang="ts">
import type { StartListWarning } from '@fis-draw/draw-core'

/** Probable mistakes (they do not block), why the list cannot be drawn, and the last refusal. */
defineProps<{ warnings: readonly StartListWarning[]; preflight: string; error: string }>()
</script>

<template>
  <p v-for="w in warnings" :key="w.fis_codes.join()" class="notice warn">{{ w.message }}</p>
  <p v-if="preflight" class="notice bad">This list cannot be drawn with these rules: {{ preflight }}</p>
  <p v-if="error" class="notice bad">{{ error }}</p>
</template>
