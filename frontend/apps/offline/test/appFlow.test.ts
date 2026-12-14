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
const field = (w: VueWrapper, id: string) => w.find(`#${id}`)
const heading = (w: VueWrapper) => w.find('main h1').text()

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
  await field(w, 'competition-name').setValue("Men's Slalom")
  await field(w, 'competition-codex').setValue('00/42')
  await field(w, 'start-list-paste').setValue(LIST)
  await button(w, 'Use pasted list').trigger('click')
  await button(w, 'Lock the start list').trigger('click')
}

async function diceAndPress(w: VueWrapper) {
  await field(w, 'dice-first').setValue('31625 41632 54163')
  await field(w, 'dice-second').setValue(DICE)
  expect(button(w, 'START').attributes('disabled')).toBeDefined()
  await button(w, 'Record the dice').trigger('click')
  vi.setSystemTime(LAPTOP_PRESS)
  await button(w, 'START').trigger('click')
}

describe('offline app, the same steps as the online app', () => {
  it('goes from the start list to the saved file and the printed start order', async () => {
    const w = await mountApp()
    expect(heading(w)).toBe('New draw')
    expect(field(w, 'draw-mode').element).toHaveProperty('value', 'test')
    expect(button(w, 'START').attributes('disabled')).toBeDefined()
    expect(button(w, 'Lock the start list').attributes('disabled')).toBeDefined()

    await setUpAndLock(w)
    expect(w.find('fieldset').attributes('disabled')).toBeDefined()
    const fullHash = w.find('p.muted.mono').text().match(/Start list hash \(SHA-256\): ([0-9a-f]{64})/)![1]!
    expect(w.find('p.big.mono').text()).toBe(`${fullHash.slice(0, 8)} ${fullHash.slice(8, 16)}`)

    await diceAndPress(w)
    expect(heading(w)).toBe("Men's Slalom test draw")
    expect(w.text()).toContain('10:31:00')
    expect(w.findAll('tbody tr').length).toBeGreaterThanOrEqual(10)
    expect(w.text()).toContain('Not imported yet.')
    expect(w.find('.qr svg').exists()).toBe(true)

    await button(w, 'Save the draw file (.fisdraw.json)').trigger('click')
    await settle()
    expect(downloads).toHaveLength(1)
    const file = downloads[0]!.content
    expect(downloads[0]!.name).toMatch(/^0042-2027-01-09-[0-9a-f]{8}\.fisdraw\.json$/)
    expect(exportHashMatches(file)).toBe(true)
    expect(file).toMatchObject({ dice: DICE, mode: 'test', laptop_draw_time: LAPTOP_PRESS.toISOString() })
    expect(file).not.toHaveProperty('operator')
    expect(file.start_list_hash).toBe(fullHash)
    expect(w.text()).toContain('Draw file saved.')

    await button(w, 'Print').trigger('click')
    expect(window.print).toHaveBeenCalledOnce()

    expect((await browserSessionRepository().load())!.phase).toBe(Phase.Exported)
    w.unmount()
  })

  it('shows a refusal and stays on the step', async () => {
    const w = await mountApp()
    await field(w, 'start-list-paste').setValue('fis_code,name\n1,A')
    await button(w, 'Use pasted list').trigger('click')
    expect(w.findAll('.notice.bad').map((n) => n.text())).toEqual(['Header must include nation.', 'Header must include birth_year.'])

    await setUpAndLock(w)
    expect(w.find('.notice.bad').exists()).toBe(false)
    await field(w, 'dice-first').setValue('123')
    await field(w, 'dice-second').setValue('123')
    await button(w, 'Record the dice').trigger('click')
    expect(w.find('.notice.bad').text()).toBe('Enter exactly 15 rolls, each a number from 1 to 6.')
    expect(button(w, 'START').attributes('disabled')).toBeDefined()
    w.unmount()
  })

  it('saves the file again after the first save, and titles a draw without a name', async () => {
    const w = await mountApp()
    await field(w, 'start-list-paste').setValue(LIST)
    await button(w, 'Use pasted list').trigger('click')
    await button(w, 'Lock the start list').trigger('click')
    await diceAndPress(w)
    expect(heading(w)).toBe('Draw test draw')
    await button(w, 'Save the draw file (.fisdraw.json)').trigger('click')
    await settle()
    await button(w, 'Save it again').trigger('click')
    await settle()
    expect(downloads).toHaveLength(2)
    expect(downloads[1]!.name).toMatch(/^draw-2027-01-09-/)
    expect(exportHashMatches(downloads[1]!.content)).toBe(true)
    // The second file logs both saves, so it is not the same file as the first.
    expect(downloads[1]!.content.export_hash).not.toBe(downloads[0]!.content.export_hash)
    w.unmount()
  })

  it('marks an official draw only when chosen', async () => {
    const w = await mountApp()
    await field(w, 'draw-mode').setValue('official')
    await setUpAndLock(w)
    await diceAndPress(w)
    expect(heading(w)).toBe("Men's Slalom")
    w.unmount()
  })

  it('resumes after a reload where it stopped, the file ready to save', async () => {
    const first = await mountApp()
    await setUpAndLock(first)
    await diceAndPress(first)
    await settle()
    first.unmount()

    const w = await mountApp()
    expect(w.text()).toContain('Save the draw file')
    expect(w.find('.qr svg').exists()).toBe(true)
    w.unmount()
  })

  it('New draw in the header starts an empty draw and keeps the last one', async () => {
    const w = await mountApp()
    await setUpAndLock(w)
    await diceAndPress(w)
    await button(w, 'New draw').trigger('click')
    for (let i = 0; i < 100 && heading(w) !== 'New draw'; i++) await settle() // archived in IndexedDB first
    expect(heading(w)).toBe('New draw')
    expect(w.text()).toContain('Start list (0 athletes)')
    w.unmount()
  })

  it('warns about a possible duplicate person while setting up', async () => {
    const w = await mountApp()
    await field(w, 'start-list-paste').setValue('fis_code;name;nation;birth_year\n1;Same Name;AUT;2000\n2;same  name;aut;2000')
    await button(w, 'Use pasted list').trigger('click')
    expect(w.find('.notice.warn').text()).toContain('FIS codes 1, 2 have the same name')
    w.unmount()
  })
})
