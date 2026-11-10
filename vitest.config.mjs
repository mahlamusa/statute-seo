/**
 * Vitest config for the JavaScript unit tests.
 *
 * Standalone from vite.config.js, which loads the Vue plugin for the build
 * Vite; the tests only cover plain modules and need the same `@` alias.
 *
 * @since 1.0.0
 */
import { defineConfig } from 'vitest/config'
import path from 'path'
import { fileURLToPath } from 'url'

const root = path.dirname(fileURLToPath(import.meta.url))

export default defineConfig({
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
