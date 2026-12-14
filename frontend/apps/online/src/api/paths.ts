/** Every API path the app calls. */
export const ApiPath = {
  AuthToken: '/auth/token',
  AuthLogout: '/auth/logout',
  Draws: '/draws',
  OfflineDraws: '/draws/offline',
  DiceDraws: '/draws/dice',
  draw: (id: string) => `/draws/${id}`,
  acknowledgeDraw: (id: string) => `/draws/${id}/acknowledge`,
  verifyDraw: (id: string) => `/draws/${id}/verify`,
  RuleSets: '/rule-sets',
  Athletes: '/athletes',
  AuditEvents: '/audit-events',
  AuditActors: '/audit-events/actors',
  Operations: '/operations',
} as const
