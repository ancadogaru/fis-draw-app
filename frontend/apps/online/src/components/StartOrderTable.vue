<script setup lang="ts">
import { computed } from 'vue'
import type { DrawAthlete } from '../types/draw'

const props = defineProps<{ athletes: DrawAthlete[] }>()
const rows = computed(() => [...props.athletes].sort((a, b) => a.start_order - b.start_order))
</script>

<template>
  <table>
    <thead>
      <tr><th class="num">Start</th><th>FIS code</th><th>Name</th><th>Nation</th><th class="num">Born</th><th class="num">Group</th><th class="num">Rank</th></tr>
    </thead>
    <tbody>
      <tr v-for="(a, i) in rows" :key="a.fis_code" :class="{ 'group-start': i > 0 && rows[i - 1]!.group !== a.group }">
        <td class="num"><strong>{{ a.start_order }}</strong></td>
        <td>{{ a.fis_code }}</td><td>{{ a.name }}</td><td>{{ a.nation }}</td>
        <td class="num">{{ a.birth_year }}</td><td class="num">{{ a.group }}</td><td class="num">{{ a.rank ?? '–' }}</td>
      </tr>
    </tbody>
  </table>
</template>
