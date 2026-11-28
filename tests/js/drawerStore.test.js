/**
 * Tests for the drawer store refresh after a server change.
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useDrawerStore } from '@/js/seo-drawer/store'
import { fetchObject, fetchPostScore, previewAudit } from '@/js/seo-drawer/api'

vi.mock('@/js/seo-drawer/api', () => ({
    enqueueBrokenLinksCheck: vi.fn(),
    fetchBrokenLinks: vi.fn(),
    fetchObject: vi.fn(),
    fetchPostScore: vi.fn(),
    previewAudit: vi.fn(),
    recheckBrokenLink: vi.fn(),
    saveObject: vi.fn(),
}))

describe('drawer store refresh', () => {
    beforeEach(() => {
        vi.useFakeTimers()
        setActivePinia(createPinia())
        fetchObject.mockReset()
        fetchPostScore.mockReset().mockResolvedValue({ score: 70 })
        previewAudit.mockReset().mockResolvedValue({ score: 70, criteria: {} })
    })

    afterEach(() => {
        vi.useRealTimers()
    })

    it('keeps unsaved edits and their dirty flags while clean fields take the server values', async () => {
        fetchObject.mockResolvedValueOnce({ fields: { _statute_seo_title: 'Saved title', _statute_seo_meta_description: 'Old description' } })
        const store = useDrawerStore()
        await store.openFor(5, 'post')

        store.update('_statute_seo_title', 'Typed title')
        fetchObject.mockResolvedValueOnce({ fields: { _statute_seo_title: 'Server title', _statute_seo_meta_description: 'New description' } })
        await store.refresh()

        expect(store.fields._statute_seo_title).toBe('Typed title')
        expect(store.fields._statute_seo_meta_description).toBe('New description')
        expect(store.dirtyKeys).toEqual(['_statute_seo_title'])
        expect(store.dirty).toBe(true)
    })

    it('takes every server value when nothing is dirty', async () => {
        fetchObject.mockResolvedValueOnce({ fields: { _statute_seo_title: 'Saved title' } })
        const store = useDrawerStore()
        await store.openFor(5, 'post')

        fetchObject.mockResolvedValueOnce({ fields: { _statute_seo_title: 'Server title' } })
        await store.refresh()

        expect(store.fields._statute_seo_title).toBe('Server title')
        expect(store.dirty).toBe(false)
    })

    it('keeps the saved categories offered as the primary category', async () => {
        fetchObject.mockResolvedValueOnce({
            fields: { _statute_seo_primary_term_category: 4 },
            categories: [ { id: 3, name: 'News' }, { id: 4, name: 'Guides' } ],
        })
        const store = useDrawerStore()
        await store.openFor(5, 'post')

        expect(store.categories).toEqual([ { id: 3, name: 'News' }, { id: 4, name: 'Guides' } ])
        expect(store.fields._statute_seo_primary_term_category).toBe(4)
    })

    it('keeps the post type label of an opened post and drops it for the next object', async () => {
        fetchObject.mockResolvedValueOnce({ fields: {}, type_label: 'Article' })
        const store = useDrawerStore()
        await store.openFor(14, 'post')

        expect(store.objectTypeLabel).toBe('Article')

        fetchObject.mockResolvedValueOnce({ fields: {} })
        await store.openFor(3, 'user')

        expect(store.objectTypeLabel).toBe('')
    })

    it('keeps the taxonomy label of an opened term', async () => {
        fetchObject.mockResolvedValueOnce({ fields: {}, type_label: 'Category' })
        const store = useDrawerStore()
        await store.openFor(3, 'term')

        expect(store.objectTypeLabel).toBe('Category')
    })

    it('offers no categories when the response has none', async () => {
        fetchObject.mockResolvedValueOnce({ fields: {} })
        const store = useDrawerStore()
        await store.openFor(5, 'term')

        expect(store.categories).toEqual([])
        expect(store.fields._statute_seo_primary_term_category).toBe(0)
    })
})

describe('drawer store requested tab', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
        fetchObject.mockReset().mockResolvedValue({ fields: {} })
        fetchPostScore.mockReset().mockResolvedValue({ score: 70 })
        previewAudit.mockReset().mockResolvedValue({ score: 70, criteria: {} })
    })

    it('keeps the tab the opener asked for, and forgets it on the next plain open', async () => {
        const store = useDrawerStore()
        await store.openFor(5, 'post', 'write')
        expect(store.requestedTab).toBe('write')

        await store.openFor(6, 'post')
        expect(store.requestedTab).toBe('')
    })
})
