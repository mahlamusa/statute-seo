/**
 * Vitest config for the JavaScript unit tests.
 *
 * Standalone from vite.config.js so the build only settings stay out of the
 * tests; it shares the Vue plugin, so component tests can import single file
 * components, and the `@` alias.
 *
 * @since 1.0.0
 */
import { defineConfig } from 'vitest/config'
import vue from '@vitejs/plugin-vue'
import path from 'path'
import { fileURLToPath } from 'url'

const root = path.dirname(fileURLToPath(import.meta.url))

export default defineConfig({
    plugins: [vue()],
    resolve: {
        alias: {
            '@': path.resolve(root, './assets'),
        },
    },
    test: {
        environment: 'node',
        include: ['tests/js/**/*.test.js'],
    },
})
