<script setup lang="ts">
import { DrawMode } from '../../domain/enums'
import { useDrawSession } from '../../stores/drawSession'

const { session: s, ruleSetKey, ruleSets } = useDrawSession()
</script>

<template>
  <div class="grid">
    <label>Competition name <input v-model="s.competition.name" placeholder="e.g. Men's Giant Slalom, FIS race" /></label>
    <label>FIS codex <input v-model="s.competition.codex" placeholder="e.g. 0042" /></label>
    <label>Draw type
      <select v-model="s.mode"><option :value="DrawMode.Official">Official</option><option :value="DrawMode.Test">Test</option></select>
    </label>
    <label>Rule set
      <select v-model="ruleSetKey"><option v-for="r in ruleSets" :key="r.key" :value="r.key">{{ r.name }}</option></select>
    </label>
    <label>Technical Delegate (TD) <input v-model="s.operator" placeholder="Full name" /></label>
    <label>Witness <input v-model="s.witness" placeholder="Full name" /></label>
  </div>
</template>
