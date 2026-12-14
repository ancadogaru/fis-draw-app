<script setup lang="ts">
import { computed } from 'vue'
import { qrSvg } from '../../io/protocolQr'

const props = defineProps<{ code: string }>()
const svg = computed(() => qrSvg(props.code))
</script>

<template>
  <div class="qr" v-html="svg"></div>
</template>
