/**
 * Tests for the Licensio Knowledge Base drawer bridge and extension registration.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { SCREEN_TYPES, openSeoDrawer, refreshOnSave } from '@/js/integrations/drawerBridge'
import { SCREENS, registerExtensions } from '@/js/integrations/licensioKbExtensions'
import { COLUMN_KEYS } from '@/js/integrations/articleColumns'
import { BULK_ACTIONS } from '@/js/integrations/articleBulkActions'

/**
 * Dispatch a drawer save on a target.
 *
 * @param {EventTarget} target Event target.
 * @param {Object} detail Event detail.
 * @returns {void}
 */
function saved(target, detail) {
    target.dispatchEvent(new CustomEvent('statute-seo:saved', { detail }))
}

describe('openSeoDrawer', () => {
    it('dispatches statute-seo:open with the id and type', () => {
        const target = new EventTarget()
        const seen = []
        target.addEventListener('statute-seo:open', (event) => seen.push(event.detail))

        openSeoDrawer(12, 'post', target)
        openSeoDrawer(4, 'term', target)

        expect(seen).toEqual([{ id: 12, type: 'post' }, { id: 4, type: 'term' }])
    })
})

describe('refreshOnSave', () => {
    it('refreshes the saved article row', () => {
        const target = new EventTarget()
        const ctx = { screen: 'articles', refresh: vi.fn() }
        refreshOnSave(ctx, target)

        saved(target, { id: 12, type: 'post', score: 80 })

        expect(ctx.refresh).toHaveBeenCalledTimes(1)
        expect(ctx.refresh).toHaveBeenCalledWith([12])
    })

    it('refreshes the saved term row on the categories and tags screens', () => {
        for (const screen of ['categories', 'tags']) {
            const target = new EventTarget()
            const ctx = { screen, refresh: vi.fn() }
            refreshOnSave(ctx, target)

            saved(target, { id: '7', type: 'term' })

            expect(ctx.refresh).toHaveBeenCalledWith([7])
        }
    })

    it('ignores saves of another object type or without an id', () => {
        const target = new EventTarget()
        const ctx = { screen: 'articles', refresh: vi.fn() }
        refreshOnSave(ctx, target)

        saved(target, { id: 12, type: 'term' })
        saved(target, { type: 'post' })
        saved(target, { id: 0, type: 'post' })
        target.dispatchEvent(new CustomEvent('statute-seo:saved'))

        expect(ctx.refresh).not.toHaveBeenCalled()
    })

    it('refreshes saves of any type on a screen it does not know', () => {
        const target = new EventTarget()
        const ctx = { screen: 'other', refresh: vi.fn() }
        refreshOnSave(ctx, target)

        saved(target, { id: 3, type: 'term' })

        expect(ctx.refresh).toHaveBeenCalledWith([3])
    })

    it('stops listening when the returned function is called', () => {
        const target = new EventTarget()
        const ctx = { screen: 'articles', refresh: vi.fn() }
        const stop = refreshOnSave(ctx, target)

        stop()
        saved(target, { id: 12, type: 'post' })

        expect(ctx.refresh).not.toHaveBeenCalled()
    })
})

describe('registerExtensions', () => {
    it('registers the SEO columns and bulk actions on the articles screen and empty definitions elsewhere', () => {
        const registry = { register: vi.fn() }

        expect(registerExtensions(registry)).toBe(true)

        expect(SCREENS).toEqual(['articles', 'categories', 'tags'])
        expect(registry.register.mock.calls.map(([screen]) => screen)).toEqual(SCREENS)

        const [, articles] = registry.register.mock.calls[0]
        expect(Object.keys(articles.columns)).toEqual(Object.values(COLUMN_KEYS))
        for (const handler of Object.values(articles.columns)) {
            expect(typeof handler.render).toBe('function')
        }
        expect(Object.keys(articles.bulkActions)).toEqual(Object.keys(BULK_ACTIONS))
        for (const handler of Object.values(articles.bulkActions)) {
            expect(typeof handler.run).toBe('function')
        }
        expect(articles.rowActions).toEqual({})

        for (const [, definition] of registry.register.mock.calls.slice(1)) {
            expect(definition).toEqual({ columns: {}, bulkActions: {}, rowActions: {} })
        }
    })

    it('does nothing when KB has no extension registry', () => {
        expect(registerExtensions(undefined)).toBe(false)
        expect(registerExtensions({})).toBe(false)
    })

    it('maps articles to posts and the term screens to terms', () => {
        expect(SCREEN_TYPES).toEqual({ articles: 'post', categories: 'term', tags: 'term' })
    })
})
