<script setup lang="ts">
import { SEED_DOMAIN } from '@fis-draw/draw-core'
import { computed } from 'vue'
import { beaconOf } from '../../domain/beacons'
import { DrawSource, RandomnessSource } from '../../domain/enums'
import type { Draw } from '../../types/draw'
import { stamp } from '../../utils/format'

const props = defineProps<{ draw: Draw }>()
const beacon = computed(() => beaconOf(props.draw.evidence.external))
const beaconRound = computed(() => beacon.value?.roundInfo(props.draw.evidence.external) ?? null)
</script>

<template>
  <section class="card">
    <h2>Evidence</h2>
    <table>
      <tbody>
        <tr v-if="draw.source === DrawSource.Offline"><th>Time of the press</th><td>{{ stamp(draw.drawn_at) }}<br /><span class="muted">Laptop clock of the offline app. Not part of the seed.</span></td></tr>
        <tr v-else-if="draw.source === DrawSource.Manual"><th>Drawn at</th><td>{{ stamp(draw.drawn_at) }}<br /><span class="muted">Entered by the TD.</span></td></tr>
        <tr v-else><th>START pressed at</th><td>{{ stamp(draw.drawn_at) }}<br /><span class="muted">Server clock when the request arrived. Recorded only, not part of the seed.</span></td></tr>
        <tr v-if="beacon && beaconRound"><th>{{ beacon.label }} round</th><td>
          Round {{ beaconRound.round }}<template v-if="beaconRound.publishedAt">, published {{ stamp(beaconRound.publishedAt) }}</template><br />
          <span class="muted">{{ beacon.label }} numbers its values in rounds. The draw uses the first round published after START.
            Check it: <a :href="beaconRound.url" target="_blank" rel="noopener">{{ beaconRound.url }}</a></span>
        </td></tr>
        <tr><th>Algorithm</th><td><span class="hash">{{ draw.evidence.algorithm }}</span><br /><span class="muted">Fisher–Yates shuffle. Hash function for every value below: SHA-256. Random numbers: SHA-256(seed, counter), unbiased by rejection sampling.</span></td></tr>
        <tr><th>Start list hash</th><td><span class="hash">{{ draw.evidence.start_list_hash }}</span><br /><span class="muted">SHA-256 of the start list as canonical JSON (RFC 8785).</span></td></tr>
        <tr><th>Rule set hash</th><td><span class="hash">{{ draw.evidence.rule_set_hash }}</span><br /><span class="muted">SHA-256 of the rule set as canonical JSON (RFC 8785).</span></td></tr>
        <tr><th>{{ draw.evidence.external.source === RandomnessSource.Dice ? 'Dice' : beacon?.label ?? draw.evidence.external.source }} random value</th><td><span class="hash">{{ draw.evidence.external.randomness }}</span><br />
          <span class="muted">{{ draw.evidence.external.source === RandomnessSource.Dice
            ? 'SHA-256 of the dice rolls as typed. It goes into the seed.'
            : beacon?.randomnessNote ?? 'The value the randomness source published for this round. It goes into the seed.' }}</span></td></tr>
        <tr><th>Seed</th><td><span class="hash">{{ draw.evidence.seed ?? '–' }}</span><br /><span class="muted">SHA-256("{{ SEED_DOMAIN }}", start list hash, rule set hash, random value, round number). Nothing chosen by the server goes into it.</span></td></tr>
        <tr><th>Signature</th><td><span class="hash">{{ draw.evidence.signature.algorithm }}, key {{ draw.evidence.signature.key_id }}</span><br /><span class="muted">ECDSA on the P-256 curve over SHA-256: the server signs the whole record, so any change is detectable (public key: GET /signing-key).</span></td></tr>
      </tbody>
    </table>
  </section>
</template>
