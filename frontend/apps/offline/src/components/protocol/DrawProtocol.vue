<script setup lang="ts">
import type { OfflineExport } from '@fis-draw/draw-core'
import { computed } from 'vue'
import { DrawMode } from '../../domain/enums'
import type { Session } from '../../domain/session'
import { protocolCode } from '../../io/drawFile'
import { timeOfDay } from '../../utils/format'
import ProtocolQr from './ProtocolQr.vue'

const props = defineProps<{ session: Session; exported: OfflineExport | null }>()
const names = computed(() => new Map((props.session.start_list ?? []).map((a) => [a.fis_code, a])))
</script>

<template>
  <div class="card">
    <h2>Draw protocol <span v-if="session.mode === DrawMode.Test" class="tag">TEST</span></h2>
    <p>{{ session.competition.name }} · Codex {{ session.competition.codex }}</p>
    <table class="kv">
      <tr><th>Rule set</th><td>{{ session.rule_set?.name }}</td></tr>
      <tr><th>Window opened</th><td>{{ timeOfDay(session.window_opened_at) }}</td></tr>
      <tr><th>Dice</th><td class="mono">{{ session.dice }}</td></tr>
      <tr><th>Press, laptop clock</th><td>{{ timeOfDay(session.laptop_draw_time) }}</td></tr>
      <tr><th>Press, official clock</th><td>{{ timeOfDay(session.official_draw_time) }}<span v-if="session.gap_reason"> ({{ session.time_difference_seconds }} s: {{ session.gap_reason }})</span></td></tr>
      <tr><th>Commitment</th><td class="mono small">{{ session.commitment }}</td></tr>
      <tr><th>Secret</th><td class="mono small">{{ session.server_secret }}</td></tr>
      <tr><th>Seed</th><td class="mono small">{{ session.seed }}</td></tr>
      <tr v-if="exported"><th>File hash</th><td class="mono small">{{ exported.export_hash }}</td></tr>
      <tr v-if="session.superseded.length"><th>Reopened</th><td>{{ session.superseded.length }} time(s), window expired</td></tr>
    </table>
    <p class="muted small">Groups: <span v-for="g in session.groups ?? []" :key="g.group">{{ g.group }}: ranks {{ g.from_rank }}–{{ g.to_rank }}{{ g.extended ? ' (extended for a tie)' : '' }}. </span></p>
    <table>
      <thead><tr><th>Start</th><th>FIS code</th><th>Name</th><th>Nation</th><th>Group</th><th>Rank</th></tr></thead>
      <tbody><tr v-for="r in session.results ?? []" :key="r.fis_code">
        <td>{{ r.start_order }}</td><td>{{ r.fis_code }}</td><td>{{ names.get(r.fis_code)?.name }}</td>
        <td>{{ names.get(r.fis_code)?.nation }}</td><td>{{ r.group }}</td><td>{{ r.seeded ? r.rank : '–' }}</td>
      </tr></tbody>
    </table>
    <div class="sign">
      <ProtocolQr v-if="exported" :code="protocolCode(exported)" />
      <div>TD: {{ session.operator }} ____________________</div>
      <div>Witness: {{ session.witness }} ____________________</div>
    </div>
  </div>
</template>
