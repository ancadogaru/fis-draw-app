<script setup lang="ts">
import type { StartListWarning } from '@fis-draw/draw-core'

defineProps<{ warnings: readonly StartListWarning[] }>()
</script>

<template>
  <p v-for="w in warnings" :key="w.fis_codes.join()" class="notice warn">{{ w.message }}</p>
</template>
