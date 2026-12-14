<script setup lang="ts">
import { APP_VERSION } from '../config/constants'
import { Phase } from '../domain/enums'

defineProps<{ phase: Phase }>()

const STEPS: readonly { label: string; phases: readonly Phase[] }[] = [
  { label: '1 Start list', phases: [Phase.Setup] },
  { label: '2 Dice and press', phases: [Phase.Locked] },
  { label: '3 Protocol and file', phases: [Phase.Drawn, Phase.Exported] },
]
</script>

<template>
  <header class="no-print">
    <strong>FIS start order draw · offline backup</strong>
    <span class="steps">
      <span v-for="step in STEPS" :key="step.label" :class="{ on: step.phases.includes(phase) }">{{ step.label }}</span>
    </span>
    <span class="muted">v{{ APP_VERSION }} · works without internet · autosaved</span>
  </header>
</template>
