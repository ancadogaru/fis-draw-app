<script setup lang="ts">
import { computed } from 'vue'
import type { GroupRow, StartOrderRow } from '../types'

const MISSING = '–'

/** The drawn start order with its groups, and Print: the same card online and offline. */
const props = defineProps<{ athletes: readonly StartOrderRow[]; groups: readonly GroupRow[] }>()
const rows = computed(() => [...props.athletes].sort((a, b) => a.start_order - b.start_order))

function printPage(): void { window.print() }
</script>

<template>
  <section class="card">
    <h2>Start order</h2>
    <p class="muted">
      <span v-for="g in groups" :key="g.group">Group {{ g.group }}: ranks {{ g.from_rank }}–{{ g.to_rank }}, {{ g.order }}<span v-if="g.extended"> (extended for a tie)</span>. </span>
    </p>
    <table>
      <thead>
        <tr><th class="num">Start</th><th>FIS code</th><th>Name</th><th>Nation</th><th class="num">Born</th><th class="num">Group</th><th class="num">Rank</th></tr>
      </thead>
      <tbody>
        <tr v-for="(a, i) in rows" :key="a.fis_code" :class="{ 'group-start': i > 0 && rows[i - 1]!.group !== a.group }">
          <td class="num"><strong>{{ a.start_order }}</strong></td>
          <td>{{ a.fis_code }}</td><td>{{ a.name }}</td><td>{{ a.nation }}</td>
          <td class="num">{{ a.birth_year }}</td><td class="num">{{ a.group }}</td><td class="num">{{ a.rank ?? MISSING }}</td>
        </tr>
      </tbody>
    </table>
    <p><button class="secondary no-print" @click="printPage">Print</button></p>
  </section>
</template>
