/// <reference types="vitest/config" />
import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

// The SPA talks to the API same-origin: /api and /sanctum are proxied to Laravel.
// changeOrigin is false so Laravel sees the browser's Host (e.g.
// hjs-global-bridge.localhost:5173) and resolves the agency from it.
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  const apiTarget = env.VITE_API_PROXY_TARGET || 'http://127.0.0.1:8000'

  return {
    plugins: [react(), tailwindcss()],
    server: {
      port: 5173,
      allowedHosts: ['.localhost'],
      proxy: {
        '/api': { target: apiTarget, changeOrigin: false },
        '/sanctum': { target: apiTarget, changeOrigin: false },
        '/storage': { target: apiTarget, changeOrigin: false },
      },
    },
    build: {
      sourcemap: false,
      rollupOptions: {
        output: {
          manualChunks(id: string) {
            if (id.includes('node_modules')) {
              if (id.includes('react-router') || id.includes('react-dom') || id.includes('/react/')) return 'react'
              if (id.includes('@tanstack') || id.includes('axios')) return 'data'
              if (id.includes('zod') || id.includes('react-hook-form') || id.includes('@hookform')) return 'forms'
            }
          },
        },
      },
    },
    test: {
      environment: 'jsdom',
      globals: true,
      setupFiles: ['./src/test/setup.ts'],
      include: ['src/**/*.test.{ts,tsx}'], // e2e/ holds the browser tests (Playwright)
      css: false,
    },
  }
})
