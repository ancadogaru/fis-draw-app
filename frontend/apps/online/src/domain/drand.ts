import { sha256Hex } from '@fis-draw/draw-core'
import { hexToBytes } from '@noble/hashes/utils'
import type { BeaconRoundInfo, ExternalRandomness, RandomnessBeaconInfo } from './beacons'
import { RandomnessSource } from './enums'

/** drand quicknet: round 1 at the genesis time, then one round every 3 seconds. */
export const QUICKNET = {
  chain: '52db9ba70e0cc0f6eaf7803dd07447a1f5477735fd3f661792ba94600c84e971',
  genesisSeconds: 1692803367,
  periodSeconds: 3,
} as const

const DRAND_API = 'https://api.drand.sh'
const MS_PER_SECOND = 1000

/** The drand round a draw used, when it was published, and where anyone can check it. */
export function drandRoundInfo(external: ExternalRandomness | undefined): BeaconRoundInfo | null {
  if (!external || external.source !== RandomnessSource.Drand || external.round === null || external.chain === null) return null
  const known = external.chain === QUICKNET.chain
  return {
    round: external.round,
    publishedAt: known
      ? new Date((QUICKNET.genesisSeconds + (external.round - 1) * QUICKNET.periodSeconds) * MS_PER_SECOND).toISOString()
      : null,
    url: `${DRAND_API}/${external.chain}/public/${external.round}`,
  }
}

/** drand (League of Entropy, https://drand.love): the randomness is SHA-256 of the round's BLS signature, its proof. */
export const drandBeacon: RandomnessBeaconInfo = {
  label: RandomnessSource.Drand,
  randomnessNote: 'The random number drand published for this round: SHA-256 of the round\'s signature, so anyone can check it. It goes into the seed.',
  roundInfo: drandRoundInfo,
  proofMatches: (external) => external.proof !== null && sha256Hex(hexToBytes(external.proof)) === external.randomness,
  proofLabel: 'drand randomness = SHA-256(signature)',
}
