/** The app's own pages (under /app/). */
export const RoutePath = {
  Home: '/',
  Login: '/login',
  Draws: '/draws',
  NewDraw: '/draws/new',
  ImportOffline: '/draws/import',
  Operations: '/operations',
  draw: (id: string) => `/draws/${id}`,
} as const

/** Query parameter that brings the user back after signing in. */
export const NEXT_QUERY = 'next'
