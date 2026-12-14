<script setup lang="ts">
import { ref } from 'vue'
import { verifyDraw } from '../../api/draws'
import { verifyInBrowser, type Check } from '../../domain/verify'
import type { Draw, ServerVerification } from '../../types/draw'

const props = defineProps<{ d: Draw }>()
const browserChecks = ref<Check[] | null>(null)
const serverCheck = ref<ServerVerification | null>(null)

async function verify() {
  browserChecks.value = verifyInBrowser(props.d)
  serverCheck.value = await verifyDraw(props.d.id)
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
        <tr v-for="c in browserChecks" :key="c.label">
          <td>{{ c.label }} <span class="muted">{{ c.detail }}</span></td>
          <td><span class="pill" :class="c.ok === null ? 'warn' : c.ok ? 'ok' : 'bad'">{{ c.ok === null ? 'n/a' : c.ok ? 'ok' : 'FAILED' }}</span></td>
        </tr>
      </tbody>
    </table>
    <template v-if="serverCheck">
      <p><strong>Server:</strong> <span class="pill" :class="serverCheck.verified ? 'ok' : 'warn'">{{ serverCheck.verified ? 'verified' : 'not verifiable' }}</span>
        {{ serverCheck.note }}</p>
    </template>
  </section>
</template>
