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
  } catch (failure) {
    error.value = errorMessage(failure)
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
        <tr v-for="draw in rows" :key="draw.id">
          <td>
            <RouterLink :to="RoutePath.draw(draw.id)">{{ draw.competition?.name ?? 'Draw ' + shortId(draw.id) }}</RouterLink>
            <span class="muted"> {{ draw.competition?.codex }} {{ draw.competition?.date }}</span>
            <span v-if="draw.mode === DrawMode.Test" class="pill warn">test</span>
          </td>
          <td>{{ localDateTime(draw.drawn_at ?? draw.created_at) }}</td>
          <td>{{ draw.source }} · {{ VerificationLabel[draw.verification] ?? draw.verification }}</td>
          <td>
            <span class="pill" :class="draw.status === DrawStatus.Completed ? 'ok' : 'bad'">{{ draw.status }}</span>
            <span v-if="!draw.acknowledged && draw.status === DrawStatus.Completed" class="pill warn">not confirmed</span>
          </td>
          <td class="num">{{ draw.athletes }}</td>
        </tr>
        <tr v-if="rows.length === 0"><td colspan="5" class="muted">No draws yet.</td></tr>
      </tbody>
    </table>
  </section>
</template>
