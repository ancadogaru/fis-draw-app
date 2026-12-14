import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'

// Served by nginx at /app/; the API is on the same origin. In dev, Vite proxies
// API calls to the local stack (docker compose up) on port 8080.
const api = ['/auth', '/draws', '/athletes', '/rule-sets', '/seeding-types', '/signing-key', '/operations', '/audit-events', '/health']

export default defineConfig({
  base: '/app/',
  plugins: [vue()],
  server: { proxy: Object.fromEntries(api.map((prefix) => [prefix, 'http://localhost:8080'])) },
  test: {
    environment: 'jsdom',
    // pnpm coverage: what the tests exercise. main.ts only mounts the app; type files hold no code.
    coverage: { provider: 'v8', include: ['src/**'], exclude: ['src/main.ts', 'src/types/**'], reporter: ['text', 'html'] },
  },
})
