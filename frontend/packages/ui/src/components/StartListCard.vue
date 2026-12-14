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
const seedingColumns = computed(() => SEEDING_TYPES.filter((type) => props.athletes.some((athlete) => athlete[type] !== undefined && athlete[type] !== null)))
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
    <p v-for="error in errors" :key="error" class="notice bad">{{ error }}</p>
    <table v-if="athletes.length">
      <thead><tr><th>FIS code</th><th>Name</th><th>Nation</th><th>Born</th><th v-for="c in seedingColumns" :key="c" class="num">{{ c }}</th></tr></thead>
      <tbody>
        <tr v-for="athlete in athletes" :key="String(athlete.fis_code)">
          <td>{{ athlete.fis_code }}</td><td>{{ athlete.name }}</td><td>{{ athlete.nation }}</td><td>{{ athlete.birth_year }}</td>
          <td v-for="column in seedingColumns" :key="column" class="num">{{ athlete[column] ?? MISSING }}</td>
        </tr>
      </tbody>
    </table>
  </section>
</template>
