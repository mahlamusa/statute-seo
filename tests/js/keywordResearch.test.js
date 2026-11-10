/**
 * Tests for the keyword research requests and helpers.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import {
    fetchKeywordResearch,
    hasFocusKeyword,
    keywordResearchAvailable,
    liveDataOffered,
    startKeywordResearch,
} from '@/js/cloud/keywordResearch'

describe('liveDataOffered', () => {
    it('is true only when the cloud prices the DataForSEO lookup', () => {
        expect(liveDataOffered({ pricing: { actions: { dataforseo_keyword_ideas: 2 } } })).toBe(true)
        expect(liveDataOffered({ pricing: { actions: { keyword_research: 3 } } })).toBe(false)
        expect(liveDataOffered({ pricing: { actions: null } })).toBe(false)
    })
})

describe('hasFocusKeyword', () => {
    it('matches ignoring case', () => {
        expect(hasFocusKeyword(['Running Shoes'], 'running shoes')).toBe(true)
        expect(hasFocusKeyword(['trail'], 'running shoes')).toBe(false)
        expect(hasFocusKeyword(null, 'x')).toBe(false)
    })
})

describe('keywordResearchAvailable', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('is true only when PHP registered the tool for this user', () => {
        vi.stubGlobal('window', { statuteSeoDrawer: { cloud: { tools: [{ id: 'keyword-research', label: 'Keyword research' }] } } })
        expect(keywordResearchAvailable()).toBe(true)

        vi.stubGlobal('window', { statuteSeoDrawer: { cloud: { tools: [{ id: 'other', label: 'Other' }] } } })
        expect(keywordResearchAvailable()).toBe(false)

        vi.stubGlobal('window', { statuteSeoDrawer: {} })
        expect(keywordResearchAvailable()).toBe(false)
    })
})

describe('keyword research requests', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    /**
     * Stub window and fetch, answering with a body.
     *
     * @param {Object} body   JSON body.
     * @param {number} status HTTP status.
     * @returns {Function} The fetch mock.
     */
    function stubFetch(body, status = 200) {
        const fetchMock = vi.fn().mockResolvedValue({ ok: status < 400, status, json: () => Promise.resolve(body) })
        vi.stubGlobal('window', { statuteSeoDrawer: { restUrl: '/wp-json/statute-seo/v1', nonce: 'n' } })
        vi.stubGlobal('fetch', fetchMock)
        return fetchMock
    }

    it('reads the latest run', async () => {
        const fetchMock = stubFetch({ status: 'completed', keywords: [] })

        await expect(fetchKeywordResearch()).resolves.toEqual({ status: 'completed', keywords: [] })
        expect(fetchMock.mock.calls[0][0]).toBe('/wp-json/statute-seo/v1/keyword-research')
    })

    it('starts a run with the seed and source', async () => {
        const fetchMock = stubFetch({ status: 'pending' }, 202)

        await startKeywordResearch('shoes', 'dataforseo')

        const [url, options] = fetchMock.mock.calls[0]
        expect(url).toBe('/wp-json/statute-seo/v1/keyword-research')
        expect(options.method).toBe('POST')
        expect(JSON.parse(options.body)).toEqual({ seed: 'shoes', source: 'dataforseo' })
        expect(options.headers['X-WP-Nonce']).toBe('n')
    })

    it('throws the mapped cloud error', async () => {
        stubFetch({ code: 'plan_required', message: 'Upgrade' }, 426)

        await expect(startKeywordResearch('shoes', 'dataforseo')).rejects.toMatchObject({
            status: 426,
            payload: { code: 'plan_required' },
        })
    })
})
