import { sha256 } from '@noble/hashes/sha2'
import { bytesToHex, concatBytes, hexToBytes, utf8ToBytes } from '@noble/hashes/utils'

export const SEED_DOMAIN = 'FIS-DRAW-v2'

/**
 * seed = SHA-256("FIS-DRAW-v2" || start_list_hash || rule_set_hash
 *                || external_randomness || uint64_be(external_round)). No timestamp.
 * The randomness is a public beacon round, or the dice rolled in front of the officials.
 */
export function computeSeed(startListHash: string, ruleSetHash: string, externalRandomness: string, externalRound: number): string {
  const round = new Uint8Array(8)
  new DataView(round.buffer).setBigUint64(0, BigInt(externalRound), false)
  return bytesToHex(sha256(concatBytes(
    utf8ToBytes(SEED_DOMAIN),
    hexToBytes(startListHash),
    hexToBytes(ruleSetHash),
    hexToBytes(externalRandomness),
    round,
  )))
}

/** External randomness of a dice draw: SHA-256 of "DICE:" and the rolls as typed (see dice.ts). */
export function diceRandomness(digits: string): string {
  return bytesToHex(sha256(utf8ToBytes('DICE:' + digits)))
}
