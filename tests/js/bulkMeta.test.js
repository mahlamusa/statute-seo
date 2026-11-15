/**
 * Tests for the bulk titles and descriptions helpers, dialog state and trigger.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { BULK_META_FIELDS, acceptSuggestion, bulkMetaCost, bulkMetaFieldOptions, fetchSuggestions, scopeBody } from '@/js/bulk-meta/bulkMeta'
import { postsListUrl, useCloudContext } from '@/js/cloud/cloudContext'
import { closeBulkMetaDialog, openBulkMetaReview, useBulkMetaDialog } from '@/js/bulk-meta/useBulkMetaDialog'
import { openBulkMeta } from '@/js/seo-drawer/triggers/bulkMeta'
import { closeCloudDialog, useCloudDialogs } from '@/js/cloud/cloudDialogs'

afterEach(() => {
    closeBulkMetaDialog()
    closeCloudDialog()
    vi.unstubAllGlobals()
})

describe('bulkMetaCost', () => {
    it('charges the per-post price for every post sent', () => {
        expect(bulkMetaCost({ pricing: { actions: { generate_meta: 1 } } }, 12)).toBe(12)
        expect(bulkMetaCost({ pricing: { actions: { generate_meta: 2 } } }, 3)).toBe(6)
    })

    it('is zero for no posts', () => {
        expect(bulkMetaCost({ pricing: { actions: { generate_meta: 1 } } }, 0)).toBe(0)
    })

    it('is unknown when the cloud does not report the price', () => {
        expect(bulkMetaCost({ pricing: { actions: {} } }, 5)).toBeNull()
        expect(bulkMetaCost({ pricing: { actions: null } }, 5)).toBeNull()
    })
})

describe('bulkMetaFieldOptions', () => {
    it('labels every field in field order', () => {
        const options = bulkMetaFieldOptions()
        expect(options.map((option) => option.key)).toEqual(BULK_META_FIELDS)
        options.forEach((option) => expect(option.label).toBeTruthy())
    })
})

describe('scopeBody', () => {
    it('sends the selected posts with the fields in field order', () => {
        expect(scopeBody({ postIds: ['4', 7, 'x'], fields: ['description', 'title', 'other'], mode: 'empty' })).toEqual({
            fields: ['title', 'description'],
            mode: 'empty',
            post_ids: [4, 7],
        })
    })

    it('sends the post type and its batch offset instead of posts when one is given', () => {
        expect(scopeBody({ postIds: [1], postType: 'page', offset: 50, fields: ['title'], mode: 'failing' })).toEqual({
            fields: ['title'],
            mode: 'failing',
            post_type: 'page',
            offset: 50,
        })
    })

    it('starts at the newest posts of the type without an offset', () => {
        expect(scopeBody({ postType: 'page', fields: ['title'], mode: 'empty' }).offset).toBe(0)
    })
})

describe('acceptSuggestion', () => {
    it('sends -1 for fields without a choice', async () => {
        const fetch = vi.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve({ applied: {} }) })
        vi.stubGlobal('fetch', fetch)

        await acceptSuggestion(9, { title: 2 })

        expect(fetch.mock.calls[0][0]).toMatch(/bulk-meta\/suggestions\/9$/)
        expect(JSON.parse(fetch.mock.calls[0][1].body)).toEqual({ title: 2, description: -1 })
    })
})

describe('fetchSuggestions', () => {
    it('asks for the given page of the review list', async () => {
        const fetch = vi.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve({ items: [], page: 3, has_more: false }) })
        vi.stubGlobal('fetch', fetch)

        await fetchSuggestions(3)

        expect(fetch.mock.calls[0][0]).toMatch(/bulk-meta\/suggestions\?page=3$/)
    })

    it('asks for the first page by default', async () => {
        const fetch = vi.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve({ items: [] }) })
        vi.stubGlobal('fetch', fetch)

        await fetchSuggestions()

        expect(fetch.mock.calls[0][0]).toMatch(/page=1$/)
    })
})

describe('postsListUrl', () => {
    it('points at edit.php under the localized admin URL', () => {
        vi.stubGlobal('window', { statuteSeoConfig: { cloud: {}, adminUrl: 'https://example.org/wp-admin' } })

        expect(postsListUrl()).toBe('https://example.org/wp-admin/edit.php')
    })

    it('is empty when the admin URL is not localized', () => {
        vi.stubGlobal('window', { statuteSeoConfig: { cloud: {} } })

        expect(postsListUrl()).toBe('')
    })
})

describe('openBulkMeta', () => {
    it('opens the generate dialog when the site is connected', async () => {
        Object.assign(useCloudContext(), { connected: true, unreachable: false, site_moved: false })

        expect(await openBulkMeta(['4', '7'])).toBe(true)
        expect(useBulkMetaDialog().view).toBe('generate')
        expect(useBulkMetaDialog().postIds).toEqual([4, 7])
        expect(useCloudDialogs().dialog).toBe('')
    })

    it('opens the Connect dialog instead when the site is not connected', async () => {
        Object.assign(useCloudContext(), { connected: false, unreachable: false, site_moved: false })

        expect(await openBulkMeta(['4'])).toBe(false)
        expect(useBulkMetaDialog().view).toBe('')
        expect(useCloudDialogs().dialog).toBe('connect')
    })

    it('opens the Connect dialog instead when the site address changed since it connected', async () => {
        Object.assign(useCloudContext(), { connected: true, unreachable: false, site_moved: true })

        expect(await openBulkMeta(['4'])).toBe(false)
        expect(useBulkMetaDialog().view).toBe('')
        expect(useCloudDialogs().dialog).toBe('connect')
        expect(useCloudDialogs().error.code).toBe('site_moved')
    })
})

describe('review dialog', () => {
    it('opens on the review list', () => {
        openBulkMetaReview()
        expect(useBulkMetaDialog().view).toBe('review')
    })
})
