/**
 * Tests for the Content AI history client and its display helpers.
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { getRun, historyFilters, historyQuery, kindLabel, listHistory, outputText, statusLabel, toolLabel } from '@/js/writing/historyApi'

let calls

beforeEach(() => {
    calls = []
    globalThis.window = { statuteSeoConfig: { cloud: {}, restUrl: 'https://site.test/wp-json/statute-seo/v1/', nonce: 'nonce-1' } }
    globalThis.fetch = vi.fn(async (url, init) => {
        calls.push({ url, init })
        return { ok: true, status: 200, json: async () => ({ items: [], total: 0 }) }
    })
})

afterEach(() => {
    delete globalThis.window
    delete globalThis.fetch
})

describe('history REST client', () => {
    it('lists a page with only the filters that are set', async () => {
        await listHistory({ user_id: 0, post_id: 12, kind: '', tool: 'freeform', from: '2026-11-01', to: null, search: '  boots ' }, 2)

        const url = new URL(calls[0].url)
        expect(url.pathname).toBe('/wp-json/statute-seo/v1/write/history')
        expect(Object.fromEntries(url.searchParams)).toEqual({ page: '2', post_id: '12', tool: 'freeform', from: '2026-11-01', search: 'boots' })
        expect(calls[0].init.headers['X-WP-Nonce']).toBe('nonce-1')
    })

    it('reads one run and the filter options', async () => {
        await getRun(7)
        await historyFilters()

        expect(calls.map((c) => c.url)).toEqual([
            'https://site.test/wp-json/statute-seo/v1/write/history/7',
            'https://site.test/wp-json/statute-seo/v1/write/history/filters',
        ])
    })
})

describe('history helpers', () => {
    it('builds the query from page 1 and ignores unknown filters', () => {
        expect(historyQuery({ bogus: 'x', search: '   ' }, 0)).toEqual({ page: 1 })
        expect(historyQuery(null)).toEqual({ page: 1 })
    })

    it('names kinds, statuses and tools', () => {
        expect(kindLabel('command')).toBe('Inline command')
        expect(kindLabel('other')).toBe('other')
        expect(statusLabel('stopped')).toBe('Stopped')
        expect(toolLabel('product_description')).toBe('Product description')
        expect(toolLabel('')).toBe('')
        expect(toolLabel('article-faq')).toBe('Article FAQ')
        expect(toolLabel('article-seo')).toBe('Article SEO')
        expect(toolLabel('faq_answers')).toBe('FAQ answers')
        expect(toolLabel('youtube_script')).toBe('YouTube script')
        expect(toolLabel('aida')).toBe('AIDA')
        expect(toolLabel('constructor')).toBe('Constructor')
    })

    it('turns output HTML into text with paragraphs kept apart', () => {
        expect(outputText('<h2>Title</h2><p>One<br>two</p><ul><li>A</li><li>B</li></ul>')).toBe('Title\n\nOne\ntwo\n\nA\n\nB')
        expect(outputText('')).toBe('')
    })
})
