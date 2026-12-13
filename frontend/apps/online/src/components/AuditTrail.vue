<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { api } from '../lib/api'

interface AuditEvent { id: number; occurred_at: string; action: string; actor_label: string | null; subject_id: string | null }
interface Page { data: AuditEvent[]; meta: { page: number; last_page: number; per_page: number; total: number } }

const PER_PAGE = 25
const actors = ref<{ actor: string; events: number }[]>([])
const actor = ref('')
const page = ref(1)
const result = ref<Page | null>(null)
const error = ref('')

async function load() {
  const q = new URLSearchParams({ page: String(page.value), per_page: String(PER_PAGE) })
  if (actor.value) q.set('actor', actor.value)
  try {
    result.value = (await api<Page>('/audit-events?' + q.toString())).data
    error.value = ''
  } catch (e) {
    error.value = (e as Error).message
  }
}

function go(to: number) {
  if (!result.value || to < 1 || to > result.value.meta.last_page) return
  page.value = to
  load()
}

watch(actor, () => { page.value = 1; load() })

onMounted(async () => {
  try { actors.value = (await api<{ data: { actor: string; events: number }[] }>('/audit-events/actors')).data.data } catch { /* the list still loads */ }
  load()
})
</script>

<template>
  <div class="row audit-filter">
    <label>Who
      <select v-model="actor" data-test="actor">
        <option value="">Everyone</option>
        <option v-for="a in actors" :key="a.actor" :value="a.actor">{{ a.actor }} ({{ a.events }})</option>
      </select>
    </label>
  </div>
  <p v-if="error" class="notice bad">{{ error }}</p>
  <table v-if="result">
    <thead><tr><th>When</th><th>Action</th><th>Who</th><th>Subject</th></tr></thead>
    <tbody>
      <tr v-for="e in result.data" :key="e.id">
        <td>{{ new Date(e.occurred_at).toLocaleString() }}</td><td>{{ e.action }}</td><td>{{ e.actor_label ?? 'system' }}</td><td class="hash">{{ e.subject_id }}</td>
      </tr>
      <tr v-if="!result.data.length"><td colspan="4" class="muted">No events.</td></tr>
    </tbody>
  </table>
  <div v-if="result && result.meta.total" class="row pager">
    <button type="button" data-test="prev" :disabled="result.meta.page <= 1" @click="go(result.meta.page - 1)">Previous</button>
    <span data-test="page">Page {{ result.meta.page }} of {{ result.meta.last_page }} · {{ result.meta.total }} {{ result.meta.total === 1 ? 'event' : 'events' }}</span>
    <button type="button" data-test="next" :disabled="result.meta.page >= result.meta.last_page" @click="go(result.meta.page + 1)">Next</button>
  </div>
</template>

<style scoped>
.audit-filter { margin-bottom: 0.75rem; }
.audit-filter select { margin-left: 0.5rem; width: auto; }
.pager { align-items: center; justify-content: center; gap: 1rem; margin-top: 0.75rem; }
.pager button { flex: 0 0 auto; }
</style>
