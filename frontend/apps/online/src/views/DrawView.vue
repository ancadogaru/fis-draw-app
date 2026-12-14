<script setup lang="ts">
import { StartOrderCard } from '@fis-draw/ui'
import { computed, onMounted, ref, watch } from 'vue'
import { acknowledgeDraw, getDraw } from '../api/draws'
import { ApiError } from '../api/http'
import DrawEvidence from '../components/draw/DrawEvidence.vue'
import DrawStatusNotices from '../components/draw/DrawStatusNotices.vue'
import DrawVerification from '../components/draw/DrawVerification.vue'
import { DrawMode, DrawStatus, VerificationLabel } from '../domain/enums'
import { canDraw } from '../stores/auth'
import type { Draw } from '../types/draw'
import { errorMessage, localDateTime, shortId } from '../utils/format'

const NOT_PUBLIC = 'This draw does not exist, or it is not public yet because the Technical Delegate has not confirmed it.'

const props = defineProps<{ id: string }>()
const draw = ref<Draw | null>(null)
const error = ref('')
const confirming = ref(false)

async function load() {
  error.value = ''
  try {
    draw.value = await getDraw(props.id)
  } catch (failure) {
    error.value = failure instanceof ApiError && failure.notFound ? NOT_PUBLIC : errorMessage(failure)
  }
}
onMounted(load)
watch(() => props.id, load)

// The server decides who may confirm (the official who drew, or an admin) and answers 403 otherwise.
const mayConfirm = computed(() => !!draw.value && !draw.value.acknowledged && draw.value.status === DrawStatus.Completed && canDraw())

async function confirm() {
  confirming.value = true
  try {
    draw.value = await acknowledgeDraw(props.id)
  } catch (failure) {
    error.value = errorMessage(failure)
    await load()
  } finally {
    confirming.value = false
  }
}

const title = computed(() => draw.value?.competition?.name ?? `Draw ${shortId(props.id)}`)
</script>

<template>
  <p v-if="error" class="notice bad">{{ error }}</p>
  <template v-if="draw">
    <h1>{{ title }} <span v-if="draw.mode === DrawMode.Test" class="pill warn">test draw</span></h1>
    <p class="muted">
      {{ draw.competition?.codex }} {{ draw.competition?.place }} {{ draw.competition?.date }} ·
      drawn {{ localDateTime(draw.drawn_at ?? draw.created_at) }} by {{ draw.created_by }} ·
      {{ draw.source }}, {{ VerificationLabel[draw.verification] ?? draw.verification }}
    </p>

    <DrawStatusNotices :draw="draw" :may-confirm="mayConfirm" :confirming="confirming" @confirm="confirm" />

    <StartOrderCard :athletes="draw.athletes" :groups="draw.groups" />

    <DrawVerification :draw="draw" />

    <DrawEvidence :draw="draw" />

    <div class="sign">
      <div>Technical Delegate ____________________</div>
      <div>Witness ____________________</div>
    </div>
  </template>
</template>
