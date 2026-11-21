/**
 * Tests for the Licensio Knowledge Base drawer bridge, row action and extension registration.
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
import { EDIT_ACTION_KEY, articleRowActions } from '@/js/integrations/articleRowAction'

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

    it('keeps one listener per screen however often it is called', () => {
        const target = new EventTarget()
        const first = { screen: 'articles', refresh: vi.fn() }
        const second = { screen: 'articles', refresh: vi.fn() }
        const stopFirst = refreshOnSave(first, target)
        const stopSecond = refreshOnSave(second, target)

        saved(target, { id: 12, type: 'post' })

        expect(stopSecond).toBe(stopFirst)
        expect(first.refresh).not.toHaveBeenCalled()
        expect(second.refresh).toHaveBeenCalledTimes(1)
    })

    it('listens again after it was stopped', () => {
        const target = new EventTarget()
        const ctx = { screen: 'articles', refresh: vi.fn() }
        refreshOnSave(ctx, target)()
        refreshOnSave(ctx, target)

        saved(target, { id: 12, type: 'post' })

        expect(ctx.refresh).toHaveBeenCalledTimes(1)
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
    it('registers the SEO columns, bulk actions and Edit SEO row action on articles and empty definitions elsewhere', () => {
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
        expect(Object.keys(articles.rowActions)).toEqual([EDIT_ACTION_KEY])
        expect(typeof articles.rowActions[EDIT_ACTION_KEY].run).toBe('function')
        expect(typeof articles.rowActions[EDIT_ACTION_KEY].visible).toBe('function')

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

describe('articleRowActions', () => {
    /**
     * Record the drawer open events on a target.
     *
     * @param {EventTarget} target Event target.
     * @returns {Object[]} The open event details, filled as they arrive.
     */
    function opens(target) {
        const seen = []
        target.addEventListener('statute-seo:open', (event) => seen.push(event.detail))
        return seen
    }

    it('opens the drawer once for the row article', () => {
        const target = new EventTarget()
        const seen = opens(target)
        const ctx = { screen: 'articles', refresh: vi.fn() }

        articleRowActions(target)[EDIT_ACTION_KEY].run({ id: 12, edit_url: 'https://example.test/edit' }, ctx)

        expect(seen).toEqual([{ id: 12, type: 'post' }])
    })

    it('refreshes the saved row once, however many times the action ran', () => {
        const target = new EventTarget()
        const ctx = { screen: 'articles', refresh: vi.fn() }
        const { run } = articleRowActions(target)[EDIT_ACTION_KEY]

        run({ id: 12, edit_url: 'https://example.test/edit' }, ctx)
        run({ id: 13, edit_url: 'https://example.test/edit' }, ctx)
        saved(target, { id: 13, type: 'post' })

        expect(ctx.refresh).toHaveBeenCalledTimes(1)
        expect(ctx.refresh).toHaveBeenCalledWith([13])
    })

    it('shows only on rows the user may edit, as KB fills edit_url', () => {
        const { visible } = articleRowActions(new EventTarget())[EDIT_ACTION_KEY]

        expect(visible({ id: 12, edit_url: 'https://example.test/edit' })).toBe(true)
        expect(visible({ id: 12, edit_url: '' })).toBe(false)
        expect(visible({ id: 12 })).toBe(false)
    })
})
