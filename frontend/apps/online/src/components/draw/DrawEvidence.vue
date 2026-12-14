<script setup lang="ts">
import { computed } from 'vue'
import { drandRoundInfo } from '../../domain/drand'
import { DrawSource, RandomnessSource } from '../../domain/enums'
import type { Draw } from '../../types/draw'
import { stamp } from '../../utils/format'

const props = defineProps<{ d: Draw }>()
const drandRound = computed(() => drandRoundInfo(props.d.evidence.external))
</script>

<template>
  <section class="card">
    <h2>Evidence</h2>
    <table>
      <tbody>
        <tr v-if="d.source === DrawSource.Offline"><th>Official time of the press</th><td>{{ stamp(d.drawn_at) }}<br /><span class="muted">Typed by the TD. Laptop clock: {{ stamp(String(d.details?.laptop_draw_time ?? '')) }}. Not part of the seed.</span></td></tr>
        <tr v-else-if="d.source === DrawSource.Manual"><th>Drawn at</th><td>{{ stamp(d.drawn_at) }}<br /><span class="muted">Entered by the TD.</span></td></tr>
        <tr v-else><th>START pressed at</th><td>{{ stamp(d.drawn_at) }}<br /><span class="muted">Server clock when the request arrived. Recorded only, not part of the seed.</span></td></tr>
        <tr v-if="drandRound"><th>drand round</th><td>
          Round {{ drandRound.round }}<template v-if="drandRound.publishedAt">, published {{ stamp(drandRound.publishedAt) }}</template><br />
          <span class="muted">drand numbers its values: a new round every 3 seconds. The draw uses the first round published after START.
            Check it: <a :href="drandRound.url" target="_blank" rel="noopener">{{ drandRound.url }}</a></span>
        </td></tr>
        <tr><th>Algorithm</th><td><span class="hash">{{ d.evidence.algorithm }}</span><br /><span class="muted">Fisher–Yates shuffle. Hash function for every value below: SHA-256. Random numbers: SHA-256(seed, counter), unbiased by rejection sampling.</span></td></tr>
        <tr><th>Start list hash</th><td><span class="hash">{{ d.evidence.start_list_hash }}</span><br /><span class="muted">SHA-256 of the start list as canonical JSON (RFC 8785).</span></td></tr>
        <tr><th>Rule set hash</th><td><span class="hash">{{ d.evidence.rule_set_hash }}</span><br /><span class="muted">SHA-256 of the rule set as canonical JSON (RFC 8785).</span></td></tr>
        <tr><th>Commitment</th><td><span class="hash">{{ d.evidence.commitment ?? '–' }}</span><br /><span class="muted">SHA-256 of the server secret.</span></td></tr>
        <tr><th>Server secret</th><td><span class="hash">{{ d.evidence.server_secret ?? '–' }}</span><br /><span class="muted">32 random bytes chosen by the server before the randomness was known.</span></td></tr>
        <tr><th>{{ d.evidence.external.source === RandomnessSource.Dice ? 'Dice random value' : 'drand random value' }}</th><td><span class="hash">{{ d.evidence.external.randomness }}</span><br />
          <span class="muted">{{ d.evidence.external.source === RandomnessSource.Dice
            ? 'SHA-256 of the dice digits as typed. It goes into the seed.'
            : 'The random number drand published for this round: SHA-256 of the round\'s signature, so anyone can check it. It goes into the seed.' }}</span></td></tr>
        <tr><th>Seed</th><td><span class="hash">{{ d.evidence.seed ?? '–' }}</span><br /><span class="muted">SHA-256("FIS-DRAW-v1", start list hash, rule set hash, server secret, random value, round number).</span></td></tr>
        <tr><th>Signature</th><td><span class="hash">{{ d.evidence.signature.algorithm }}, key {{ d.evidence.signature.key_id }}</span><br /><span class="muted">ECDSA on the P-256 curve over SHA-256: the server signs the whole record, so any change is detectable (public key: GET /signing-key).</span></td></tr>
      </tbody>
    </table>
  </section>
</template>
