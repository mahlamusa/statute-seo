/**
 * Tests for the bulk progress banner on the core Posts list.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { BANNER_ID } from '@/js/lib/bulkBanner'
import { BULK_STARTED_EVENT } from '@/js/lib/bulkEvents'

/**
 * Load the list table entry on a Posts list page.
 *
 * @param {Object} config `statuteSeoLazyChecks`.
 * @param {Object[]} batches Batches every bulk status poll answers.
 * @returns {Promise<void>}
 */
async function load(config, batches) {
    document.body.innerHTML = '<div id="wpbody-content"><div class="wrap"><h1 class="wp-heading-inline">Posts</h1><hr class="wp-header-end"><form id="posts-filter"><table class="wp-list-table"></table></form></div></div>'
    window.statuteSeoLazyChecks = config
    window.fetch = vi.fn(() => Promise.resolve({ ok: true, json: () => Promise.resolve({ batches }) }))
    vi.resetModules()
    await import('@/js/entries/list-table-scores')
    for (let i = 0; i < 10; i++) await Promise.resolve()
}

const running = [{ batch_id: 'b-1', kind: 'meta', active: true, total: 2, completed: 1, review: 0, failed: 0, content_kept: 0, post_statuses: {} }]

afterEach(() => {
    delete window.statuteSeoLazyChecks
    vi.restoreAllMocks()
})

describe('Posts list bulk progress banner', () => {
    it('shows a recorded run below the page header, above the list table', async () => {
        await load({ restUrl: '/wp-json/statute-seo/v1/', nonce: 'n', bulkActive: true }, running)

        const banner = document.getElementById(BANNER_ID)
        expect(banner.previousElementSibling.classList.contains('wp-header-end')).toBe(true)
        expect(banner.querySelector('.statute-seo-bulk-progress__text').textContent).toBe('1 of 2 posts done')
        expect(window.fetch).toHaveBeenCalledWith('/wp-json/statute-seo/v1/posts/bulk-status', expect.anything())
    })

    it('does not poll until a run starts when none is recorded', async () => {
        await load({ restUrl: '/wp-json/statute-seo/v1/', nonce: 'n', bulkActive: false }, running)
        expect(window.fetch).not.toHaveBeenCalled()

        window.dispatchEvent(new CustomEvent(BULK_STARTED_EVENT))
        for (let i = 0; i < 10; i++) await Promise.resolve()

        expect(document.getElementById(BANNER_ID)).not.toBeNull()
    })

    it('does not show a run that ended before the page loaded', async () => {
        await load({ restUrl: '/wp-json/statute-seo/v1/', nonce: 'n', bulkActive: true }, [{ ...running[0], active: false }])
        expect(document.getElementById(BANNER_ID)).toBeNull()
    })

    it('offers the review list when suggestions wait, with no status request', async () => {
        await load({ restUrl: '/wp-json/statute-seo/v1/', nonce: 'n', bulkActive: false, reviewWaiting: true }, running)

        const banner = document.getElementById(BANNER_ID)
        expect(window.fetch).not.toHaveBeenCalled()
        expect(banner.previousElementSibling.classList.contains('wp-header-end')).toBe(true)
        expect(banner.querySelector('.statute-seo-bulk-waiting .statute-seo-bulk-progress__review')).not.toBeNull()
    })
})
