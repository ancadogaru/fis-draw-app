<script setup lang="ts">
import { printPage } from '../../io/browser'

const emit = defineEmits<{ save: [] }>()
</script>

<template>
  <div class="card no-print">
    <p><button @click="emit('save')">Save the draw file (.fisdraw.json)</button> <button class="secondary" @click="printPage">Print the protocol</button></p>
    <p class="muted">Import the file as soon as the connection is back: Import offline draw, in the online app. Do not edit it: the server recomputes everything.</p>
  </div>
</template>
