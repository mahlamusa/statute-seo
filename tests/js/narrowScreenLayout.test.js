/**
 * Tests the styles that keep the drawer tabs and the Dashboard AI card usable on phones.
 *
 * At 390px the drawer tab row is wider than the drawer, and the Dashboard
 * AI card's priced button is wider than its card. jsdom has no layout, so
 * this reads the rules that let the tabs scroll and the button wrap.
 *
 * @since 1.0.0
 */
import { readFileSync } from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const read = (file) => readFileSync(path.join(root, file), 'utf8')

describe('narrow screen layout', () => {
    it('lets the drawer tab row scroll sideways and keeps each tab whole', () => {
        const css = read('assets/js/seo-drawer/drawer.css')

        expect(css).toMatch(/\.drawer__tabs\s*\{[^}]*overflow-x:\s*auto;/)
        expect(css).toMatch(/\.drawer__tab\s*\{[^}]*flex-shrink:\s*0;[^}]*white-space:\s*nowrap;/)
    })

    it('wraps the Dashboard AI action and its priced button on phones', () => {
        const source = read('assets/js/pages/dashboard/DashboardAiCard.vue')
        const phone = source.slice(source.indexOf('@media screen and (max-width: 600px)'))

        expect(phone).toMatch(/\.dash-ai__action\s*\{\s*flex-wrap:\s*wrap;/)
        expect(phone).toMatch(/\.dash-ai__action :deep\(\.ai-action\)\s*\{[^}]*flex-wrap:\s*wrap;[^}]*white-space:\s*normal;/)
    })
})
