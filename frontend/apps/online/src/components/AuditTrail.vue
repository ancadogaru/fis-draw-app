<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { listAuditActors, listAuditEvents } from '../api/operations'
import { AuditSubject, AuditSubjectLabel } from '../domain/enums'
import { RoutePath } from '../router/routes'
import type { Paginated } from '../types/common'
import type { AuditActor, AuditEvent } from '../types/operations'
import { errorMessage, localDateTime } from '../utils/format'

const PER_PAGE = 25
const FIRST_PAGE = 1
const actors = ref<AuditActor[]>([])
const actor = ref('')
const page = ref(FIRST_PAGE)
const result = ref<Paginated<AuditEvent> | null>(null)
const error = ref('')

async function load() {
  try {
    result.value = await listAuditEvents({ page: page.value, perPage: PER_PAGE, actor: actor.value })
    error.value = ''
  } catch (failure) {
    error.value = errorMessage(failure)
  }
}

function goToPage(pageNumber: number) {
  if (!result.value || pageNumber < FIRST_PAGE || pageNumber > result.value.meta.last_page) return
  page.value = pageNumber
  load()
}

/** The readable name when the API knows one, else the raw id. */
const subjectName = (event: AuditEvent): string => event.subject_label ?? event.subject_id ?? ''

watch(actor, () => { page.value = FIRST_PAGE; load() })

onMounted(async () => {
  try { actors.value = await listAuditActors() } catch { /* the list still loads */ }
  load()
})
</script>

<template>
  <div class="row audit-filter">
    <label>Who
      <select v-model="actor" data-test="actor">
        <option value="">Everyone</option>
        <option v-for="actorRow in actors" :key="actorRow.actor" :value="actorRow.actor">{{ actorRow.actor }} ({{ actorRow.events }})</option>
      </select>
    </label>
  </div>
  <p v-if="error" class="notice bad">{{ error }}</p>
  <table v-if="result">
    <thead><tr><th>When</th><th>Action</th><th>Who</th><th>Subject</th></tr></thead>
    <tbody>
      <tr v-for="event in result.data" :key="event.id">
        <td>{{ localDateTime(event.occurred_at) }}</td><td>{{ event.action }}</td><td>{{ event.actor_label ?? 'system' }}</td>
        <td data-test="subject">
          <template v-if="event.subject_type">
            <span class="muted subject-type">{{ AuditSubjectLabel[event.subject_type] ?? event.subject_type }}</span>
            <RouterLink v-if="event.subject_type === AuditSubject.Draw && event.subject_id" :to="RoutePath.draw(event.subject_id)" :title="event.subject_id">{{ subjectName(event) }}</RouterLink>
            <span v-else :title="event.subject_id ?? undefined">{{ subjectName(event) }}</span>
          </template>
        </td>
      </tr>
      <tr v-if="!result.data.length"><td colspan="4" class="muted">No events.</td></tr>
    </tbody>
  </table>
  <div v-if="result && result.meta.total" class="row pager">
    <button type="button" data-test="prev" :disabled="result.meta.page <= FIRST_PAGE" @click="goToPage(result.meta.page - 1)">Previous</button>
    <span data-test="page">Page {{ result.meta.page }} of {{ result.meta.last_page }} · {{ result.meta.total }} {{ result.meta.total === 1 ? 'event' : 'events' }}</span>
    <button type="button" data-test="next" :disabled="result.meta.page >= result.meta.last_page" @click="goToPage(result.meta.page + 1)">Next</button>
  </div>
</template>

<style scoped>
.audit-filter { margin-bottom: 0.75rem; }
.audit-filter select { margin-left: 0.5rem; width: auto; }
.pager { align-items: center; justify-content: center; gap: 1rem; margin-top: 0.75rem; }
.pager button { flex: 0 0 auto; }
.subject-type { margin-right: 0.4rem; }
</style>
