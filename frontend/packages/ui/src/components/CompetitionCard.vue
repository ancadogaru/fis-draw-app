<script setup lang="ts">
import { DrawMode, type ResolvedRuleSet } from '@fis-draw/draw-core'
import type { Competition, RuleSetOption } from '../types'

/** Competition, draw type and rule set: the first card of a new draw, the same online and offline. */
defineProps<{ ruleSetOptions: readonly RuleSetOption[]; resolved: ResolvedRuleSet | null; disabled?: boolean }>()
const competition = defineModel<Competition>('competition', { required: true })
const mode = defineModel<DrawMode>('mode', { required: true })
const ruleSet = defineModel<string | number>('ruleSet', { required: true })
</script>

<template>
  <section class="card">
    <h2>Competition</h2>
    <fieldset :disabled="disabled">
      <div class="row">
        <div><label for="competition-name">Competition name</label>
          <input id="competition-name" v-model="competition.name" placeholder="e.g. Men's Giant Slalom, FIS race" /></div>
        <div><label for="competition-codex">FIS codex</label>
          <input id="competition-codex" v-model="competition.codex" placeholder="e.g. 0042" /></div>
      </div>
      <div class="row">
        <div><label for="draw-mode">Draw type</label>
          <select id="draw-mode" v-model="mode"><option :value="DrawMode.Test">Test</option><option :value="DrawMode.Official">Official</option></select></div>
        <div><label for="rule-set">Rule set</label>
          <select id="rule-set" v-model="ruleSet">
            <option v-for="o in ruleSetOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
          </select></div>
      </div>
    </fieldset>
    <p v-if="resolved" class="muted">
      Seeding by {{ resolved.seeding_field }} ({{ resolved.seeding_order }}), ties: {{ resolved.tie_policy }}.
      Groups: <span v-for="g in resolved.groups" :key="g.from">{{ g.from }}–{{ g.to ?? 'end' }} {{ g.order }}; </span>
    </p>
  </section>
</template>
