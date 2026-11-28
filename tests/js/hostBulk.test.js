/**
 * Tests for the SEO bulk actions the drawer app runs for other plugins' screens.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'

vi.mock('@/js/seo-drawer/api', () => ({ bulkOptimizePosts: vi.fn(), bulkAuditPosts: vi.fn() }))
vi.mock('ant-design-vue', () => ({ message: { success: vi.fn(), info: vi.fn(), warning: vi.fn() } }))

const api = await import('@/js/seo-drawer/api')
const { message } = await import('ant-design-vue')
const { AUDIT_BATCH, HOST_BULK_EVENT, auditNotice, installHostBulkTrigger, optimizeNotice } = await import('@/js/seo-drawer/triggers/hostBulk')
const { closeOptimizeScope, useOptimizeScope } = await import('@/js/seo-drawer/optimize/useOptimizeScope')
const { closeBulkMetaDialog, useBulkMetaDialog } = await import('@/js/bulk-meta/useBulkMetaDialog')
const { BULK_STARTED_EVENT: STARTED_EVENT } = await import('@/js/lib/bulkEvents')
const { closeCloudDialog, useCloudDialogs } = await import('@/js/cloud/cloudDialogs')
const { useCloudContext } = await import('@/js/cloud/cloudContext')
const { requestBulk } = await import('@/js/integrations/articleBulkActions')

let stop = () => {}

/**
 * Labels of the listed post type, as a screen sends them.
 *
 * @since 1.0.0
 */
const POSTS = Object.freeze({ singular: 'post', plural: 'posts' })

/**
 * Labels of the Licensio Knowledge Base article post type.
 *
 * @since 1.0.0
 */
const ARTICLES = Object.freeze({ singular: 'Article', plural: 'Articles' })

/**
 * Put the shared cloud context in a state.
 *
 * @since 1.0.0
 *
 * @param {Object} context Context fields to set.
 * @returns {void}
 */
function cloudState(context) {
    Object.assign(useCloudContext(), { connected: true, unreachable: false, site_moved: false }, context)
}

/**
 * Install the trigger on the window, as the drawer app does.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function install() {
    stop = installHostBulkTrigger(window)
}

afterEach(() => {
    stop()
    closeOptimizeScope()
    closeBulkMetaDialog()
    closeCloudDialog()
    vi.clearAllMocks()
})

describe('installHostBulkTrigger', () => {
    it('ignores unknown actions, so the screen learns the drawer did not take them', () => {
        install()
        const event = new CustomEvent(HOST_BULK_EVENT, { detail: { action: 'constructor', ids: [1] }, cancelable: true })

        expect(window.dispatchEvent(event)).toBe(true)
    })

    it('uses the event name the KB script dispatches', async () => {
        const { HOST_BULK_EVENT: kbEvent } = await import('@/js/integrations/articleBulkActions')

        expect(kbEvent).toBe(HOST_BULK_EVENT)
    })
})

describe('optimize', () => {
    it('opens the bulk scope modal and settles once it is open, queueing only on confirm', async () => {
        install()
        cloudState({})
        const onQueued = vi.fn()
        api.bulkOptimizePosts.mockResolvedValue({ queued: 2, skipped: 1 })

        await requestBulk('optimize', [4, 9, 12], ARTICLES, onQueued)

        expect(useOptimizeScope().open).toBe(true)
        expect(useOptimizeScope().bulk).toBe(true)
        expect(useOptimizeScope().postIds).toEqual([4, 9, 12])
        expect(onQueued).not.toHaveBeenCalled()

        await useOptimizeScope().onConfirm(['content'], { featuredImage: false, postIds: [4, 9] })

        expect(api.bulkOptimizePosts).toHaveBeenCalledWith([4, 9], ['content'], false)
        expect(message.success).toHaveBeenCalledWith('2 Articles queued for SEO optimization. 1 Article skipped: nothing to optimize.')
        expect(onQueued).toHaveBeenCalledTimes(1)
    })

    it('tells the window a run started once posts are queued, so the progress banner shows it at once', async () => {
        install()
        cloudState({})
        const started = vi.fn()
        window.addEventListener(STARTED_EVENT, started)
        api.bulkOptimizePosts.mockResolvedValueOnce({ queued: 2 })

        await requestBulk('optimize', [4, 9], POSTS, vi.fn())
        expect(started).not.toHaveBeenCalled()
        await useOptimizeScope().onConfirm(['content'], { featuredImage: false, postIds: [4, 9] })

        expect(started).toHaveBeenCalledTimes(1)
        window.removeEventListener(STARTED_EVENT, started)
    })

    it('sends no started event when nothing was queued', async () => {
        install()
        cloudState({})
        const started = vi.fn()
        window.addEventListener(STARTED_EVENT, started)
        api.bulkOptimizePosts.mockResolvedValueOnce({ queued: 0, skipped: 2 })

        await requestBulk('optimize', [4, 9], POSTS, vi.fn())
        await useOptimizeScope().onConfirm(['content'], { featuredImage: false, postIds: [4, 9] })

        expect(started).not.toHaveBeenCalled()
        window.removeEventListener(STARTED_EVENT, started)
    })

    it('opens the Connect dialog and settles when the site is not connected', async () => {
        install()
        cloudState({ connected: false })
        const onQueued = vi.fn()

        await requestBulk('optimize', [4], POSTS, onQueued)

        expect(useOptimizeScope().open).toBe(false)
        expect(useCloudDialogs().dialog).toBe('connect')
        expect(onQueued).not.toHaveBeenCalled()
    })
})

describe('meta', () => {
    it('opens the generate dialog and calls onQueued when it queues a run', async () => {
        install()
        cloudState({})
        const onQueued = vi.fn()

        await requestBulk('meta', [3, '5'], POSTS, onQueued)

        expect(useBulkMetaDialog().view).toBe('generate')
        expect(useBulkMetaDialog().postIds).toEqual([3, 5])

        window.dispatchEvent(new CustomEvent(STARTED_EVENT))
        closeBulkMetaDialog()
        await nextTick()

        expect(onQueued).toHaveBeenCalledTimes(1)
        // The screen's progress banner reports the run, so no notice.
        expect(message.info).not.toHaveBeenCalled()
    })

    it('stops listening once the dialog closes without a run', async () => {
        install()
        cloudState({})
        const onQueued = vi.fn()

        await requestBulk('meta', [3], POSTS, onQueued)
        closeBulkMetaDialog()
        await nextTick()
        window.dispatchEvent(new CustomEvent(STARTED_EVENT))

        expect(onQueued).not.toHaveBeenCalled()
        expect(message.info).not.toHaveBeenCalled()
    })

    it('opens the Connect dialog and settles when the site is not connected', async () => {
        install()
        cloudState({ connected: false })
        const onQueued = vi.fn()

        await requestBulk('meta', [3], POSTS, onQueued)

        expect(useBulkMetaDialog().view).toBe('')
        expect(useCloudDialogs().dialog).toBe('connect')
        expect(onQueued).not.toHaveBeenCalled()
    })
})

describe('audit', () => {
    it('queues the posts in batches, shows the Posts list notice and then calls onQueued', async () => {
        install()
        const ids = Array.from({ length: AUDIT_BATCH + 5 }, (_, i) => i + 1)
        api.bulkAuditPosts.mockImplementation(async (batch) => ({ queued: batch.length, skipped: 0 }))
        const onQueued = vi.fn()

        await requestBulk('audit', ids, POSTS, onQueued)

        expect(api.bulkAuditPosts).toHaveBeenCalledTimes(2)
        expect(api.bulkAuditPosts.mock.calls[0][0]).toHaveLength(AUDIT_BATCH)
        expect(api.bulkAuditPosts.mock.calls[1][0]).toEqual(ids.slice(AUDIT_BATCH))
        expect(message.success).toHaveBeenCalledWith(`${AUDIT_BATCH + 5} posts queued for SEO audit.`)
        expect(onQueued).toHaveBeenCalledTimes(1)
    })

    it('rejects when a batch fails, so the screen shows its error', async () => {
        install()
        api.bulkAuditPosts.mockRejectedValue(new Error('Forbidden'))
        const onQueued = vi.fn()

        await expect(requestBulk('audit', [1], POSTS, onQueued)).rejects.toThrow('Forbidden')
        expect(onQueued).not.toHaveBeenCalled()
    })

    it('keeps the queued count when a later batch fails, and counts that batch as failed', async () => {
        install()
        const ids = Array.from({ length: AUDIT_BATCH * 2 + 5 }, (_, i) => i + 1)
        const serverError = Object.assign(new Error('Internal Server Error'), { status: 500 })
        api.bulkAuditPosts
            .mockImplementationOnce(async (batch) => ({ queued: batch.length, skipped: 0 }))
            .mockRejectedValueOnce(serverError)
            .mockImplementationOnce(async (batch) => ({ queued: batch.length, skipped: 0 }))
        const onQueued = vi.fn()

        await requestBulk('audit', ids, POSTS, onQueued)

        expect(api.bulkAuditPosts).toHaveBeenCalledTimes(3)
        expect(message.success).not.toHaveBeenCalled()
        expect(message.warning).toHaveBeenCalledWith(`${AUDIT_BATCH + 5} posts queued for SEO audit. ${AUDIT_BATCH} posts could not be queued for SEO audit.`)
        expect(onQueued).toHaveBeenCalledTimes(1)
    })

    it('rejects with the first error when every batch fails', async () => {
        install()
        const ids = Array.from({ length: AUDIT_BATCH + 1 }, (_, i) => i + 1)
        api.bulkAuditPosts.mockRejectedValueOnce(new Error('First')).mockRejectedValueOnce(new Error('Second'))
        const onQueued = vi.fn()

        await expect(requestBulk('audit', ids, POSTS, onQueued)).rejects.toThrow('First')
        expect(api.bulkAuditPosts).toHaveBeenCalledTimes(2)
        expect(message.warning).not.toHaveBeenCalled()
        expect(onQueued).not.toHaveBeenCalled()
    })

    it('reports the posts the user may not edit as skipped', async () => {
        install()
        api.bulkAuditPosts.mockResolvedValue({ queued: 2, skipped: 1 })
        const onQueued = vi.fn()

        await requestBulk('audit', [1, 2, 3], POSTS, onQueued)

        expect(message.success).toHaveBeenCalledWith('2 posts queued for SEO audit. 1 post skipped: you are not allowed to edit it.')
        expect(onQueued).toHaveBeenCalledTimes(1)
    })

    it('names the items by the labels the screen sends, such as Articles', async () => {
        install()
        api.bulkAuditPosts.mockResolvedValue({ queued: 3, skipped: 1 })

        await requestBulk('audit', [1, 2, 3, 4], ARTICLES, vi.fn())

        expect(message.success).toHaveBeenCalledWith('3 Articles queued for SEO audit. 1 Article skipped: you are not allowed to edit it.')
    })

    it('counts a refused batch as skipped and still runs the other batches', async () => {
        install()
        const ids = Array.from({ length: AUDIT_BATCH + 3 }, (_, i) => i + 1)
        const forbidden = Object.assign(new Error('Not allowed'), { status: 403, payload: { code: 'rest_forbidden' } })
        api.bulkAuditPosts.mockRejectedValueOnce(forbidden).mockResolvedValueOnce({ queued: 2, skipped: 1 })
        const onQueued = vi.fn()

        await requestBulk('audit', ids, POSTS, onQueued)

        expect(api.bulkAuditPosts).toHaveBeenCalledTimes(2)
        expect(message.success).toHaveBeenCalledWith(`2 posts queued for SEO audit. ${AUDIT_BATCH + 1} posts skipped: you are not allowed to edit them.`)
        expect(onQueued).toHaveBeenCalledTimes(1)
    })

    it('warns and keeps the selection when the user may edit none of the posts', async () => {
        install()
        const ids = Array.from({ length: AUDIT_BATCH + 1 }, (_, i) => i + 1)
        api.bulkAuditPosts.mockRejectedValue(Object.assign(new Error('Not allowed'), { status: 403, payload: { code: 'rest_forbidden' } }))
        const onQueued = vi.fn()

        await requestBulk('audit', ids, POSTS, onQueued)

        expect(api.bulkAuditPosts).toHaveBeenCalledTimes(2)
        expect(message.success).not.toHaveBeenCalled()
        expect(message.warning).toHaveBeenCalledWith(`${AUDIT_BATCH + 1} posts skipped: you are not allowed to edit them.`)
        expect(onQueued).not.toHaveBeenCalled()
    })

    it('rejects when the user is logged out', async () => {
        install()
        api.bulkAuditPosts.mockRejectedValue(Object.assign(new Error('Logged out'), { status: 401 }))
        const onQueued = vi.fn()

        await expect(requestBulk('audit', [1], POSTS, onQueued)).rejects.toThrow('Logged out')
        expect(onQueued).not.toHaveBeenCalled()
    })

    it('rejects on any other 403, such as an expired nonce', async () => {
        install()
        api.bulkAuditPosts.mockRejectedValue(Object.assign(new Error('Cookie check failed'), { status: 403, payload: { code: 'rest_cookie_invalid_nonce' } }))
        const onQueued = vi.fn()

        await expect(requestBulk('audit', [1], POSTS, onQueued)).rejects.toThrow('Cookie check failed')
        expect(message.warning).not.toHaveBeenCalled()
        expect(onQueued).not.toHaveBeenCalled()
    })

    it('warns and keeps the selection when every post of an accepted batch was skipped', async () => {
        install()
        api.bulkAuditPosts.mockResolvedValue({ queued: 0, skipped: 2 })
        const onQueued = vi.fn()

        await requestBulk('audit', [1, 2], POSTS, onQueued)

        expect(message.success).not.toHaveBeenCalled()
        expect(message.warning).toHaveBeenCalledWith('2 posts skipped: you are not allowed to edit them.')
        expect(onQueued).not.toHaveBeenCalled()
    })
})

describe('auditNotice', () => {
    it('is empty when there is nothing to report', () => {
        expect(auditNotice(POSTS, 0, 0)).toBe('')
    })

    it('says how many were queued and how many were skipped', () => {
        expect(auditNotice(POSTS, 1, 0)).toBe('1 post queued for SEO audit.')
        expect(auditNotice(POSTS, 3, 2)).toBe('3 posts queued for SEO audit. 2 posts skipped: you are not allowed to edit them.')
    })

    it('names the items by the screen post type labels, singular for one', () => {
        expect(auditNotice(ARTICLES, 3, 1, 1)).toBe('3 Articles queued for SEO audit. 1 Article skipped: you are not allowed to edit it. 1 Article could not be queued for SEO audit.')
        expect(auditNotice(ARTICLES, 1, 2)).toBe('1 Article queued for SEO audit. 2 Articles skipped: you are not allowed to edit them.')
    })

    it('says how many could not be queued', () => {
        expect(auditNotice(POSTS, 3, 2, 1)).toBe('3 posts queued for SEO audit. 2 posts skipped: you are not allowed to edit them. 1 post could not be queued for SEO audit.')
    })
})

describe('optimizeNotice', () => {
    it('is empty when there is nothing to report', () => {
        expect(optimizeNotice(POSTS, { queued: 0 })).toBe('')
        expect(optimizeNotice(POSTS, null)).toBe('')
    })

    it('reports skipped posts even when none were queued', () => {
        expect(optimizeNotice(POSTS, { queued: 0, in_progress: 1, too_long: 2 })).toBe(
            '2 posts skipped: too long to optimize with AI. 1 post skipped: an AI optimization is already running for it.'
        )
    })

    it('names the items by the screen post type labels, singular for one', () => {
        expect(optimizeNotice(ARTICLES, { queued: 3, skipped: 1, not_audited: 2 })).toBe(
            '3 Articles queued for SEO optimization. 1 Article skipped: nothing to optimize. 2 Articles skipped: they have no SEO audit yet. An audit is now running for them in the background; optimize them again in a few minutes.'
        )
        expect(optimizeNotice(ARTICLES, { queued: 1, too_long: 1 })).toBe(
            '1 Article queued for SEO optimization. 1 Article skipped: too long to optimize with AI.'
        )
    })
})
