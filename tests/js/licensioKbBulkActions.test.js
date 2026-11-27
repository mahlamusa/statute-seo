/**
 * Tests for the SEO bulk actions of the Licensio Knowledge Base Articles app.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { BULK_ACTIONS, HOST_BULK_EVENT, articleBulkActions, requestBulk } from '@/js/integrations/articleBulkActions'

/**
 * A stand-in for the drawer app: takes every bulk request and records it.
 *
 * @since 1.0.0
 *
 * @param {EventTarget} target Event target.
 * @param {*} result What the drawer puts on `detail.result`.
 * @returns {Object[]} The details it took.
 */
function drawer(target, result) {
    const seen = []
    target.addEventListener(HOST_BULK_EVENT, (event) => {
        event.preventDefault()
        seen.push(event.detail)
        event.detail.result = result
    })
    return seen
}

/**
 * Labels of the article post type, as PHP localises them.
 *
 * @since 1.0.0
 */
const ARTICLES = Object.freeze({ singular: 'Article', plural: 'Articles' })

describe('articleBulkActions', () => {
    it('has a handler for each declared bulk action', () => {
        const handlers = articleBulkActions(ARTICLES, new EventTarget())

        expect(Object.keys(handlers)).toEqual(['statute-seo/optimize', 'statute-seo/meta', 'statute-seo/audit'])
        expect(Object.values(BULK_ACTIONS)).toEqual(['optimize', 'meta', 'audit'])
    })

    it('hands the selected IDs to the drawer and refreshes them once queued', async () => {
        const target = new EventTarget()
        const seen = drawer(target, Promise.resolve())
        const ctx = { refresh: vi.fn().mockResolvedValue(undefined), clearSelection: vi.fn() }

        for (const [key, action] of Object.entries(BULK_ACTIONS)) {
            await articleBulkActions(ARTICLES, target)[key].run([4, 9], ctx)
            const detail = seen.at(-1)
            expect(detail.action).toBe(action)
            expect(detail.ids).toEqual([4, 9])
            expect(detail.labels).toBe(ARTICLES)
            expect(ctx.refresh).not.toHaveBeenCalled()

            await detail.onQueued()
            expect(ctx.clearSelection).toHaveBeenCalledTimes(1)
            expect(ctx.refresh).toHaveBeenCalledWith([4, 9])

            ctx.refresh.mockClear()
            ctx.clearSelection.mockClear()
        }
    })
})

describe('requestBulk', () => {
    it('settles with the drawer run', async () => {
        const target = new EventTarget()
        drawer(target, Promise.reject(new Error('Batch failed')))

        await expect(requestBulk('audit', [1], ARTICLES, vi.fn(), target)).rejects.toThrow('Batch failed')
    })

    it('rejects when no drawer takes the request, so the bulk bar never stays busy', async () => {
        await expect(requestBulk('audit', [1], ARTICLES, vi.fn(), new EventTarget())).rejects.toThrow('not loaded')
    })
})
