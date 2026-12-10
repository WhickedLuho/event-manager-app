import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import vuetify from 'vite-plugin-vuetify'

export default defineConfig({
  plugins: [vue(), vuetify({ autoImport: true })],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  build: {
    rolldownOptions: {
      output: {
        // Large libraries in their own chunks: smaller files, and they stay cached when app code changes.
        codeSplitting: {
          groups: [
            { name: 'vuetify', test: /node_modules[\\/]vuetify/ },
            { name: 'realtime', test: /node_modules[\\/](pusher-js|laravel-echo)/ },
            { name: 'vendor', test: /node_modules/ },
          ],
        },
      },
    },
  },
  // Vuetify components are auto-imported while files are transformed, so the dependency scan
  // cannot see them; without this list Vite re-bundles and reloads the page on first use of a component.
  optimizeDeps: {
    include: ['vuetify', 'vuetify/components/*', 'vuetify/directives'],
  },
  server: {
    host: '0.0.0.0',
    port: 5173,
    strictPort: true,
    // The browser reaches Vite through nginx, so HMR must use nginx's public port.
    hmr: process.env.VITE_HMR_CLIENT_PORT
      ? { clientPort: Number(process.env.VITE_HMR_CLIENT_PORT) }
      : undefined,
    // File change events from Windows bind mounts do not reach the container, so polling is enabled.
    watch: {
      usePolling: process.env.VITE_USE_POLLING === 'true',
      interval: 300,
    },
  },
})
