<script setup lang="ts">
import { ref } from 'vue'
import { verifyDraw } from '../../api/draws'
import { verifyInBrowser, type Check } from '../../domain/verify'
import type { Draw, ServerVerification } from '../../types/draw'

const props = defineProps<{ draw: Draw }>()
const browserChecks = ref<Check[] | null>(null)
const serverCheck = ref<ServerVerification | null>(null)

async function verify() {
  browserChecks.value = verifyInBrowser(props.draw)
  serverCheck.value = await verifyDraw(props.draw.id)
}
</script>

<template>
  <section class="card">
    <h2>Check this draw</h2>
    <p class="muted">Your browser recomputes the start order from the published evidence with its own copy of the algorithm, and the server runs its checks too.</p>
    <p><button @click="verify">Verify</button></p>
    <table v-if="browserChecks">
      <thead><tr><th>Recomputed in this browser</th><th /></tr></thead>
      <tbody>
        <tr v-for="check in browserChecks" :key="check.label">
          <td>{{ check.label }} <span class="muted">{{ check.detail }}</span></td>
          <td><span class="pill" :class="check.ok === null ? 'warn' : check.ok ? 'ok' : 'bad'">{{ check.ok === null ? 'n/a' : check.ok ? 'ok' : 'FAILED' }}</span></td>
        </tr>
      </tbody>
    </table>
    <template v-if="serverCheck">
      <p><strong>Server:</strong> <span class="pill" :class="serverCheck.verified ? 'ok' : 'warn'">{{ serverCheck.verified ? 'verified' : 'not verifiable' }}</span>
        {{ serverCheck.note }}</p>
    </template>
  </section>
</template>
