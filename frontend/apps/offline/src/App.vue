<script setup lang="ts">
import { AppHeader } from '@fis-draw/ui'
import { onMounted, provide } from 'vue'
import { APP_VERSION } from './config/constants'
import { isProtocolPhase } from './domain/session'
import { browserSessionRepository } from './storage/sessionRepository'
import { createDrawSessionStore, DRAW_SESSION } from './stores/drawSession'
import DrawView from './views/DrawView.vue'
import NewDrawView from './views/NewDrawView.vue'

const store = createDrawSessionStore(browserSessionRepository())
provide(DRAW_SESSION, store)
const { session, loaded } = store

onMounted(store.init)
</script>

<template>
  <AppHeader title="FIS start order draw">
    <button class="link" :class="{ active: !isProtocolPhase(session.phase) }" @click="store.newDraw">New draw</button>
    <template #right><span class="muted">Offline backup v{{ APP_VERSION }} · works without internet · autosaved</span></template>
  </AppHeader>
  <main v-if="loaded">
    <DrawView v-if="isProtocolPhase(session.phase)" />
    <NewDrawView v-else />
  </main>
</template>
