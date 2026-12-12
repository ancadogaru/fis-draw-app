<script setup lang="ts">
import { parseStartList, type OfflineExport } from '@fis-draw/draw-core'
import qrcode from 'qrcode-generator'
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { RULE_SETS } from './ruleSets'
import {
  APP_VERSION, DICE_DIGITS, MAX_GAP_SECONDS, WINDOW_MINUTES, buildExport, enterDice, exportFileName, lock, newSession,
  press, protocolCode, reopen, setOfficialTime, warnings, windowClosesAt, windowOpen, type Session,
} from './session'
import { archiveSession, loadSession, saveSession } from './storage'

const s = ref<Session>(newSession())
const loaded = ref(false)
const error = ref('')
const now = ref(new Date())
const pasted = ref('')
const ruleSetKey = ref(RULE_SETS.find((r) => r.key === 'example-brief')?.key ?? RULE_SETS[0]?.key ?? '')
const dice1 = ref('')
const dice2 = ref('')
const armed = ref(false)
const officialTime = ref('')
const gapReason = ref('')
const exported = ref<OfflineExport | null>(null)
const restartWord = ref('')

let timer: number | undefined
onMounted(async () => {
  timer = window.setInterval(() => (now.value = new Date()), 1000)
  try {
    const saved = await loadSession()
    if (saved) s.value = saved
  } catch {
    error.value = 'This browser does not keep data (private mode?). Do not close the tab until the file is saved.'
  }
  if (s.value.official_draw_time) exported.value = buildExport(s.value) // resumed after the time was typed
  loaded.value = true
})
onUnmounted(() => window.clearInterval(timer))

// Autosave after every change, from the first keystroke on.
watch(s, (v) => { if (loaded.value) saveSession(v).catch(() => (error.value = 'Autosave failed. Do not close the tab until the file is saved.')) }, { deep: true })

function attempt(fn: () => void): void {
  error.value = ''
  try {
    fn()
  } catch (e) {
    const details = (e as { errors?: Record<string, string[]> }).errors
    const extra = details ? Object.values(details).flat().join(' ') : ''
    error.value = `${(e as Error).message} ${extra}`.trim()
  }
}

function usePasted(): void {
  attempt(() => {
    const { athletes, errors } = parseStartList(pasted.value)
    if (errors.length) throw new Error(errors.join(' '))
    s.value.athletes = athletes as never
  })
}

function doLock(): void {
  attempt(() => {
    s.value.rule_set = RULE_SETS.find((r) => r.key === ruleSetKey.value)?.ruleSet ?? null
    lock(s.value, new Date())
  })
}

const closesAt = computed(() => windowClosesAt(s.value))
const isOpen = computed(() => windowOpen(s.value, now.value))
const remaining = computed(() => {
  if (!closesAt.value) return ''
  const sec = Math.max(0, Math.floor((closesAt.value.getTime() - now.value.getTime()) / 1000))
  return `${Math.floor(sec / 60)}:${String(sec % 60).padStart(2, '0')}`
})
const listWarnings = computed(() => warnings(s.value))
const names = computed(() => new Map((s.value.start_list ?? []).map((a) => [a.fis_code, a])))

function doDice(): void { attempt(() => enterDice(s.value, new Date(), dice1.value, dice2.value)) }
function doPress(): void { attempt(() => { press(s.value, new Date()); armed.value = false }) }
function doReopen(): void { attempt(() => reopen(s.value, new Date())); dice1.value = dice2.value = '' }

const gap = computed(() => {
  if (!s.value.laptop_draw_time || !/^\d{1,2}:\d{2}(:\d{2})?$/.test(officialTime.value.trim())) return null
  const probe = JSON.parse(JSON.stringify(s.value)) as Session
  try { setOfficialTime(probe, new Date(), officialTime.value, 'probe only, not saved') } catch { return null }
  return probe.time_difference_seconds
})

function doOfficialTime(): void {
  attempt(() => {
    setOfficialTime(s.value, new Date(), officialTime.value, gapReason.value)
    exported.value = buildExport(s.value)
  })
}

function download(): void {
  if (!exported.value) return
  const blob = new Blob([JSON.stringify(exported.value, null, 2)], { type: 'application/json' })
  const a = document.createElement('a')
  a.href = URL.createObjectURL(blob)
  a.download = exportFileName(exported.value)
  a.click()
  URL.revokeObjectURL(a.href)
  s.value.phase = 'exported'
  s.value.event_log.push({ at: new Date().toISOString(), step: 'file_saved', values: { export_hash: exported.value.export_hash } })
  exported.value = buildExport(s.value) // the log entry changes the hash: keep the file and the protocol the same
}

const qrSvg = computed(() => {
  if (!exported.value) return ''
  const qr = qrcode(0, 'M')
  qr.addData(protocolCode(exported.value))
  qr.make()
  return qr.createSvgTag({ cellSize: 3, margin: 2, scalable: true })
})

async function startOver(): Promise<void> {
  if (restartWord.value.trim().toUpperCase() !== 'NEW') return
  await archiveSession(s.value)
  s.value = newSession()
  exported.value = null
  restartWord.value = dice1.value = dice2.value = officialTime.value = gapReason.value = pasted.value = ''
}

function printProtocol(): void { window.print() }

const time = (iso: string | null) => (iso ? new Date(iso).toLocaleTimeString() : '–')
</script>

<template>
  <header class="no-print">
    <strong>FIS start order draw · offline backup</strong>
    <span class="steps">
      <span :class="{ on: s.phase === 'setup' }">1 Start list</span>
      <span :class="{ on: s.phase === 'locked' }">2 Dice and press</span>
      <span :class="{ on: s.phase === 'drawn' || s.phase === 'exported' }">3 Protocol and file</span>
    </span>
    <span class="muted">v{{ APP_VERSION }} · works without internet · autosaved</span>
  </header>

  <main v-if="loaded">
    <p v-if="error" class="notice bad no-print">{{ error }}</p>

    <!-- 1. Setup -->
    <section v-if="s.phase === 'setup'" class="card">
      <h2>1. Competition and start list</h2>
      <div class="grid">
        <label>Competition name <input v-model="s.competition.name" placeholder="e.g. Men's Giant Slalom, FIS race" /><small>As on the FIS calendar.</small></label>
        <label>FIS codex <input v-model="s.competition.codex" placeholder="e.g. 0042" /><small>The race number from the FIS calendar.</small></label>
        <label>Venue (resort) <input v-model="s.competition.place" placeholder="e.g. Sinaia" /><small>Where the race is held. Display only.</small></label>
        <label>Race date <input v-model="s.competition.date" type="date" /><small>The day of the race, not of the draw.</small></label>
        <label>Draw type
          <select v-model="s.mode"><option value="official">Official: the real start order</option><option value="test">Test: practice only, never public</option></select>
        </label>
        <label>Rule set
          <select v-model="ruleSetKey"><option v-for="r in RULE_SETS" :key="r.key" :value="r.key">{{ r.name }}</option></select>
        </label>
        <label>Technical Delegate (TD) <input v-model="s.operator" placeholder="Full name" /><small>Signs the protocol.</small></label>
        <label>Witness <input v-model="s.witness" placeholder="Full name" /><small>Watches the dice and the press; co-signs.</small></label>
      </div>
      <h3>Start list ({{ s.athletes.length }} athletes)</h3>
      <p class="muted">Paste from a spreadsheet, header line first: fis_code; name; nation; birth_year; then fis_points or another seeding column.</p>
      <textarea v-model="pasted" rows="6" placeholder="fis_code;name;nation;birth_year;fis_points"></textarea>
      <p><button class="secondary" @click="usePasted">Use pasted list</button></p>
      <p v-for="w in listWarnings" :key="w.fis_codes.join()" class="notice warn">{{ w.message }}</p>
      <table v-if="s.athletes.length">
        <thead><tr><th>FIS code</th><th>Name</th><th>Nation</th><th>Born</th><th>FIS points</th></tr></thead>
        <tbody><tr v-for="a in s.athletes" :key="String(a.fis_code)">
          <td>{{ a.fis_code }}</td><td>{{ a.name }}</td><td>{{ a.nation }}</td><td>{{ a.birth_year }}</td><td>{{ a.fis_points ?? '–' }}</td>
        </tr></tbody>
      </table>
      <p class="muted">Locking fixes the list and the rules, and shows the commitment to read out before the dice are rolled.</p>
      <p><button :disabled="!s.athletes.length" @click="doLock">Lock the start list</button></p>
    </section>

    <!-- 2. Dice and the one press -->
    <section v-if="s.phase === 'locked'" class="card">
      <h2>2. Dice and the press</h2>
      <p>Read out and write on the board <strong>before</strong> the dice are rolled:</p>
      <p class="big mono">{{ s.commitment!.slice(0, 8) }} {{ s.commitment!.slice(8, 16) }}</p>
      <p class="muted mono">Commitment {{ s.commitment }}<br />Start list {{ s.start_list_hash }}<br />Rule set {{ s.rule_set_hash }}</p>
      <p :class="['notice', isOpen ? 'warn' : 'bad']">
        <template v-if="isOpen">Window open: {{ remaining }} left ({{ WINDOW_MINUTES }} minutes from {{ time(s.window_opened_at) }}).</template>
        <template v-else>The window closed at {{ closesAt?.toLocaleTimeString() }}. Reopen it: a new commitment is made and the old one stays in the file.</template>
      </p>
      <p v-if="!isOpen"><button @click="doReopen">Reopen with a new commitment</button></p>

      <template v-if="isOpen && !s.dice">
        <h3>Roll {{ DICE_DIGITS }} ten-sided dice in public</h3>
        <div class="grid">
          <label>Digits, first entry <input v-model="dice1" inputmode="numeric" autocomplete="off" class="mono" /></label>
          <label>Digits, second entry (another person) <input v-model="dice2" inputmode="numeric" autocomplete="off" class="mono" /></label>
        </div>
        <p><button @click="doDice">Record the dice</button></p>
      </template>

      <template v-if="isOpen && s.dice">
        <p>Dice: <strong class="mono">{{ s.dice }}</strong></p>
        <label class="check"><input v-model="armed" type="checkbox" /> Everyone is ready. The next click draws the start order, once.</label>
        <p><button class="press" :disabled="!armed" @click="doPress">Draw the start order</button></p>
      </template>
    </section>

    <!-- 3. Protocol and file -->
    <section v-if="s.phase === 'drawn' || s.phase === 'exported'" class="protocol">
      <div v-if="!exported" class="card no-print">
        <h2>3. Official time of the press</h2>
        <p>Laptop clock at the press: <strong>{{ time(s.laptop_draw_time) }}</strong>. Type the time on the official clock.</p>
        <div class="grid">
          <label>Official time (HH:MM:SS) <input v-model="officialTime" placeholder="10:31:05" class="mono" /></label>
          <label v-if="gap !== null && Math.abs(gap) > MAX_GAP_SECONDS">Why {{ Math.abs(gap) }} s apart? <input v-model="gapReason" /></label>
        </div>
        <p class="muted">The time is recorded only. It is never part of the draw.</p>
        <p><button @click="doOfficialTime">Record the time</button></p>
      </div>

      <div v-if="exported" class="card no-print">
        <p><button @click="download">Save the draw file (.fisdraw.json)</button> <button class="secondary" @click="printProtocol">Print the protocol</button></p>
        <p class="muted">Import the file as soon as the connection is back: Import offline draw, in the online app. Do not edit it: the server recomputes everything.</p>
      </div>

      <div class="card">
        <h2>Draw protocol <span v-if="s.mode === 'test'" class="tag">TEST</span></h2>
        <p>{{ s.competition.name }} · Codex {{ s.competition.codex }} · {{ s.competition.place }} · Race date {{ s.competition.date }}</p>
        <table class="kv">
          <tr><th>Rule set</th><td>{{ s.rule_set?.name }}</td></tr>
          <tr><th>Window opened</th><td>{{ time(s.window_opened_at) }}</td></tr>
          <tr><th>Dice</th><td class="mono">{{ s.dice }}</td></tr>
          <tr><th>Press, laptop clock</th><td>{{ time(s.laptop_draw_time) }}</td></tr>
          <tr><th>Press, official clock</th><td>{{ time(s.official_draw_time) }}<span v-if="s.gap_reason"> ({{ s.time_difference_seconds }} s: {{ s.gap_reason }})</span></td></tr>
          <tr><th>Commitment</th><td class="mono small">{{ s.commitment }}</td></tr>
          <tr><th>Secret</th><td class="mono small">{{ s.server_secret }}</td></tr>
          <tr><th>Seed</th><td class="mono small">{{ s.seed }}</td></tr>
          <tr v-if="exported"><th>File hash</th><td class="mono small">{{ exported.export_hash }}</td></tr>
          <tr v-if="s.superseded.length"><th>Reopened</th><td>{{ s.superseded.length }} time(s), window expired</td></tr>
        </table>
        <p class="muted small">Groups: <span v-for="g in s.groups ?? []" :key="g.group">{{ g.group }}: ranks {{ g.from_rank }}–{{ g.to_rank }}{{ g.extended ? ' (extended for a tie)' : '' }}. </span></p>
        <table>
          <thead><tr><th>Start</th><th>FIS code</th><th>Name</th><th>Nation</th><th>Group</th><th>Rank</th></tr></thead>
          <tbody><tr v-for="r in s.results ?? []" :key="r.fis_code">
            <td>{{ r.start_order }}</td><td>{{ r.fis_code }}</td><td>{{ names.get(r.fis_code)?.name }}</td>
            <td>{{ names.get(r.fis_code)?.nation }}</td><td>{{ r.group }}</td><td>{{ r.seeded ? r.rank : '–' }}</td>
          </tr></tbody>
        </table>
        <div class="sign">
          <div v-if="qrSvg" class="qr" v-html="qrSvg"></div>
          <div>TD: {{ s.operator }} ____________________</div>
          <div>Witness: {{ s.witness }} ____________________</div>
        </div>
      </div>

      <div class="card no-print">
        <h3>Start a new draw</h3>
        <p class="muted">This draw stays stored in this browser. Type NEW to start another.</p>
        <p><input v-model="restartWord" class="short" /> <button class="secondary" :disabled="restartWord.trim().toUpperCase() !== 'NEW'" @click="startOver">Start a new draw</button></p>
      </div>
    </section>
  </main>
</template>

<style>
* { box-sizing: border-box; }
body { margin: 0; font: 15px/1.45 system-ui, sans-serif; color: #1c2430; background: #f5f7fa; }
header { display: flex; gap: 1.5rem; align-items: center; padding: .7rem 1.2rem; background: #0b3d91; color: #fff; flex-wrap: wrap; }
header .muted { color: #c9d6ef; margin-left: auto; }
.steps span { margin-right: 1rem; opacity: .6; }
.steps .on { opacity: 1; font-weight: 600; text-decoration: underline; }
main { max-width: 980px; margin: 1.2rem auto; padding: 0 1rem; }
.card { background: #fff; border: 1px solid #dde3ea; border-radius: 6px; padding: 1rem 1.3rem; margin-bottom: 1rem; }
.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: .7rem 1rem; }
label { display: flex; flex-direction: column; font-size: .85rem; color: #4a5565; gap: .2rem; }
label small { color: #6a7584; font-size: .75rem; }
label.check { flex-direction: row; align-items: center; font-size: 1rem; color: inherit; }
input, select, textarea { font: inherit; padding: .4rem .5rem; border: 1px solid #c3ccd7; border-radius: 4px; width: 100%; }
input.short { width: 8rem; }
button { font: inherit; padding: .5rem 1rem; border: 0; border-radius: 4px; background: #0b3d91; color: #fff; cursor: pointer; }
button.secondary { background: #fff; color: #0b3d91; border: 1px solid #0b3d91; }
button.press { font-size: 1.3rem; padding: .9rem 2rem; background: #b3261e; }
button:disabled { opacity: .45; cursor: default; }
table { width: 100%; border-collapse: collapse; margin: .6rem 0; }
th, td { text-align: left; padding: .3rem .4rem; border-bottom: 1px solid #edf0f4; }
table.kv th { width: 13rem; color: #4a5565; font-weight: 500; }
.notice { padding: .6rem .8rem; border-radius: 4px; }
.notice.warn { background: #fff6dd; border: 1px solid #f0d58a; }
.notice.bad { background: #fde8e7; border: 1px solid #f2b8b5; }
.muted { color: #6a7584; }
.small { font-size: .8rem; }
.mono { font-family: ui-monospace, Consolas, monospace; word-break: break-all; }
.big { font-size: 2.4rem; letter-spacing: .15em; margin: .3rem 0; }
.tag { background: #f0d58a; padding: 0 .4rem; border-radius: 3px; font-size: .8rem; }
.sign { display: flex; gap: 2rem; align-items: flex-end; margin-top: 1.5rem; }
.qr svg { width: 130px; height: 130px; }
@media print {
  .no-print { display: none !important; }
  body { background: #fff; }
  main { margin: 0; max-width: none; }
  .card { border: 0; padding: 0; }
}
</style>
