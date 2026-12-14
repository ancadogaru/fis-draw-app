<script setup lang="ts">
import { computed } from 'vue'
import type { GroupRow, StartOrderRow } from '../types'

const MISSING = '–'

/** The drawn start order with its groups, and Print: the same card online and offline. */
const props = defineProps<{ athletes: readonly StartOrderRow[]; groups: readonly GroupRow[] }>()
const rows = computed(() => [...props.athletes].sort((athlete1, athlete2) => athlete1.start_order - athlete2.start_order))

function printPage(): void { window.print() }
</script>

<template>
  <section class="card">
    <h2>Start order</h2>
    <p class="muted">
      <span v-for="group in groups" :key="group.group">Group {{ group.group }}: ranks {{ group.from_rank }}–{{ group.to_rank }}, {{ group.order }}<span v-if="group.extended"> (extended for a tie)</span>. </span>
    </p>
    <table>
      <thead>
        <tr><th class="num">Start</th><th>FIS code</th><th>Name</th><th>Nation</th><th class="num">Born</th><th class="num">Group</th><th class="num">Rank</th></tr>
      </thead>
      <tbody>
        <tr v-for="(athlete, index) in rows" :key="athlete.fis_code" :class="{ 'group-start': index > 0 && rows[index - 1]!.group !== athlete.group }">
          <td class="num"><strong>{{ athlete.start_order }}</strong></td>
          <td>{{ athlete.fis_code }}</td><td>{{ athlete.name }}</td><td>{{ athlete.nation }}</td>
          <td class="num">{{ athlete.birth_year }}</td><td class="num">{{ athlete.group }}</td><td class="num">{{ athlete.rank ?? MISSING }}</td>
        </tr>
      </tbody>
    </table>
    <p><button class="secondary no-print" @click="printPage">Print</button></p>
  </section>
</template>
