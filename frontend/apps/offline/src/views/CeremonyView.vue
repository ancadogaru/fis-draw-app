<script setup lang="ts">
import DiceEntry from '../components/ceremony/DiceEntry.vue'
import FingerprintBoard from '../components/ceremony/FingerprintBoard.vue'
import PressClock from '../components/ceremony/PressClock.vue'
import PressControl from '../components/ceremony/PressControl.vue'
import { useDrawSession } from '../stores/drawSession'

const store = useDrawSession()
const { session: s } = store
</script>

<template>
  <section class="card">
    <h2>2. Dice and the press</h2>
    <FingerprintBoard :start-list-hash="s.start_list_hash" :rule-set-hash="s.rule_set_hash" />
    <DiceEntry v-if="!s.dice" @record="store.enterDice" />
    <PressControl v-else :dice="s.dice" @press="store.press" />
    <PressClock :pressed-at="null" large />
  </section>
</template>
