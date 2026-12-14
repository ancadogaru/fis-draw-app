<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { getOperations } from '../api/operations'
import AuditTrail from '../components/AuditTrail.vue'
import type { OperationsReport } from '../types/operations'
import { errorMessage, localDateTime } from '../utils/format'

const ops = ref<OperationsReport | null>(null)
const error = ref('')
onMounted(async () => {
  try { ops.value = await getOperations() } catch (failure) { error.value = errorMessage(failure) }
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
      <AuditTrail />
    </section>
    <section class="card">
      <h2>Incidents</h2>
      <table>
        <thead><tr><th>Monitor</th><th>Severity</th><th>Opened</th><th>Resolved</th><th>Last error</th></tr></thead>
        <tbody><tr v-for="incident in ops.incidents" :key="incident.id">
          <td>{{ incident.monitor.name }}</td><td>{{ incident.severity }}</td><td>{{ localDateTime(incident.opened_at) }}</td>
          <td>{{ incident.resolved_at ? localDateTime(incident.resolved_at) : 'open' }}</td><td>{{ incident.last_error }}</td>
        </tr><tr v-if="!ops.incidents.length"><td colspan="5" class="muted">None.</td></tr></tbody>
      </table>
    </section>
    <section class="card">
      <h2>Failed draw attempts</h2>
      <table>
        <thead><tr><th>When</th><th>Stage</th><th>Mode</th><th>Message</th></tr></thead>
        <tbody><tr v-for="failure in ops.draw_failures" :key="failure.id">
          <td>{{ localDateTime(failure.occurred_at) }}</td><td>{{ failure.stage }}</td><td>{{ failure.mode }}</td><td>{{ failure.message }}</td>
        </tr><tr v-if="!ops.draw_failures.length"><td colspan="4" class="muted">None.</td></tr></tbody>
      </table>
    </section>
  </template>
</template>
