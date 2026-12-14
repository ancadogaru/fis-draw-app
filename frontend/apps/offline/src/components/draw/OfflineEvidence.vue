<script setup lang="ts">
import { ALGORITHM, SEED_DOMAIN, diceRandomness, type OfflineExport } from '@fis-draw/draw-core'
import { computed } from 'vue'
import type { Session } from '../../domain/session'
import { protocolCode } from '../../io/drawFile'
import { timeOfDay } from '../../utils/format'
import ProtocolQr from './ProtocolQr.vue'

/** The evidence of an offline draw, row for row as the online draw page shows it. */
const props = defineProps<{ session: Session; exported: OfflineExport | null }>()
const randomness = computed(() => (props.session.dice ? diceRandomness(props.session.dice) : ''))
</script>

<template>
  <section class="card">
    <h2>Evidence</h2>
    <table>
      <tbody>
        <tr><th>START pressed at</th><td>{{ timeOfDay(session.laptop_draw_time) }}<br /><span class="muted">Laptop clock. Recorded only, not part of the seed.</span></td></tr>
        <tr><th>Start list locked at</th><td>{{ timeOfDay(session.locked_at) }}<br /><span class="muted">Before the dice were rolled.</span></td></tr>
        <tr><th>Dice</th><td><span class="hash">{{ session.dice }}</span><br /><span class="muted">Rolled in front of the jury, typed twice.</span></td></tr>
        <tr><th>Algorithm</th><td><span class="hash">{{ ALGORITHM }}</span><br /><span class="muted">Fisher–Yates shuffle. Hash function for every value below: SHA-256. Random numbers: SHA-256(seed, counter), unbiased by rejection sampling.</span></td></tr>
        <tr><th>Start list hash</th><td><span class="hash">{{ session.start_list_hash }}</span><br /><span class="muted">SHA-256 of the start list as canonical JSON (RFC 8785). Its first 16 characters were read out before the dice.</span></td></tr>
        <tr><th>Rule set hash</th><td><span class="hash">{{ session.rule_set_hash }}</span><br /><span class="muted">SHA-256 of the rule set as canonical JSON (RFC 8785).</span></td></tr>
        <tr><th>Dice random value</th><td><span class="hash">{{ randomness }}</span><br /><span class="muted">SHA-256 of the dice rolls as typed. It goes into the seed.</span></td></tr>
        <tr><th>Seed</th><td><span class="hash">{{ session.seed }}</span><br /><span class="muted">SHA-256("{{ SEED_DOMAIN }}", start list hash, rule set hash, random value, round 0).</span></td></tr>
        <tr v-if="exported"><th>Draw file</th><td><span class="hash">{{ exported.export_hash }}</span><br /><span class="muted">SHA-256 of the file. The server recomputes the whole draw from it on import.</span>
          <ProtocolQr :code="protocolCode(exported)" /></td></tr>
      </tbody>
    </table>
  </section>
</template>
