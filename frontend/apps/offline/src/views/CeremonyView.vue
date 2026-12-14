<script setup lang="ts">
import { computed } from 'vue'
import CommitmentBoard from '../components/ceremony/CommitmentBoard.vue'
import DiceEntry from '../components/ceremony/DiceEntry.vue'
import PressControl from '../components/ceremony/PressControl.vue'
import WindowStatus from '../components/ceremony/WindowStatus.vue'
import { useNow } from '../composables/useNow'
import { secondsLeft, windowClosesAt, windowOpen } from '../domain/ceremony'
import { useDrawSession } from '../stores/drawSession'
import { minutesSeconds } from '../utils/format'

const store = useDrawSession()
const { session: s } = store
const now = useNow()

const closesAt = computed(() => windowClosesAt(s.value))
const isOpen = computed(() => windowOpen(s.value, now.value))
const remaining = computed(() => {
  const left = secondsLeft(s.value, now.value)
  return left === null ? '' : minutesSeconds(left)
})
</script>

<template>
  <section class="card">
    <h2>2. Dice and the press</h2>
    <CommitmentBoard :commitment="s.commitment!" :start-list-hash="s.start_list_hash" :rule-set-hash="s.rule_set_hash" />
    <WindowStatus :open="isOpen" :remaining="remaining" :opened-at="s.window_opened_at" :closes-at="closesAt" @reopen="store.reopen" />
    <DiceEntry v-if="isOpen && !s.dice" @record="store.enterDice" />
    <PressControl v-if="isOpen && s.dice" :dice="s.dice" @press="store.press" />
  </section>
</template>
