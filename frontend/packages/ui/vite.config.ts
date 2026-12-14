import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'

export default defineConfig({
  plugins: [vue()],
  test: {
    environment: 'jsdom',
    coverage: { provider: 'v8', include: ['src/**'], exclude: ['src/types.ts'], reporter: ['text', 'html'] },
  },
})
