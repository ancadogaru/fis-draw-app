import {
  canonicalHash, computeSeed, diceRandomness, draw as runDraw, sha256Hex, startListHash,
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
export function verifyInBrowser(draw: Draw): Check[] {
  const evidence = draw.evidence
  if (draw.verification === Verification.Manual || !evidence.seed || !evidence.external.randomness) {
    return [{ label: 'Manual draw: no cryptographic evidence to recompute', ok: null }]
  }
  const checks: Check[] = []
  checks.push({ label: 'Start list hash', ok: startListHash(evidence.start_list) === evidence.start_list_hash })
  checks.push({ label: 'Rule set hash', ok: canonicalHash(draw.rule_set) === evidence.rule_set_hash })
  if (evidence.external.source === RandomnessSource.Drand && evidence.external.signature) {
    checks.push({ label: 'drand randomness = SHA-256(signature)', ok: sha256Hex(hexToBytes(evidence.external.signature)) === evidence.external.randomness })
  }
  if (evidence.external.source === RandomnessSource.Dice && typeof draw.details?.dice === 'string') {
    checks.push({ label: 'Randomness comes from the dice', ok: diceRandomness(draw.details.dice) === evidence.external.randomness })
  }
  const seed = computeSeed(evidence.start_list_hash, evidence.rule_set_hash, evidence.external.randomness, evidence.external.round ?? 0)
  checks.push({ label: 'Seed recomputed', ok: seed === evidence.seed })
  try {
    const order = runDraw(evidence.start_list, draw.rule_set, seed).results.map((result) => result.fis_code)
    const stored = [...draw.athletes].sort((athlete1, athlete2) => athlete1.start_order - athlete2.start_order).map((athlete) => String(athlete.fis_code))
    checks.push({ label: 'Start order recomputed', ok: JSON.stringify(order) === JSON.stringify(stored) })
  } catch (err) {
    checks.push({ label: 'Start order recomputed', ok: false, detail: (err as Error).message })
  }
  return checks
}
