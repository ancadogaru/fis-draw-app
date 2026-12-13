import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'

// Served by nginx at /app/; the API is on the same origin. In dev, Vite proxies
// API calls to the local stack (docker compose up) on port 8080.
const api = ['/auth', '/draws', '/ceremonies', '/athletes', '/rule-sets', '/seeding-types', '/signing-key', '/operations', '/audit-events', '/me', '/health']

export default defineConfig({
  base: '/app/',
  plugins: [vue()],
  server: { proxy: Object.fromEntries(api.map((p) => [p, 'http://localhost:8080'])) },
  test: { environment: 'jsdom' },
})
