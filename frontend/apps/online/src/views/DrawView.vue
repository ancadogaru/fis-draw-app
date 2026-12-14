<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { acknowledgeDraw, getDraw } from '../api/draws'
import { ApiError } from '../api/http'
import DrawEvidence from '../components/draw/DrawEvidence.vue'
import DrawStatusNotices from '../components/draw/DrawStatusNotices.vue'
import DrawVerification from '../components/draw/DrawVerification.vue'
import StartOrderTable from '../components/StartOrderTable.vue'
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

// The page's CSP forbids inline handlers (onclick=...), so the button calls this.
function printPage(): void { window.print() }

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

    <section class="card">
      <h2>Start order</h2>
      <p class="muted">
        <span v-for="g in d.groups" :key="g.group">Group {{ g.group }}: ranks {{ g.from_rank }}–{{ g.to_rank }}, {{ g.order }}<span v-if="g.extended"> (extended for a tie)</span>. </span>
      </p>
      <StartOrderTable :athletes="d.athletes" />
      <p><button class="secondary no-print" @click="printPage">Print</button></p>
    </section>

    <DrawVerification :d="d" />

    <DrawEvidence :d="d" />
  </template>
</template>
