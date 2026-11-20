/**
 * Vite build of the Licensio Knowledge Base extension script.
 *
 * Licensio Knowledge Base loads extension scripts as classic scripts that run
 * straight away, before its app modules render, so this entry is built on its
 * own as one IIFE: no ES imports, and no top-level names leak into the global
 * scope. It runs after the main build and writes into the same directory,
 * without emptying it or replacing its manifest.
 *
 * @since 1.0.0
 */
import { defineConfig } from 'vite'
import path from 'path'

export default defineConfig({
  base: './',
  resolve: {
    alias: {
      '@': path.resolve(__dirname, './assets'),
      // Use the global wp.i18n so WordPress script translations reach the script.
      '@wordpress/i18n': path.resolve(__dirname, './assets/js/lib/wpI18n.js'),
    },
  },
  build: {
    outDir: 'assets/dist',
    sourcemap: true,
    emptyOutDir: false,
    manifest: false,
    copyPublicDir: false,
    rollupOptions: {
      input: {
        'licensio-kb': path.resolve(__dirname, 'assets/js/integrations/licensio-kb.js'),
      },
      output: {
        format: 'iife',
        entryFileNames: 'js/[name].min.js',
      },
    },
  },
})
