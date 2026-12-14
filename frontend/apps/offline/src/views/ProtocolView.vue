<script setup lang="ts">
import DrawProtocol from '../components/protocol/DrawProtocol.vue'
import ExportActions from '../components/protocol/ExportActions.vue'
import PressClock from '../components/ceremony/PressClock.vue'
import StartOverCard from '../components/protocol/StartOverCard.vue'
import { useDrawSession } from '../stores/drawSession'

const store = useDrawSession()
const { session: s, exported } = store
</script>

<template>
  <section class="protocol">
    <PressClock class="no-print" :pressed-at="s.laptop_draw_time" large />
    <ExportActions v-if="exported" @save="store.saveFile" />
    <DrawProtocol :session="s" :exported="exported" />
    <StartOverCard @restart="store.startOver" />
  </section>
</template>
