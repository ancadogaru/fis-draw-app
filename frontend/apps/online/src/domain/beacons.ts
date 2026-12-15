import type { DrawEvidence } from '../types/draw'
import { drandBeacon } from './drand'

export type ExternalRandomness = DrawEvidence['external']

export interface BeaconRoundInfo { round: number; publishedAt: string | null; url: string }

/**
 * What the screens need to know about one public randomness beacon. The draw records which
 * beacon made it (evidence.external.source), so old draws keep showing and verifying with
 * their own beacon after a switch. A new beacon adds one entry to BEACONS, nothing else.
 */
export interface RandomnessBeaconInfo {
  /** Its name as shown on the draw page, e.g. "drand". */
  label: string
  /** One sentence for the draw page: where the value comes from and how anyone can check it. */
  randomnessNote: string
  /** The round the draw used, when it was published and where to check it; null if unknown. */
  roundInfo(external: ExternalRandomness): BeaconRoundInfo | null
  /** Checks the round's value against its own proof, without the network. */
  proofMatches(external: ExternalRandomness): boolean
  /** How proofMatches is described in the verification list. */
  proofLabel: string
}

export const BEACONS: Readonly<Record<string, RandomnessBeaconInfo>> = {
  [drandBeacon.label]: drandBeacon,
}

/** The beacon that produced this randomness, or null for dice, manual draws and unknown sources. */
export function beaconOf(external: ExternalRandomness | undefined): RandomnessBeaconInfo | null {
  return external ? BEACONS[external.source] ?? null : null
}
