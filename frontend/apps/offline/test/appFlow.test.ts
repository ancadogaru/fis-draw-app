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
  URL.createObjectURL = vi.fn((payload: Blob) => { blob = payload; return 'blob:x' })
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

const button = (wrapper: VueWrapper, text: string) => {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (!found) throw new Error(`No button "${text}" in: ${wrapper.findAll('button').map((candidate) => candidate.text()).join(', ')}`)
  return found
}
const field = (wrapper: VueWrapper, id: string) => wrapper.find(`#${id}`)
const heading = (wrapper: VueWrapper) => wrapper.find('main h1').text()

async function mountApp() {
  const wrapper = mount(App, { attachTo: document.body })
  for (let attempt = 0; attempt < 100 && !wrapper.find('main').exists(); attempt++) await settle() // the autosave is read from IndexedDB
  return wrapper
}

async function settle() {
  await flushPromises()
  await new Promise((resolve) => setTimeout(resolve, 0)) // let the autosave reach IndexedDB
  await flushPromises()
}

async function setUpAndLock(wrapper: VueWrapper) {
  await field(wrapper, 'competition-name').setValue("Men's Slalom")
  await field(wrapper, 'competition-codex').setValue('00/42')
  await field(wrapper, 'start-list-paste').setValue(LIST)
  await button(wrapper, 'Use pasted list').trigger('click')
  await button(wrapper, 'Lock the start list').trigger('click')
}

async function diceAndPress(wrapper: VueWrapper) {
  await field(wrapper, 'dice-first').setValue('31625 41632 54163')
  await field(wrapper, 'dice-second').setValue(DICE)
  expect(button(wrapper, 'START').attributes('disabled')).toBeDefined()
  await button(wrapper, 'Record the dice').trigger('click')
  vi.setSystemTime(LAPTOP_PRESS)
  await button(wrapper, 'START').trigger('click')
}

describe('offline app, the same steps as the online app', () => {
  it('goes from the start list to the saved file and the printed start order', async () => {
    const wrapper = await mountApp()
    expect(heading(wrapper)).toBe('New draw')
    expect(field(wrapper, 'draw-mode').element).toHaveProperty('value', 'test')
    expect(button(wrapper, 'START').attributes('disabled')).toBeDefined()
    expect(button(wrapper, 'Lock the start list').attributes('disabled')).toBeDefined()

    await setUpAndLock(wrapper)
    expect(wrapper.find('fieldset').attributes('disabled')).toBeDefined()
    const fullHash = wrapper.find('p.muted.mono').text().match(/Start list hash \(SHA-256\): ([0-9a-f]{64})/)![1]!
    expect(wrapper.find('p.big.mono').text()).toBe(`${fullHash.slice(0, 8)} ${fullHash.slice(8, 16)}`)

    await diceAndPress(wrapper)
    expect(heading(wrapper)).toBe("Men's Slalom test draw")
    expect(wrapper.text()).toContain('10:31:00')
    expect(wrapper.findAll('tbody tr').length).toBeGreaterThanOrEqual(10)
    expect(wrapper.text()).toContain('Not imported yet.')
    expect(wrapper.find('.qr svg').exists()).toBe(true)

    await button(wrapper, 'Save the draw file (.fisdraw.json)').trigger('click')
    await settle()
    expect(downloads).toHaveLength(1)
    const file = downloads[0]!.content
    expect(downloads[0]!.name).toMatch(/^0042-2027-01-09-[0-9a-f]{8}\.fisdraw\.json$/)
    expect(exportHashMatches(file)).toBe(true)
    expect(file).toMatchObject({ dice: DICE, mode: 'test', laptop_draw_time: LAPTOP_PRESS.toISOString() })
    expect(file).not.toHaveProperty('operator')
    expect(file.start_list_hash).toBe(fullHash)
    expect(wrapper.text()).toContain('Draw file saved.')

    await button(wrapper, 'Print').trigger('click')
    expect(window.print).toHaveBeenCalledOnce()

    expect((await browserSessionRepository().load())!.phase).toBe(Phase.Exported)
    wrapper.unmount()
  })

  it('shows a refusal and stays on the step', async () => {
    const wrapper = await mountApp()
    await field(wrapper, 'start-list-paste').setValue('fis_code,name\n1,A')
    await button(wrapper, 'Use pasted list').trigger('click')
    expect(wrapper.findAll('.notice.bad').map((notice) => notice.text())).toEqual(['Header must include nation.', 'Header must include birth_year.'])

    await setUpAndLock(wrapper)
    expect(wrapper.find('.notice.bad').exists()).toBe(false)
    await field(wrapper, 'dice-first').setValue('123')
    await field(wrapper, 'dice-second').setValue('123')
    await button(wrapper, 'Record the dice').trigger('click')
    expect(wrapper.find('.notice.bad').text()).toBe('Enter exactly 15 rolls, each a number from 1 to 6.')
    expect(button(wrapper, 'START').attributes('disabled')).toBeDefined()
    wrapper.unmount()
  })

  it('saves the file again after the first save, and titles a draw without a name', async () => {
    const wrapper = await mountApp()
    await field(wrapper, 'start-list-paste').setValue(LIST)
    await button(wrapper, 'Use pasted list').trigger('click')
    await button(wrapper, 'Lock the start list').trigger('click')
    await diceAndPress(wrapper)
    expect(heading(wrapper)).toBe('Draw test draw')
    await button(wrapper, 'Save the draw file (.fisdraw.json)').trigger('click')
    await settle()
    await button(wrapper, 'Save it again').trigger('click')
    await settle()
    expect(downloads).toHaveLength(2)
    expect(downloads[1]!.name).toMatch(/^draw-2027-01-09-/)
    expect(exportHashMatches(downloads[1]!.content)).toBe(true)
    // The second file logs both saves, so it is not the same file as the first.
    expect(downloads[1]!.content.export_hash).not.toBe(downloads[0]!.content.export_hash)
    wrapper.unmount()
  })

  it('marks an official draw only when chosen', async () => {
    const wrapper = await mountApp()
    await field(wrapper, 'draw-mode').setValue('official')
    await setUpAndLock(wrapper)
    await diceAndPress(wrapper)
    expect(heading(wrapper)).toBe("Men's Slalom")
    wrapper.unmount()
  })

  it('resumes after a reload where it stopped, the file ready to save', async () => {
    const first = await mountApp()
    await setUpAndLock(first)
    await diceAndPress(first)
    await settle()
    first.unmount()

    const wrapper = await mountApp()
    expect(wrapper.text()).toContain('Save the draw file')
    expect(wrapper.find('.qr svg').exists()).toBe(true)
    wrapper.unmount()
  })

  it('New draw in the header starts an empty draw and keeps the last one', async () => {
    const wrapper = await mountApp()
    await setUpAndLock(wrapper)
    await diceAndPress(wrapper)
    await button(wrapper, 'New draw').trigger('click')
    for (let attempt = 0; attempt < 100 && heading(wrapper) !== 'New draw'; attempt++) await settle() // archived in IndexedDB first
    expect(heading(wrapper)).toBe('New draw')
    expect(wrapper.text()).toContain('Start list (0 athletes)')
    wrapper.unmount()
  })

  it('warns about a possible duplicate person while setting up', async () => {
    const wrapper = await mountApp()
    await field(wrapper, 'start-list-paste').setValue('fis_code;name;nation;birth_year\n1;Same Name;AUT;2000\n2;same  name;aut;2000')
    await button(wrapper, 'Use pasted list').trigger('click')
    expect(wrapper.find('.notice.warn').text()).toContain('FIS codes 1, 2 have the same name')
    wrapper.unmount()
  })
})
