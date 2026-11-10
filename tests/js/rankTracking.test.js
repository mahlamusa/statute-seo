/**
 * Tests for the rank tracking requests and helpers.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import {
    deltaDirection,
    fetchPostRankings,
    fetchRankTracking,
    historyPoints,
    isKeywordLimitError,
    keywordLimit,
    parseKeywords,
    rankTrackingAvailable,
    trackKeywords,
    untrackKeyword,
} from '@/js/cloud/rankTracking'

describe('parseKeywords', () => {
    it('splits on commas and new lines, trims, lowercases and dedupes', () => {
        expect(parseKeywords(' Red Shoes, boots\nBOOTS\r\n,, hats ')).toEqual(['red shoes', 'boots', 'hats'])
        expect(parseKeywords('')).toEqual([])
        expect(parseKeywords(null)).toEqual([])
    })
})

describe('deltaDirection', () => {
    it('reads a positive change as moving up', () => {
        expect(deltaDirection(3)).toBe('up')
        expect(deltaDirection(-2)).toBe('down')
        expect(deltaDirection(0)).toBe('same')
        expect(deltaDirection(null)).toBe('')
    })
})

describe('historyPoints', () => {
    it('draws better positions higher and not ranking at the bottom', () => {
        expect(historyPoints([
            { date: '2026-11-08', position: 1 },
            { date: '2026-11-09', position: 100 },
            { date: '2026-11-10', position: null },
        ])).toEqual([100, 1, 0])
        expect(historyPoints(null)).toEqual([])
    })
})

describe('keywordLimit', () => {
    it('returns the limit only for the plan it was reported for', () => {
        const overview = { limit: { limit: 50, plan: 'starter' } }
        expect(keywordLimit(overview, 'starter')).toBe(50)
        expect(keywordLimit(overview, 'business')).toBe(null)
        expect(keywordLimit({ limit: null }, 'starter')).toBe(null)
        expect(keywordLimit(overview, null)).toBe(null)
    })
})

describe('isKeywordLimitError', () => {
    it('detects the keyword limit error thrown by a request', () => {
        expect(isKeywordLimitError({ payload: { code: 'keyword_limit_reached' } })).toBe(true)
        expect(isKeywordLimitError({ payload: { code: 'plan_required' } })).toBe(false)
        expect(isKeywordLimitError(null)).toBe(false)
    })
})

describe('rankTrackingAvailable', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('is true only when PHP registered the tool for this user', () => {
        vi.stubGlobal('window', { statuteSeoDrawer: { cloud: { tools: [{ id: 'rank-tracking', label: 'Rank tracking' }] } } })
        expect(rankTrackingAvailable()).toBe(true)

        vi.stubGlobal('window', { statuteSeoDrawer: { cloud: { tools: [] } } })
        expect(rankTrackingAvailable()).toBe(false)
    })
})

describe('requests', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    /**
     * Stub fetch and the localized config, and return the fetch mock.
     *
     * @returns {Function} fetch mock.
     */
    function stubFetch() {
        const fetchMock = vi.fn(() => Promise.resolve({ ok: true, json: () => Promise.resolve({ keywords: [] }) }))
        vi.stubGlobal('window', { statuteSeoConfig: { restUrl: '/wp-json/statute-seo/v1/', nonce: 'n', cloud: {} } })
        vi.stubGlobal('fetch', fetchMock)
        return fetchMock
    }

    it('reads the overview and a post with the history range', async () => {
        const fetchMock = stubFetch()
        await fetchRankTracking(90)
        await fetchPostRankings(12, 30)

        expect(fetchMock.mock.calls[0][0]).toBe('/wp-json/statute-seo/v1/rank-tracking?days=90')
        expect(fetchMock.mock.calls[1][0]).toBe('/wp-json/statute-seo/v1/rank-tracking/posts/12?days=30')
    })

    it('posts keywords and deletes one keyword', async () => {
        const fetchMock = stubFetch()
        await trackKeywords(['shoes'], 4, 30)
        await untrackKeyword('shoes', 30)

        expect(fetchMock.mock.calls[0][1].method).toBe('POST')
        expect(JSON.parse(fetchMock.mock.calls[0][1].body)).toEqual({ keywords: ['shoes'], post_id: 4, days: 30 })
        expect(fetchMock.mock.calls[1][1].method).toBe('DELETE')
        expect(JSON.parse(fetchMock.mock.calls[1][1].body)).toEqual({ keyword: 'shoes', days: 30 })
    })
})
