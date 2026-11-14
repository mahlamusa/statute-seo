/**
 * Tests that the Dashboard "All pages" table shows no placeholder controls.
 *
 * The table had disabled Filter and Search buttons and a Trend column that
 * always showed a dash, since there is no per-post score history. They were
 * removed instead of shipping controls that do nothing.
 *
 * @since 1.0.0
 */
import { readFileSync } from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const source = readFileSync(path.join(root, 'assets/js/pages/Dashboard.vue'), 'utf8')
const table = source.slice(source.indexOf("__( 'All pages', 'statute-seo' )"))

describe('Dashboard All pages table', () => {
    it('has no disabled Filter or Search buttons', () => {
        expect(table).not.toContain("__( 'Filter', 'statute-seo' )")
        expect(table).not.toContain("__( 'Search', 'statute-seo' )")
        expect(table).not.toMatch(/<button[^>]*\sdisabled>/)
    })

    it('has no Trend column', () => {
        expect(table).not.toContain("__( 'Trend', 'statute-seo' )")
    })

    it('spans the empty row across the four remaining columns', () => {
        expect(table).toContain('colspan="4"')
        expect((table.match(/<th[\s>]/g) || []).length).toBe(4)
    })
})
