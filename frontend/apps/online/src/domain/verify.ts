import {
  canonicalHash, commitment, computeSeed, diceRandomness, draw as runDraw, sha256Hex, startListHash,
} from '@fis-draw/draw-core'
import { hexToBytes } from '@noble/hashes/utils'
import { RandomnessSource, Verification } from './enums'
import type { Draw } from '../types/draw'

export interface Check { label: string; ok: boolean | null; detail?: string }

/**
 * Recomputes the draw in this browser from its published evidence, with the
 * same TypeScript engine the offline app uses. It does not trust the server's
 * own verify answer.
 */
export function verifyInBrowser(d: Draw): Check[] {
  const e = d.evidence
  if (d.verification === Verification.Manual || !e.seed || !e.server_secret || !e.external.randomness) {
    return [{ label: 'Manual draw: no cryptographic evidence to recompute', ok: null }]
  }
  const checks: Check[] = []
  checks.push({ label: 'Start list hash', ok: startListHash(e.start_list) === e.start_list_hash })
  checks.push({ label: 'Rule set hash', ok: canonicalHash(d.rule_set) === e.rule_set_hash })
  if (e.commitment) checks.push({ label: 'Secret matches the commitment published before the draw', ok: commitment(e.server_secret) === e.commitment })
  if (e.external.source === RandomnessSource.Drand && e.external.signature) {
    checks.push({ label: 'drand randomness = SHA-256(signature)', ok: sha256Hex(hexToBytes(e.external.signature)) === e.external.randomness })
  }
  if (e.external.source === RandomnessSource.Dice && typeof d.details?.dice === 'string') {
    checks.push({ label: 'Randomness comes from the dice', ok: diceRandomness(d.details.dice) === e.external.randomness })
  }
  const seed = computeSeed(e.start_list_hash, e.rule_set_hash, e.server_secret, e.external.randomness, e.external.round ?? 0)
  checks.push({ label: 'Seed recomputed', ok: seed === e.seed })
  try {
    const order = runDraw(e.start_list, d.rule_set, seed).results.map((r) => r.fis_code)
    const stored = [...d.athletes].sort((a, b) => a.start_order - b.start_order).map((a) => String(a.fis_code))
    checks.push({ label: 'Start order recomputed', ok: JSON.stringify(order) === JSON.stringify(stored) })
  } catch (err) {
    checks.push({ label: 'Start order recomputed', ok: false, detail: (err as Error).message })
  }
  return checks
}
