import { defineConfig } from 'vitest/config'

export default defineConfig({
  test: {
    // pnpm coverage: what the tests exercise.
    coverage: { provider: 'v8', include: ['src/**'], reporter: ['text', 'html'] },
  },
})
