<script setup lang="ts">
import { onMounted, provide } from 'vue'
import AppHeader from './components/AppHeader.vue'
import { Phase } from './domain/enums'
import { isProtocolPhase } from './domain/session'
import { browserSessionRepository } from './storage/sessionRepository'
import { createDrawSessionStore, DRAW_SESSION } from './stores/drawSession'
import CeremonyView from './views/CeremonyView.vue'
import ProtocolView from './views/ProtocolView.vue'
import SetupView from './views/SetupView.vue'

const store = createDrawSessionStore(browserSessionRepository())
provide(DRAW_SESSION, store)
const { session: s, loaded, error } = store

onMounted(store.init)
</script>

<template>
  <AppHeader :phase="s.phase" />

  <main v-if="loaded">
    <p v-if="error" class="notice bad no-print">{{ error }}</p>
    <SetupView v-if="s.phase === Phase.Setup" />
    <CeremonyView v-if="s.phase === Phase.Locked" />
    <ProtocolView v-if="isProtocolPhase(s.phase)" />
  </main>
</template>
