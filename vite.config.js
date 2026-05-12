import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import path from 'path'

export default defineConfig({
  base: './',
  plugins: [
    vue(),
  ],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, './assets'),
    },
  },
  server: {
    host: '0.0.0.0',
    port: 5173,
    strictPort: true,
    hmr: {
      host: 'localhost',
      port: 5173,
    },
    watch: {
      usePolling: true,
      interval: 100,
    },
  },
  build: {
    outDir: 'assets/dist',
    emptyOutDir: true,
    rollupOptions: {
      input: {
        dashboard: path.resolve(__dirname, 'assets/js/entries/dashboard.js'),
        'site-auditor': path.resolve(__dirname, 'assets/js/entries/site-auditor.js'),
        'status-tools': path.resolve(__dirname, 'assets/js/entries/status-tools.js'),
        'role-manager': path.resolve(__dirname, 'assets/js/entries/role-manager.js'),
        settings: path.resolve(__dirname, 'assets/js/entries/settings.js'),
        onboarding: path.resolve(__dirname, 'assets/js/entries/onboarding.js'),
        'seo-drawer': path.resolve(__dirname, 'assets/js/seo-drawer/main.js'),
      },
      output: {
        entryFileNames: 'js/[name].min.js',
        chunkFileNames: 'js/[name].min.js',
        assetFileNames: (info) => {
          if (info.name && info.name.endsWith('.css')) {
            return 'css/[name].min.css'
          }
          return 'assets/[name]-[hash][extname]'
        },
      },
    },
  },
})
