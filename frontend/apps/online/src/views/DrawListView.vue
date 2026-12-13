<script setup lang="ts">
import { VERIFICATION_LABEL, type Verification } from '../lib/types'
import { onMounted, ref } from 'vue'
import { api } from '../lib/api'
import { canDraw } from '../lib/session'

interface Row {
  id: string; mode: string; source: string; status: string; acknowledged: boolean; verification: Verification
  competition: { name?: string; codex?: string; date?: string } | null; created_at: string; drawn_at: string | null; athletes: number
}
const rows = ref<Row[]>([])
const codex = ref('')
const error = ref('')

async function load() {
  try {
    rows.value = (await api<{ data: Row[] }>('/draws' + (codex.value ? `?codex=${encodeURIComponent(codex.value)}` : ''))).data.data
  } catch (e) {
    error.value = (e as Error).message
  }
}
onMounted(load)
</script>

<template>
  <h1>Draws</h1>
  <section class="card">
    <form class="row" @submit.prevent="load">
      <input v-model="codex" placeholder="Filter by competition codex" />
      <button type="submit" style="flex: 0">Filter</button>
    </form>
  </section>
  <p v-if="error" class="notice bad">{{ error }}</p>
  <section class="card">
    <table>
      <thead><tr><th>Competition</th><th>Drawn</th><th>Source</th><th>Status</th><th class="num">Athletes</th></tr></thead>
      <tbody>
        <tr v-for="d in rows" :key="d.id">
          <td>
            <RouterLink :to="`/draws/${d.id}`">{{ d.competition?.name ?? 'Draw ' + d.id.slice(-6) }}</RouterLink>
            <span class="muted"> {{ d.competition?.codex }} {{ d.competition?.date }}</span>
            <span v-if="d.mode === 'test'" class="pill warn">test</span>
          </td>
          <td>{{ new Date(d.drawn_at ?? d.created_at).toLocaleString() }}</td>
          <td>{{ d.source }} · {{ VERIFICATION_LABEL[d.verification] ?? d.verification }}</td>
          <td>
            <span class="pill" :class="d.status === 'completed' ? 'ok' : 'bad'">{{ d.status }}</span>
            <span v-if="!d.acknowledged && d.status === 'completed'" class="pill warn">not confirmed</span>
          </td>
          <td class="num">{{ d.athletes }}</td>
        </tr>
        <tr v-if="rows.length === 0"><td colspan="5" class="muted">No draws yet.</td></tr>
      </tbody>
    </table>
  </section>
</template>
