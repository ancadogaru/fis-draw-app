<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api } from '../lib/api'

interface Ops {
  incidents: { id: number; severity: string; opened_at: string; resolved_at: string | null; last_error: string; monitor: { name: string } }[]
  draw_failures: { id: string; occurred_at: string; stage: string; mode: string | null; message: string }[]
  spool_lines: number
  audit: { events: number; head: string | null; first_broken_row: number | null; recent: { id: number; occurred_at: string; action: string; actor_label: string | null; subject_id: string | null }[] }
}
const ops = ref<Ops | null>(null)
const error = ref('')
onMounted(async () => {
  try { ops.value = (await api<Ops>('/operations')).data } catch (e) { error.value = (e as Error).message }
})
</script>

<template>
  <h1>Operations</h1>
  <p v-if="error" class="notice bad">{{ error }}</p>
  <template v-if="ops">
    <section class="card">
      <h2>Audit trail</h2>
      <p>{{ ops.audit.events }} events ·
        <span class="pill" :class="ops.audit.first_broken_row === null ? 'ok' : 'bad'">
          {{ ops.audit.first_broken_row === null ? 'chain intact' : 'chain broken at row ' + ops.audit.first_broken_row }}</span>
        · failure spool: {{ ops.spool_lines }} lines</p>
      <table>
        <thead><tr><th>When</th><th>Action</th><th>Who</th><th>Subject</th></tr></thead>
        <tbody><tr v-for="e in ops.audit.recent" :key="e.id">
          <td>{{ new Date(e.occurred_at).toLocaleString() }}</td><td>{{ e.action }}</td><td>{{ e.actor_label }}</td><td class="hash">{{ e.subject_id }}</td>
        </tr></tbody>
      </table>
    </section>
    <section class="card">
      <h2>Incidents</h2>
      <table>
        <thead><tr><th>Monitor</th><th>Severity</th><th>Opened</th><th>Resolved</th><th>Last error</th></tr></thead>
        <tbody><tr v-for="i in ops.incidents" :key="i.id">
          <td>{{ i.monitor.name }}</td><td>{{ i.severity }}</td><td>{{ new Date(i.opened_at).toLocaleString() }}</td>
          <td>{{ i.resolved_at ? new Date(i.resolved_at).toLocaleString() : 'open' }}</td><td>{{ i.last_error }}</td>
        </tr><tr v-if="!ops.incidents.length"><td colspan="5" class="muted">None.</td></tr></tbody>
      </table>
    </section>
    <section class="card">
      <h2>Failed draw attempts</h2>
      <table>
        <thead><tr><th>When</th><th>Stage</th><th>Mode</th><th>Message</th></tr></thead>
        <tbody><tr v-for="f in ops.draw_failures" :key="f.id">
          <td>{{ new Date(f.occurred_at).toLocaleString() }}</td><td>{{ f.stage }}</td><td>{{ f.mode }}</td><td>{{ f.message }}</td>
        </tr><tr v-if="!ops.draw_failures.length"><td colspan="4" class="muted">None.</td></tr></tbody>
      </table>
    </section>
  </template>
</template>
