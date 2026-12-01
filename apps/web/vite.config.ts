import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

export default defineConfig({
  plugins: [react()],
  // Pre-bundle Phaser at dev-server start so the first visit to a game route doesn't trigger a re-optimise.
  optimizeDeps: { include: ['phaser'] },
  server: {
    proxy: {
      // The LMS API runs on its own port (8030) so other Laravel projects on 8000 can't answer its requests.
      // API_PROXY_TARGET lets a second dev server point at another Laravel port.
      '/api': (globalThis as { process?: { env: Record<string, string | undefined> } }).process?.env.API_PROXY_TARGET ?? 'http://127.0.0.1:8030',
    },
  },
})
