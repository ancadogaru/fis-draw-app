import { draw } from './engine'
import { DrawInputError } from './errors'
import type { ResolvedRuleSet } from './ruleSet'
import { normalizeStartList, type AthleteInput } from './startList'

/** The dry run uses a fixed seed: it only checks that the list can be drawn. */
export const DRY_RUN_SEED = '0'.repeat(64)

/**
 * Why this start list cannot be drawn with these rules (a duplicate FIS code, a tie the
 * rule set refuses...), or '' when it can. A dry run before any randomness is spent.
 */
export function preflight(athletes: readonly AthleteInput[], ruleSet: ResolvedRuleSet | null): string {
  if (!athletes.length || !ruleSet) return ''
  try {
    draw(normalizeStartList(athletes), ruleSet, DRY_RUN_SEED)
    return ''
  } catch (error) {
    if (!(error instanceof DrawInputError)) return String(error)
    const details = Object.values(error.errors).flat()
    return details.length ? `${error.message} ${details.join(' ')}` : error.message
  }
}
