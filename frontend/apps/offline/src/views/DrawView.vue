<script setup lang="ts">
import { StartOrderCard } from '@fis-draw/ui'
import { DrawMode } from '@fis-draw/draw-core'
import { computed } from 'vue'
import OfflineEvidence from '../components/draw/OfflineEvidence.vue'
import { APP_VERSION } from '../config/constants'
import { Phase } from '../domain/enums'
import { useDrawSession } from '../stores/drawSession'
import { timeOfDay } from '../utils/format'

/** The same page as the online app's draw page; "Save the draw file" takes the place of "confirm". */
const store = useDrawSession()
const { session, exported } = store

const title = computed(() => session.value.competition.name || 'Draw')
const saved = computed(() => session.value.phase === Phase.Exported)
const rows = computed(() => {
  const byCode = new Map((session.value.start_list ?? []).map((athlete) => [athlete.fis_code, athlete]))
  return (session.value.results ?? []).map((result) => {
    const athlete = byCode.get(result.fis_code)
    return { start_order: result.start_order, fis_code: result.fis_code, name: athlete?.name, nation: athlete?.nation, birth_year: athlete?.birth_year, group: result.group, rank: result.seeded ? result.rank : null }
  })
})
</script>

<template>
  <h1>{{ title }} <span v-if="session.mode === DrawMode.Test" class="pill warn">test draw</span></h1>
  <p class="muted">
    {{ session.competition.codex }} · drawn {{ timeOfDay(session.laptop_draw_time) }} (laptop clock) · offline, dice · app v{{ APP_VERSION }}
  </p>

  <section v-if="!saved" class="notice warn no-print">
    <strong>Not imported yet.</strong> Save the draw file, and import it in the online app (Import offline draw) as soon as the connection is back.
    Do not edit it: the server recomputes everything.
    <p><button @click="store.saveFile">Save the draw file (.fisdraw.json)</button></p>
  </section>
  <section v-else class="notice ok no-print">
    <strong>Draw file saved.</strong> Import it in the online app (Import offline draw) as soon as the connection is back.
    <p><button class="secondary" @click="store.saveFile">Save it again</button></p>
  </section>

  <StartOrderCard :athletes="rows" :groups="session.groups ?? []" />
  <OfflineEvidence :session="session" :exported="exported" />

  <div class="sign">
    <div>Technical Delegate ____________________</div>
    <div>Witness ____________________</div>
  </div>
</template>
