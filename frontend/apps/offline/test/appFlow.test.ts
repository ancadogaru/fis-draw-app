import 'fake-indexeddb/auto'
import { exportHashMatches, type OfflineExport } from '@fis-draw/draw-core'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import App from '../src/App.vue'
import { Phase } from '../src/domain/enums'
import { browserSessionRepository } from '../src/storage/sessionRepository'
import { DICE, LIST } from './support/flow'

const LAPTOP_PRESS = new Date(2027, 0, 9, 10, 31, 0)

/** What the browser's download received. */
let downloads: { name: string; content: OfflineExport }[]

beforeEach(async () => {
  // Only Date is faked, from before the app mounts, so the laptop clock at the press is known.
  vi.useFakeTimers({ toFake: ['Date'] })
  vi.setSystemTime(new Date(2027, 0, 9, 10, 0, 0))
  await browserSessionRepository().archive({ seed: 'reset' } as never) // clears the current session in the fake IndexedDB
  downloads = []
  let blob: Blob | null = null
  // jsdom has no object URLs: record the blob the download is made from.
  URL.createObjectURL = vi.fn((b: Blob) => { blob = b; return 'blob:x' })
  URL.revokeObjectURL = vi.fn()
  vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
    const name = this.download
    const reader = new FileReader()
    reader.onload = () => downloads.push({ name, content: JSON.parse(reader.result as string) })
    reader.readAsText(blob!)
  })
  vi.spyOn(window, 'print').mockImplementation(() => undefined)
})
afterEach(() => {
  vi.restoreAllMocks()
  vi.useRealTimers()
})

const button = (w: VueWrapper, text: string) => {
  const b = w.findAll('button').find((x) => x.text() === text)
  if (!b) throw new Error(`No button "${text}" in: ${w.findAll('button').map((x) => x.text()).join(', ')}`)
  return b
}
const input = (w: VueWrapper, label: string) => {
  const l = w.findAll('label').find((x) => x.text().startsWith(label))
  if (!l) throw new Error(`No field "${label}"`)
  return l.find('input, select')
}
const activeStep = (w: VueWrapper) => w.find('header .steps .on').text()

async function mountApp() {
  const w = mount(App, { attachTo: document.body })
  for (let i = 0; i < 100 && !w.find('main').exists(); i++) await settle() // the autosave is read from IndexedDB
  return w
}

async function settle() {
  await flushPromises()
  await new Promise((r) => setTimeout(r, 0)) // let the autosave reach IndexedDB
  await flushPromises()
}

async function setUpAndLock(w: VueWrapper) {
  await input(w, 'Competition name').setValue("Men's Slalom")
  await input(w, 'FIS codex').setValue('00/42')
  await input(w, 'Technical Delegate').setValue('Tina Delegate')
  await input(w, 'Witness').setValue('Wim Witness')
  await w.find('textarea').setValue(LIST)
  await button(w, 'Use pasted list').trigger('click')
  await button(w, 'Lock the start list').trigger('click')
}

async function diceAndPress(w: VueWrapper) {
  const [first, second] = w.findAll('input.mono')
  await first!.setValue('31625 41632 54163')
  await second!.setValue(DICE)
  await button(w, 'Record the dice').trigger('click')
  vi.setSystemTime(LAPTOP_PRESS)
  const draw = () => button(w, 'Step 2. Draw the start order')
  expect(draw().attributes('disabled')).toBeDefined()
  expect(w.text()).toContain('The button unlocks when the box in step 1 is ticked.')
  await w.find('input[type=checkbox]').setValue(true)
  expect(w.text()).toContain('It can only be done once.')
  await draw().trigger('click')
}

describe('offline app, the whole ceremony', () => {
  it('goes from the start list to the saved file and the printed protocol', async () => {
    const w = await mountApp()
    expect(activeStep(w)).toBe('1 Start list')
    expect(button(w, 'Lock the start list').attributes('disabled')).toBeDefined()

    await setUpAndLock(w)
    expect(activeStep(w)).toBe('2 Dice and press')
    const fullHash = w.find('p.muted.mono').text().match(/Start list hash \(SHA-256\): ([0-9a-f]{64})/)![1]!
    expect(w.find('p.big.mono').text()).toBe(`${fullHash.slice(0, 8)} ${fullHash.slice(8, 16)}`)

    await diceAndPress(w)
    expect(activeStep(w)).toBe('3 Protocol and file')
    expect(w.find('.press-clock .label').text()).toBe('Button pressed at (laptop clock)')
    expect(w.find('.press-clock .time').text()).toBe('10:31:00.000')
    expect(w.findAll('.protocol tbody tr')).toHaveLength(10)
    expect(w.text()).toContain("Men's Slalom · Codex 00/42")
    expect(w.text()).toContain('Example: brief groups 1-7, 8-15, rest (FIS points)')
    expect(w.text()).not.toContain('Save the draw file')
    expect(w.find('.qr svg').exists()).toBe(false)

    await input(w, 'Official time').setValue('10:31:05')
    await button(w, 'Record the time').trigger('click')
    expect(w.text()).not.toContain('3. Official time of the press')
    expect(w.find('.press-clock').exists()).toBe(false)
    expect(w.find('.qr svg').exists()).toBe(true)
    expect(w.text()).toContain('File hash')

    await button(w, 'Save the draw file (.fisdraw.json)').trigger('click')
    await settle()
    expect(downloads).toHaveLength(1)
    const file = downloads[0]!.content
    expect(downloads[0]!.name).toMatch(/^0042-2027-01-09-[0-9a-f]{8}\.fisdraw\.json$/)
    expect(exportHashMatches(file)).toBe(true)
    expect(file).toMatchObject({ dice: DICE, operator: 'Tina Delegate', witness: 'Wim Witness', time_difference_seconds: 5, gap_warning: false })
    expect(file.start_list_hash).toBe(fullHash)
    // After saving, the protocol shows the hash of the file as it is now, with the save in its log.
    expect(w.text()).not.toContain(file.export_hash)

    await button(w, 'Print the protocol').trigger('click')
    expect(window.print).toHaveBeenCalledOnce()

    expect((await browserSessionRepository().load())!.phase).toBe(Phase.Exported)
    w.unmount()
  })

  it('shows a refusal at each step and stays on it', async () => {
    const w = await mountApp()
    await w.find('textarea').setValue('fis_code,name\n1,A')
    await button(w, 'Use pasted list').trigger('click')
    expect(w.find('main > .notice.bad').text()).toBe('Header must include nation. Header must include birth_year.')

    await setUpAndLock(w)
    expect(w.find('main > .notice.bad').exists()).toBe(false)
    const [first, second] = w.findAll('input.mono')
    await first!.setValue('123')
    await second!.setValue('123')
    await button(w, 'Record the dice').trigger('click')
    expect(w.find('main > .notice.bad').text()).toBe('Enter exactly 15 rolls, each a number from 1 to 6.')
    expect(activeStep(w)).toBe('2 Dice and press')

    await diceAndPress(w)
    await input(w, 'Official time').setValue('25:00')
    await button(w, 'Record the time').trigger('click')
    expect(w.find('main > .notice.bad').text()).toBe('Type the official time as HH:MM:SS.')
    w.unmount()
  })

  it('asks why the official clock is far from the laptop clock, and prints the reason', async () => {
    const w = await mountApp()
    await setUpAndLock(w)
    await diceAndPress(w)
    expect(w.text()).not.toContain('apart?')
    await input(w, 'Official time').setValue('10:33:00')
    expect(w.text()).toContain('Why 120 s apart?')
    await button(w, 'Record the time').trigger('click')
    expect(w.find('main > .notice.bad').text()).toMatch(/120 s from the laptop clock/)
    await input(w, 'Why 120 s apart?').setValue('Laptop clock was not synced')
    await button(w, 'Record the time').trigger('click')
    expect(w.find('main > .notice.bad').exists()).toBe(false)
    expect(w.text()).toContain('(120 s: Laptop clock was not synced)')
    w.unmount()
  })

  it('marks a test draw on the protocol', async () => {
    const w = await mountApp()
    await input(w, 'Draw type').setValue('test')
    await setUpAndLock(w)
    await diceAndPress(w)
    expect(w.findAll('.protocol h2').map((h) => h.text())).toContain('Draw protocol TEST')
    w.unmount()
  })

  it('resumes after a reload where it stopped, the file ready to save', async () => {
    const first = await mountApp()
    await setUpAndLock(first)
    await diceAndPress(first)
    await input(first, 'Official time').setValue('10:31:05')
    await button(first, 'Record the time').trigger('click')
    await settle()
    first.unmount()

    const w = await mountApp()
    expect(activeStep(w)).toBe('3 Protocol and file')
    expect(w.text()).toContain('Save the draw file')
    expect(w.find('.qr svg').exists()).toBe(true)
    w.unmount()
  })

  it('starts a new draw only after NEW is typed', async () => {
    const w = await mountApp()
    await setUpAndLock(w)
    await diceAndPress(w)
    const restart = () => w.findAll('button').filter((b) => b.text() === 'Start a new draw').at(-1)!
    const word = w.find('input.short')
    await word.setValue('no')
    expect(restart().attributes('disabled')).toBeDefined()
    await word.setValue(' new ')
    expect(restart().attributes('disabled')).toBeUndefined()
    await restart().trigger('click')
    for (let i = 0; i < 100 && activeStep(w) !== '1 Start list'; i++) await settle() // archived in IndexedDB first
    expect(activeStep(w)).toBe('1 Start list')
    expect(w.text()).toContain('Start list (0 athletes)')
    w.unmount()
  })

  it('warns about a possible duplicate person while setting up', async () => {
    const w = await mountApp()
    await w.find('textarea').setValue('fis_code;name;nation;birth_year\n1;Same Name;AUT;2000\n2;same  name;aut;2000')
    await button(w, 'Use pasted list').trigger('click')
    expect(w.find('.notice.warn').text()).toContain('FIS codes 1, 2 have the same name')
    expect(w.findAll('tbody tr').map((r) => r.findAll('td').at(-1)!.text())).toEqual(['–', '–'])
    w.unmount()
  })
})
