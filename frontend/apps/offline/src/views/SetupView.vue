<script setup lang="ts">
import { computed } from 'vue'
import AthleteTable from '../components/setup/AthleteTable.vue'
import CompetitionForm from '../components/setup/CompetitionForm.vue'
import StartListPaste from '../components/setup/StartListPaste.vue'
import StartListWarnings from '../components/StartListWarnings.vue'
import { warnings } from '../domain/ceremony'
import { useDrawSession } from '../stores/drawSession'

const store = useDrawSession()
const { session: s } = store
const listWarnings = computed(() => warnings(s.value))
</script>

<template>
  <section class="card">
    <h2>1. Competition and start list</h2>
    <CompetitionForm />
    <h3>Start list ({{ s.athletes.length }} athletes)</h3>
    <StartListPaste @use="store.usePastedStartList" />
    <StartListWarnings :warnings="listWarnings" />
    <AthleteTable :athletes="s.athletes" />
    <p class="muted">Locking fixes the list and the rules, and shows the start list hash to read out before the dice are rolled.</p>
    <p><button :disabled="!s.athletes.length" @click="store.lock">Lock the start list</button></p>
  </section>
</template>
