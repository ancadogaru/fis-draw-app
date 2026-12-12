<script setup lang="ts">
import { exportHashMatches, type OfflineExport } from '@fis-draw/draw-core'
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../lib/api'
import { isAdmin } from '../lib/session'

const router = useRouter()
const exportFile = ref<File | null>(null)
const protocol = ref<File | null>(null)
const parsed = ref<OfflineExport | null>(null)
const localCheck = ref<string>('')
const overrideReason = ref('')
const error = ref('')
const busy = ref(false)

async function pick(e: Event) {
  exportFile.value = (e.target as HTMLInputElement).files?.[0] ?? null
  parsed.value = null
  localCheck.value = ''
  if (!exportFile.value) return
  try {
    parsed.value = JSON.parse(await exportFile.value.text()) as OfflineExport
    localCheck.value = exportHashMatches(parsed.value) ? 'ok' : 'changed'
  } catch {
    localCheck.value = 'unreadable'
  }
}

async function submit() {
  if (!exportFile.value) return
  busy.value = true
  error.value = ''
  const form = new FormData()
  form.append('export', exportFile.value)
  if (protocol.value) form.append('protocol', protocol.value)
  const q = overrideReason.value ? `?supersede_reason=${encodeURIComponent(overrideReason.value)}` : ''
  try {
    const { data } = await api<{ id: string }>(`/draws/offline${q}`, { form })
    router.push(`/draws/${data.id}`)
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <h1>Import an offline draw</h1>
  <p class="muted">
    The server recomputes everything in the file and refuses it on any difference. If the competition has an online draw
    that was never confirmed (the connection was lost), the offline draw becomes official and the online one stays on
    record as superseded; support is told every time.
  </p>
  <p class="muted">
    No offline app on the venue laptop yet? <a href="/app/offline/fis-draw-offline.html" download>Download the offline backup</a>
    (one HTML file, opened from disk, no network needed).
  </p>
  <section class="card">
    <label>The .fisdraw.json file from the offline app</label>
    <input type="file" accept=".json,application/json" @change="pick" />
    <p v-if="localCheck === 'ok'" class="notice ok">The file is unchanged since export.</p>
    <p v-if="localCheck === 'changed'" class="notice bad">The file was changed after export. It will be refused.</p>
    <p v-if="localCheck === 'unreadable'" class="notice bad">This is not a readable export file.</p>
    <p v-if="parsed" class="muted">
      {{ parsed.competition?.name }} {{ parsed.competition?.codex }} {{ parsed.competition?.date }} ·
      {{ parsed.start_list?.length }} athletes · official time {{ parsed.official_draw_time }}
    </p>
    <label>Scan of the signed protocol (optional)</label>
    <input type="file" accept="application/pdf,image/*" @change="protocol = ($event.target as HTMLInputElement).files?.[0] ?? null" />
    <template v-if="isAdmin()">
      <label>Admin only: reason to replace an online draw the TD already confirmed</label>
      <input v-model="overrideReason" placeholder="Leave empty unless asked" />
    </template>
    <p v-if="error" class="notice bad">{{ error }}</p>
    <p><button :disabled="busy || !exportFile || localCheck !== 'ok'" @click="submit">Import</button></p>
  </section>
</template>
