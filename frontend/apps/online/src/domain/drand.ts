import type { DrawEvidence } from '../types/draw'
import { RandomnessSource } from './enums'

/** drand quicknet: round 1 at the genesis time, then one round every 3 seconds. */
export const QUICKNET = {
  chain: '52db9ba70e0cc0f6eaf7803dd07447a1f5477735fd3f661792ba94600c84e971',
  genesisSeconds: 1692803367,
  periodSeconds: 3,
} as const

const DRAND_API = 'https://api.drand.sh'
const MS_PER_SECOND = 1000

export interface DrandRoundInfo { round: number; publishedAt: string | null; url: string }

/** The drand round a draw used, when it was published, and where anyone can check it. */
export function drandRoundInfo(external: DrawEvidence['external'] | undefined): DrandRoundInfo | null {
  if (!external || external.source !== RandomnessSource.Drand || external.round === null) return null
  const known = external.chain_hash === QUICKNET.chain
  return {
    round: external.round,
    publishedAt: known
      ? new Date((QUICKNET.genesisSeconds + (external.round - 1) * QUICKNET.periodSeconds) * MS_PER_SECOND).toISOString()
      : null,
    url: `${DRAND_API}/${external.chain_hash}/public/${external.round}`,
  }
}
