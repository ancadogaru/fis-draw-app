import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import DrawEvidence from '../src/components/draw/DrawEvidence.vue'
import { BEACONS, beaconOf } from '../src/domain/beacons'
import { QUICKNET } from '../src/domain/drand'
import { sampleDraw } from './support/fixtures'

describe('beaconOf', () => {
  const drandRound = { source: 'drand', chain: QUICKNET.chain, round: 1, randomness: 'r', proof: 's' }

  it('finds the beacon a draw names', () => {
    expect(beaconOf(drandRound)).toBe(BEACONS.drand)
  })

  it('is null for dice, an unknown source or no evidence', () => {
    expect(beaconOf({ ...drandRound, source: 'dice' })).toBeNull()
    expect(beaconOf({ ...drandRound, source: 'another-beacon' })).toBeNull()
    expect(beaconOf(undefined)).toBeNull()
  })

  it('checks a drand round against its proof', () => {
    const draw = sampleDraw()
    expect(BEACONS.drand!.proofMatches(draw.evidence.external)).toBe(true)
    expect(BEACONS.drand!.proofMatches({ ...draw.evidence.external, randomness: '0'.repeat(64) })).toBe(false)
  })
})

describe('DrawEvidence with a beacon this app does not know', () => {
  it('names the source and shows no round link', () => {
    const draw = sampleDraw()
    draw.evidence.external = { ...draw.evidence.external, source: 'another-beacon' }
    const wrapper = mount(DrawEvidence, { props: { draw } })
    expect(wrapper.text()).toContain('another-beacon random value')
    expect(wrapper.text()).not.toContain('drand')
    expect(wrapper.find('a').exists()).toBe(false)
  })
})
