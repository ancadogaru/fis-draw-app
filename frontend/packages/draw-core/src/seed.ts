import { sha256 } from '@noble/hashes/sha2'
import { bytesToHex, concatBytes, hexToBytes, utf8ToBytes } from '@noble/hashes/utils'

export const SEED_DOMAIN = 'FIS-DRAW-v1'

/**
 * seed = SHA-256("FIS-DRAW-v1" || start_list_hash || rule_set_hash || server_secret
 *                || external_randomness || uint64_be(external_round)). No timestamp.
 */
export function computeSeed(startListHash: string, ruleSetHash: string, serverSecret: string, externalRandomness: string, externalRound: number): string {
  const round = new Uint8Array(8)
  new DataView(round.buffer).setBigUint64(0, BigInt(externalRound), false)
  return bytesToHex(sha256(concatBytes(
    utf8ToBytes(SEED_DOMAIN),
    hexToBytes(startListHash),
    hexToBytes(ruleSetHash),
    hexToBytes(serverSecret),
    hexToBytes(externalRandomness),
    round,
  )))
}

export function commitment(serverSecretHex: string): string {
  return bytesToHex(sha256(hexToBytes(serverSecretHex)))
}

/** External randomness of an offline draw: SHA-256 of "DICE:" and the digits as typed. */
export function diceRandomness(digits: string): string {
  return bytesToHex(sha256(utf8ToBytes('DICE:' + digits)))
}

/** 32 random bytes from the platform's CSPRNG, as hex. */
export function newServerSecret(): string {
  return bytesToHex(crypto.getRandomValues(new Uint8Array(32)))
}
