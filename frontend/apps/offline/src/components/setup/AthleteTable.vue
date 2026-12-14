<script setup lang="ts">
import type { AthleteInput } from '@fis-draw/draw-core'

defineProps<{ athletes: readonly AthleteInput[] }>()
</script>

<template>
  <table v-if="athletes.length">
    <thead><tr><th>FIS code</th><th>Name</th><th>Nation</th><th>Born</th><th>FIS points</th></tr></thead>
    <tbody><tr v-for="a in athletes" :key="String(a.fis_code)">
      <td>{{ a.fis_code }}</td><td>{{ a.name }}</td><td>{{ a.nation }}</td><td>{{ a.birth_year }}</td><td>{{ a.fis_points ?? '–' }}</td>
    </tr></tbody>
  </table>
</template>
