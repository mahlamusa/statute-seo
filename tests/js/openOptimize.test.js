/**
 * Tests for opening Optimize with AI from the Dashboard and the Site Auditor.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/js/seo-drawer/api', () => ({ optimizePost: vi.fn(), bulkOptimizePosts: vi.fn() }))

const api = await import('@/js/seo-drawer/api')
const { openPostOptimize, openPostsOptimize, queueOnConfirm } = await import('@/js/seo-drawer/optimize/openOptimize')
const { closeOptimizeScope, useOptimizeScope } = await import('@/js/seo-drawer/optimize/useOptimizeScope')
const { closeCloudDialog, useCloudDialogs } = await import('@/js/cloud/cloudDialogs')
const { useCloudContext } = await import('@/js/cloud/cloudContext')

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

afterEach(() => {
    closeOptimizeScope()
    closeCloudDialog()
    vi.clearAllMocks()
})

describe('openPostOptimize', () => {
    it('opens the single-post scope modal and queues the chosen groups for that post', async () => {
        const onQueued = vi.fn()
        api.optimizePost.mockResolvedValue({ queued: true })

        cloudState({})

        expect(await openPostOptimize(7, onQueued)).toBe(true)
        expect(useOptimizeScope().postIds).toEqual([7])
        expect(useOptimizeScope().bulk).toBe(false)

        await useOptimizeScope().onConfirm(['meta'], { featuredImage: true, postIds: [7] })
        expect(api.optimizePost).toHaveBeenCalledWith(7, ['meta'], true)
        expect(onQueued).toHaveBeenCalledWith({ queued: true })
    })

    it('opens the Connect dialog instead when the site is not connected', async () => {
        cloudState({ connected: false })

        expect(await openPostOptimize(7, vi.fn())).toBe(false)
        expect(useOptimizeScope().open).toBe(false)
        expect(useCloudDialogs().dialog).toBe('connect')
    })
})

describe('openPostsOptimize', () => {
    it('opens the bulk scope modal and sends only the previewed posts', async () => {
        const onQueued = vi.fn()
        api.bulkOptimizePosts.mockResolvedValue({ queued: 2 })

        cloudState({})

        expect(await openPostsOptimize([4, 9, 12], onQueued)).toBe(true)
        expect(useOptimizeScope().bulk).toBe(true)

        await useOptimizeScope().onConfirm(['content'], { featuredImage: false, postIds: [4, 9] })
        expect(api.bulkOptimizePosts).toHaveBeenCalledWith([4, 9], ['content'], false)
        expect(onQueued).toHaveBeenCalledWith({ queued: 2 })
    })

    it('opens the Connect dialog when the site address changed since it connected', async () => {
        cloudState({ site_moved: true })

        expect(await openPostsOptimize([4], vi.fn())).toBe(false)
        expect(useCloudDialogs().dialog).toBe('connect')
    })
})

describe('queueOnConfirm', () => {
    it('opens the credits dialog for a cloud error and reports nothing', async () => {
        const onQueued = vi.fn()
        const error = Object.assign(new Error('Out of credits'), { payload: { code: 'insufficient_credits', credit_balance: 0 } })

        await queueOnConfirm(() => Promise.reject(error), onQueued)(['meta'], {})
        expect(useCloudDialogs().dialog).toBe('credits')
        expect(onQueued).not.toHaveBeenCalled()
    })

    it('rethrows any other error so the modal shows it', async () => {
        const onQueued = vi.fn()

        await expect(queueOnConfirm(() => Promise.reject(new Error('Boom')), onQueued)(['meta'], {})).rejects.toThrow('Boom')
        expect(onQueued).not.toHaveBeenCalled()
    })
})
