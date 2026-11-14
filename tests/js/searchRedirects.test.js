/**
 * Tests for reading every page of matching redirects for the drawer.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { searchRedirects } from '@/js/seo-drawer/api'

/**
 * Fetch stub that serves numbered rows, 100 per page, out of a total.
 *
 * @since 1.0.0
 *
 * @param {number} total Number of matching redirects.
 * @returns {Function} Mocked fetch.
 */
function pagedFetch(total) {
    return vi.fn(async (url) => {
        const page = Number(new URL(url, 'https://example.com').searchParams.get('page'))
        const start = (page - 1) * 100
        const count = Math.max(0, Math.min(100, total - start))
        const rows = Array.from({ length: count }, (_, i) => ({ id: start + i + 1 }))
        return { ok: true, status: 200, json: async () => ({ rows, total }) }
    })
}

afterEach(() => {
    vi.unstubAllGlobals()
})

describe('searchRedirects', () => {
    it('reads every page when more than 100 redirects match', async () => {
        const fetch = pagedFetch(250)
        vi.stubGlobal('fetch', fetch)
        vi.stubGlobal('window', {})

        const rows = await searchRedirects('')

        expect(rows).toHaveLength(250)
        expect(fetch).toHaveBeenCalledTimes(3)
    })

    it('stops after one request when the first page holds every match', async () => {
        const fetch = pagedFetch(3)
        vi.stubGlobal('fetch', fetch)
        vi.stubGlobal('window', {})

        expect(await searchRedirects('/new-post')).toHaveLength(3)
        expect(fetch).toHaveBeenCalledTimes(1)
        expect(fetch.mock.calls[0][0]).toContain('search=%2Fnew-post')
    })
})
