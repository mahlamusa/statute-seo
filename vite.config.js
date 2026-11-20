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
      // Use the global wp.i18n so WordPress script translations reach the apps.
      '@wordpress/i18n': path.resolve(__dirname, './assets/js/lib/wpI18n.js'),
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
    // Source maps ship with the bundles so every minified file maps back to
    // the readable sources under assets/js and assets/css.
    sourcemap: true,
    emptyOutDir: true,
    manifest: 'manifest.json',
    rollupOptions: {
      input: {
        'design-system': path.resolve(__dirname, 'assets/css/design-system.css'),
        dashboard: path.resolve(__dirname, 'assets/js/entries/dashboard.js'),
        'site-auditor': path.resolve(__dirname, 'assets/js/entries/site-auditor.js'),
        'status-tools': path.resolve(__dirname, 'assets/js/entries/status-tools.js'),
        modules: path.resolve(__dirname, 'assets/js/entries/modules.js'),
        ai: path.resolve(__dirname, 'assets/js/entries/ai.js'),
        settings: path.resolve(__dirname, 'assets/js/entries/settings.js'),
        onboarding: path.resolve(__dirname, 'assets/js/entries/onboarding.js'),
        'search-console': path.resolve(__dirname, 'assets/js/entries/search-console.js'),
        redirections: path.resolve(__dirname, 'assets/js/entries/redirections.js'),
        'list-table-scores': path.resolve(__dirname, 'assets/js/entries/list-table-scores.js'),
        'media-alt-text': path.resolve(__dirname, 'assets/js/entries/media-alt-text.js'),
        'statute-seo-drawer': path.resolve(__dirname, 'assets/js/seo-drawer/main.js'),
        'licensio-kb': path.resolve(__dirname, 'assets/js/integrations/licensio-kb.js'),
        'writing-block-editor': path.resolve(__dirname, 'assets/js/entries/writing-block-editor.js'),
        'writing-classic': path.resolve(__dirname, 'assets/js/entries/writing-classic.js'),
        'writing-elementor': path.resolve(__dirname, 'assets/js/entries/writing-elementor.js'),
        // Loaded by TinyMCE as a plain script: it must stay free of imports.
        'writing-tinymce': path.resolve(__dirname, 'assets/js/writing/classic/tinymcePlugin.js'),
        'writing-product': path.resolve(__dirname, 'assets/js/entries/writing-product.js'),
      },
      output: {
        entryFileNames: 'js/[name].min.js',
        // Shared chunks load through ES imports that WordPress cannot version,
        // so their names carry a content hash to bust the browser cache.
        chunkFileNames: 'js/[name]-[hash].min.js',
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
