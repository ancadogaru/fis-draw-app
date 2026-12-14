<script setup lang="ts">
import { SEEDING_TYPES } from '@fis-draw/draw-core'
import { computed, ref } from 'vue'

/** What the paste box starts with: the header line it expects. */
const TEMPLATE = 'fis_code;name;nation;birth_year;fis_points\n'
const MISSING = '–'

/** The start list card of a new draw: paste from a spreadsheet, see what was read. The `actions` slot adds buttons. */
const props = defineProps<{ athletes: readonly Record<string, unknown>[]; errors: readonly string[]; disabled?: boolean }>()
const emit = defineEmits<{ use: [text: string] }>()
const pasted = ref(TEMPLATE)

/** One column per seeding type that appears in the list (FIS points, WCSL points, rank...). */
const seedingColumns = computed(() => SEEDING_TYPES.filter((t) => props.athletes.some((a) => a[t] !== undefined && a[t] !== null)))
</script>

<template>
  <section class="card">
    <h2>Start list ({{ athletes.length }} athletes)</h2>
    <fieldset :disabled="disabled">
      <slot name="actions" />
      <label for="start-list-paste">Paste from a spreadsheet (header line first: fis_code; name; nation; birth_year; then fis_points, rank or another seeding column)</label>
      <textarea id="start-list-paste" v-model="pasted" rows="6" />
      <p><button class="secondary" @click="emit('use', pasted)">Use pasted list</button></p>
    </fieldset>
    <p v-for="e in errors" :key="e" class="notice bad">{{ e }}</p>
    <table v-if="athletes.length">
      <thead><tr><th>FIS code</th><th>Name</th><th>Nation</th><th>Born</th><th v-for="c in seedingColumns" :key="c" class="num">{{ c }}</th></tr></thead>
      <tbody>
        <tr v-for="a in athletes" :key="String(a.fis_code)">
          <td>{{ a.fis_code }}</td><td>{{ a.name }}</td><td>{{ a.nation }}</td><td>{{ a.birth_year }}</td>
          <td v-for="c in seedingColumns" :key="c" class="num">{{ a[c] ?? MISSING }}</td>
        </tr>
      </tbody>
    </table>
  </section>
</template>
