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
const d = ref<Draw | null>(null)
const error = ref('')
const confirming = ref(false)

async function load() {
  error.value = ''
  try {
    d.value = await getDraw(props.id)
  } catch (e) {
    error.value = e instanceof ApiError && e.notFound ? NOT_PUBLIC : errorMessage(e)
  }
}
onMounted(load)
watch(() => props.id, load)

// The server decides who may confirm (the official who drew, or an admin) and answers 403 otherwise.
const mayConfirm = computed(() => !!d.value && !d.value.acknowledged && d.value.status === DrawStatus.Completed && canDraw())

async function confirm() {
  confirming.value = true
  try {
    d.value = await acknowledgeDraw(props.id)
  } catch (e) {
    error.value = errorMessage(e)
    await load()
  } finally {
    confirming.value = false
  }
}

const title = computed(() => d.value?.competition?.name ?? `Draw ${shortId(props.id)}`)
</script>

<template>
  <p v-if="error" class="notice bad">{{ error }}</p>
  <template v-if="d">
    <h1>{{ title }} <span v-if="d.mode === DrawMode.Test" class="pill warn">test draw</span></h1>
    <p class="muted">
      {{ d.competition?.codex }} {{ d.competition?.place }} {{ d.competition?.date }} ·
      drawn {{ localDateTime(d.drawn_at ?? d.created_at) }} by {{ d.created_by }} ·
      {{ d.source }}, {{ VerificationLabel[d.verification] ?? d.verification }}
    </p>

    <DrawStatusNotices :d="d" :may-confirm="mayConfirm" :confirming="confirming" @confirm="confirm" />

    <StartOrderCard :athletes="d.athletes" :groups="d.groups" />

    <DrawVerification :d="d" />

    <DrawEvidence :d="d" />

    <div class="sign">
      <div>Technical Delegate ____________________</div>
      <div>Witness ____________________</div>
    </div>
  </template>
</template>
