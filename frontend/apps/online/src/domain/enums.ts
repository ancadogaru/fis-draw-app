/**
 * Values the API sends as strings, as const objects so the strings stay
 * assignable to and from the API's JSON.
 */
export const Role = { Admin: 'admin', Official: 'official', Viewer: 'viewer' } as const
export type Role = (typeof Role)[keyof typeof Role]

export const DrawMode = { Official: 'official', Test: 'test' } as const
export type DrawMode = (typeof DrawMode)[keyof typeof DrawMode]

export const DrawSource = { Automatic: 'automatic', Offline: 'offline', Manual: 'manual' } as const
export type DrawSource = (typeof DrawSource)[keyof typeof DrawSource]

export const DrawStatus = { Completed: 'completed', Superseded: 'superseded' } as const
export type DrawStatus = (typeof DrawStatus)[keyof typeof DrawStatus]

export const Verification = { Reproducible: 'reproducible', WitnessedDice: 'witnessed_dice', Offline: 'offline', Manual: 'manual' } as const
export type Verification = (typeof Verification)[keyof typeof Verification]

export const VerificationLabel: Record<Verification, string> = {
  [Verification.Reproducible]: 'reproducible (public beacon)',
  [Verification.WitnessedDice]: 'witnessed dice (beacon unavailable)',
  [Verification.Offline]: 'offline backup (dice)',
  [Verification.Manual]: 'manual, not verifiable',
}

export const RandomnessSource = { Drand: 'drand', Dice: 'dice' } as const
export type RandomnessSource = (typeof RandomnessSource)[keyof typeof RandomnessSource]

/** Roles that may make, import and confirm draws. */
export const DRAWING_ROLES: readonly Role[] = [Role.Admin, Role.Official]
