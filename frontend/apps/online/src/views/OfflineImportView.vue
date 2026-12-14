<script setup lang="ts">
import { exportHashMatches, type OfflineExport } from '@fis-draw/draw-core'
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { importOfflineDraw } from '../api/draws'
import { RoutePath } from '../router/routes'
import { isAdmin } from '../stores/auth'
import { errorMessage } from '../utils/format'

/** The result of checking the chosen file in the browser before it is sent. */
const FileCheck = { None: '', Ok: 'ok', Changed: 'changed', Unreadable: 'unreadable' } as const
type FileCheck = (typeof FileCheck)[keyof typeof FileCheck]

const router = useRouter()
const exportFile = ref<File | null>(null)
const protocol = ref<File | null>(null)
const parsed = ref<OfflineExport | null>(null)
const localCheck = ref<FileCheck>(FileCheck.None)
const overrideReason = ref('')
const error = ref('')
const busy = ref(false)

async function pick(e: Event) {
  exportFile.value = (e.target as HTMLInputElement).files?.[0] ?? null
  parsed.value = null
  localCheck.value = FileCheck.None
  if (!exportFile.value) return
  try {
    parsed.value = JSON.parse(await exportFile.value.text()) as OfflineExport
    localCheck.value = exportHashMatches(parsed.value) ? FileCheck.Ok : FileCheck.Changed
  } catch {
    localCheck.value = FileCheck.Unreadable
  }
}

async function submit() {
  if (!exportFile.value) return
  busy.value = true
  error.value = ''
  try {
    const { id } = await importOfflineDraw({ exportFile: exportFile.value, protocol: protocol.value, supersedeReason: overrideReason.value })
    router.push(RoutePath.draw(id))
  } catch (e) {
    error.value = errorMessage(e)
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
    <p v-if="localCheck === FileCheck.Ok" class="notice ok">The file is unchanged since export.</p>
    <p v-if="localCheck === FileCheck.Changed" class="notice bad">The file was changed after export. It will be refused.</p>
    <p v-if="localCheck === FileCheck.Unreadable" class="notice bad">This is not a readable export file.</p>
    <p v-if="parsed" class="muted">
      {{ parsed.competition?.name }} {{ parsed.competition?.codex }} {{ parsed.competition?.date }} ·
      {{ parsed.start_list?.length }} athletes · drawn at {{ parsed.laptop_draw_time }} (laptop clock)
    </p>
    <label>Scan of the signed protocol (optional)</label>
    <input type="file" accept="application/pdf,image/*" @change="protocol = ($event.target as HTMLInputElement).files?.[0] ?? null" />
    <template v-if="isAdmin()">
      <label>Admin only: reason to replace an online draw the TD already confirmed</label>
      <input v-model="overrideReason" placeholder="Leave empty unless asked" />
    </template>
    <p v-if="error" class="notice bad">{{ error }}</p>
    <p><button :disabled="busy || !exportFile || localCheck !== FileCheck.Ok" @click="submit">Import</button></p>
  </section>
</template>
