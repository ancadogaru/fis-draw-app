<script setup lang="ts">
import { DICE_FACES, DICE_ROLLS, preflight, resolveRuleSet, startListWarnings } from '@fis-draw/draw-core'
import { CompetitionCard, DiceInputs, DrawNotices, PressClock, StartButton, StartListCard } from '@fis-draw/ui'
import { computed, ref } from 'vue'
import FingerprintBoard from '../components/draw/FingerprintBoard.vue'
import { findRuleSet } from '../data/ruleSets'
import { Phase } from '../domain/enums'
import { useDrawSession } from '../stores/drawSession'

/**
 * The same page as the online app's New draw: competition, start list, then START.
 * The only addition: dice are the randomness, so the list is locked and the dice typed before START.
 */
const store = useDrawSession()
const { session, error, listErrors, ruleSetKey, ruleSets } = store

const ruleSetOptions = computed(() => ruleSets.map((choice) => ({ value: choice.key, label: choice.name })))
const resolved = computed(() => {
  const chosen = session.value.phase === Phase.Setup ? findRuleSet(ruleSetKey.value, ruleSets)?.ruleSet : session.value.rule_set
  return chosen ? resolveRuleSet(chosen) : null
})
const locked = computed(() => session.value.phase === Phase.Locked)
const warnings = computed(() => startListWarnings(session.value.athletes))
const listProblem = computed(() => preflight(session.value.athletes, resolved.value))

const first = ref('')
const second = ref('')
function recordDice(): void {
  if (store.enterDice(first.value, second.value)) first.value = second.value = ''
}
</script>

<template>
  <h1>New draw</h1>
  <p class="muted">
    Offline backup: the randomness comes from an ordinary six-sided die rolled in public, in front of the jury.
    This page works without internet and keeps everything in this browser.
  </p>

  <CompetitionCard v-model:competition="session.competition" v-model:mode="session.mode" v-model:rule-set="ruleSetKey"
    :rule-set-options="ruleSetOptions" :resolved="resolved" :disabled="locked" />
  <StartListCard :athletes="session.athletes" :errors="listErrors" :disabled="locked" @use="store.usePastedStartList" />
  <DrawNotices :warnings="warnings" :preflight="listProblem" :error="error" />

  <section class="card">
    <h2>Dice</h2>
    <template v-if="!locked">
      <p>Before the dice are rolled, lock the start list: its hash is read out, so the list cannot change once the dice are known.</p>
      <p><button :disabled="!session.athletes.length || !!listProblem" @click="store.lock">Lock the start list</button></p>
    </template>
    <template v-else>
      <FingerprintBoard :start-list-hash="session.start_list_hash" :rule-set-hash="session.rule_set_hash" />
      <ol>
        <li>Roll an ordinary six-sided die {{ DICE_ROLLS }} times in front of the jury. Rolling several dice at once is fine: read them left to right.</li>
        <li>Type each roll (1 to {{ DICE_FACES }}) in the order rolled, twice; spaces are ignored.</li>
      </ol>
      <template v-if="!session.dice">
        <DiceInputs v-model:first="first" v-model:second="second" :rolls="DICE_ROLLS" :faces="DICE_FACES" />
        <p><button @click="recordDice">Record the dice</button></p>
      </template>
      <p v-else class="notice ok">Dice recorded: <strong class="mono">{{ session.dice }}</strong>. Press START when everyone is ready.</p>
    </template>
  </section>

  <PressClock :pressed-at="null" clock="laptop clock" large />
  <StartButton :disabled="!locked || !session.dice" @press="store.press" />
</template>
