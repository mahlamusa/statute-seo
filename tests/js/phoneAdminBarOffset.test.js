/**
 * Tests that nothing keeps the 46px admin bar offset on phones.
 *
 * At 600px and below WordPress stops fixing the admin bar to the top: it
 * scrolls away with the page. An element that keeps a 46px offset there
 * leaves a strip of page showing above it once the page scrolls. jsdom has
 * no layout, so this reads the styles that set each offset.
 *
 * @since 1.0.0
 */
import { readFileSync } from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')

/**
 * The rules inside the file's `max-width: 600px` media queries.
 *
 * @param {string} file Path from the plugin root.
 *
 * @returns {string} The bodies of those media queries, joined.
 */
function phoneRules(file) {
    const source = readFileSync(path.join(root, file), 'utf8')
    return [...source.matchAll(/@media[^{]*max-width:\s*600px[^{]*\{([\s\S]*?\}\s*)\}/g)].map((match) => match[1]).join('\n')
}

describe('phone admin bar offsets', () => {
    it('lets the SEO drawer cover the screen over the admin bar', () => {
        const rules = phoneRules('assets/js/seo-drawer/drawer.css')

        expect(rules).toMatch(/\.drawer-root\s*\{[^}]*top:\s*0;[^}]*height:\s*100%;[^}]*z-index:\s*var\(--statute-seo-z-drawer-phone\);/)
        expect(readFileSync(path.join(root, 'assets/css/z-index.css'), 'utf8')).toContain('--statute-seo-z-drawer-phone: 100000;')
    })

    it('sticks the app top bar to the top', () => {
        expect(phoneRules('assets/css/design-system.css')).toMatch(/\.topbar\s*\{\s*top:\s*0;\s*\}/)
    })

    it('sticks the Settings unsaved changes banner to the top', () => {
        expect(phoneRules('assets/js/pages/Settings.vue')).toMatch(/\.settings-dirty-banner\s*\{\s*top:\s*0;\s*\}/)
    })
})
