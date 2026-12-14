import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'
import { viteSingleFile } from 'vite-plugin-singlefile'

// One self-contained HTML file: no server, no network (the CSP forbids any connection).
// Copy it to the venue laptop ahead of time; scripts/hash.mjs prints its SHA-256 to compare.
export default defineConfig({
  plugins: [vue(), viteSingleFile()],
  build: { outDir: 'dist', emptyOutDir: true },
  server: { fs: { allow: ['../../..'] } },
  test: {
    environment: 'jsdom',
    // pnpm coverage: what the tests exercise. main.ts only mounts the app; type files hold no code.
    coverage: { provider: 'v8', include: ['src/**'], exclude: ['src/main.ts', 'src/types/**'], reporter: ['text', 'html'] },
  },
})
