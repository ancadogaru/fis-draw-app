<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { listDraws } from '../api/draws'
import { DrawMode, DrawStatus, VerificationLabel } from '../domain/enums'
import { RoutePath } from '../router/routes'
import type { DrawSummary } from '../types/draw'
import { errorMessage, localDateTime, shortId } from '../utils/format'

const rows = ref<DrawSummary[]>([])
const codex = ref('')
const error = ref('')

async function load() {
  try {
    rows.value = await listDraws(codex.value)
  } catch (e) {
    error.value = errorMessage(e)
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
            <RouterLink :to="RoutePath.draw(d.id)">{{ d.competition?.name ?? 'Draw ' + shortId(d.id) }}</RouterLink>
            <span class="muted"> {{ d.competition?.codex }} {{ d.competition?.date }}</span>
            <span v-if="d.mode === DrawMode.Test" class="pill warn">test</span>
          </td>
          <td>{{ localDateTime(d.drawn_at ?? d.created_at) }}</td>
          <td>{{ d.source }} · {{ VerificationLabel[d.verification] ?? d.verification }}</td>
          <td>
            <span class="pill" :class="d.status === DrawStatus.Completed ? 'ok' : 'bad'">{{ d.status }}</span>
            <span v-if="!d.acknowledged && d.status === DrawStatus.Completed" class="pill warn">not confirmed</span>
          </td>
          <td class="num">{{ d.athletes }}</td>
        </tr>
        <tr v-if="rows.length === 0"><td colspan="5" class="muted">No draws yet.</td></tr>
      </tbody>
    </table>
  </section>
</template>
