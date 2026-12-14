<script setup lang="ts">
import { computed } from 'vue'
import { DrawStatus } from '../../domain/enums'
import { RoutePath } from '../../router/routes'
import type { DiceFallbackDetails, Draw } from '../../types/draw'
import { shortId } from '../../utils/format'

const props = defineProps<{ d: Draw; mayConfirm: boolean; confirming: boolean }>()
/** Set when the draw used witnessed dice because the randomness beacon was unreachable. */
const fallback = computed(() => (props.d.details?.randomness_fallback as DiceFallbackDetails | undefined) ?? null)
const emit = defineEmits<{ confirm: [] }>()
</script>

<template>
  <p v-for="w in d.warnings ?? []" :key="w.fis_codes.join()" class="notice warn">{{ w.message }}</p>
  <section v-if="!d.acknowledged && d.status === DrawStatus.Completed" class="notice warn">
    <strong>Not confirmed yet.</strong> This draw is stored but not public until the Technical Delegate confirms it reached their screen.
    <p v-if="mayConfirm"><button :disabled="confirming" @click="emit('confirm')">I have this start order on my screen: confirm</button></p>
    <p v-else class="muted">Only the official who made the draw, or an admin, can confirm it.</p>
  </section>
  <section v-if="d.status === DrawStatus.Superseded" class="notice bad">
    <strong>Superseded.</strong> This draw was replaced
    <template v-if="d.superseded_by"> by <RouterLink :to="RoutePath.draw(d.superseded_by)">draw {{ shortId(d.superseded_by) }}</RouterLink></template>.
    It stays on record.
  </section>
  <section v-if="fallback" class="notice warn">
    <strong>Witnessed dice.</strong> The randomness beacon ({{ fallback.beacon }}) could not be reached, so dice rolled in front of the jury
    were the outside randomness. Dice: <span class="hash">{{ d.details?.dice }}</span>.
    Witnesses: {{ fallback.witnesses.join(', ') }}. Entered by {{ fallback.entered_by }}. Reason: {{ fallback.reason }}
  </section>
  <section v-if="d.supersedes_draw_id" class="notice warn">
    Replaces <RouterLink :to="RoutePath.draw(d.supersedes_draw_id)">draw {{ shortId(d.supersedes_draw_id) }}</RouterLink>.
    Reason: {{ d.supersede_reason }}
  </section>
</template>
