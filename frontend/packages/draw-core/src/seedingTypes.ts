/** Mirrors App\Enums\SeedingType. GET /seeding-types lists the server's current set. */
export const SEEDING_TYPES = ['fis_points', 'wc_points', 'wcsl_points', 'rank'] as const
export type SeedingType = (typeof SEEDING_TYPES)[number]

export const INTEGER_TYPES: readonly string[] = ['rank']

/** FIS points and ranks: lower is better; cup points: higher is better. */
export function defaultOrder(type: string): 'asc' | 'desc' {
  return type === 'wc_points' || type === 'wcsl_points' ? 'desc' : 'asc'
}
