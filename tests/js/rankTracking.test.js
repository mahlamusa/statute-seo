/**
 * Tests for the rank tracking requests and helpers.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import {
    accountAtKeywordLimit,
    deltaDirection,
    fetchPostRankings,
    fetchRankTracking,
    historyPoints,
    isKeywordLimitError,
    keywordLimit,
    keywordLimitReachedCopy,
    keywordLimitState,
    keywordUsageLabel,
    languageOptions,
    parseKeywords,
    rankCheckPrice,
    rankPlanGateCopy,
    rankTrackingAvailable,
    rowLocaleLabel,
    saveRankLocale,
    trackKeywords,
    trackingNotice,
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
    it('reads the keyword limit of the plan from the cloud context, keeping 0', () => {
        expect(keywordLimit({ rankings: { keyword_limit: 50, keyword_limits: null } })).toBe(50)
        expect(keywordLimit({ rankings: { keyword_limit: 0 } })).toBe(0)
    })

    it('is null when the context does not report it', () => {
        expect(keywordLimit({ rankings: { keyword_limit: null, keyword_limits: { starter: 50 } } })).toBeNull()
        expect(keywordLimit({ rankings: { keyword_limit: '50' } })).toBeNull()
        expect(keywordLimit({})).toBeNull()
        expect(keywordLimit(null)).toBeNull()
    })
})

describe('keywordLimitState', () => {
    it('tells below, reached and a plan without rank tracking apart', () => {
        expect(keywordLimitState(3, 50)).toBe('below')
        expect(keywordLimitState(50, 50)).toBe('reached')
        expect(keywordLimitState(60, 50)).toBe('reached')
        expect(keywordLimitState(0, 0)).toBe('none')
        expect(keywordLimitState(undefined, 5)).toBe('below')
    })

    it('is empty while the limit is unknown', () => {
        expect(keywordLimitState(3, null)).toBe('')
    })
})

describe('keywordUsageLabel', () => {
    it('states the plan limit across all sites and this site count apart', () => {
        expect(keywordUsageLabel(3, 50)).toBe('Your plan tracks up to 50 keywords across all your sites. This site tracks 3.')
        expect(keywordUsageLabel(1, 1)).toBe('Your plan tracks up to 1 keyword across all your sites. This site tracks 1.')
        expect(keywordUsageLabel(3, 50)).not.toContain('of 50')
    })
})

describe('keywordLimitReachedCopy', () => {
    it('names the limit and offers the plan action the dialog offers', () => {
        const paid = keywordLimitReachedCopy({ plan: 'starter' }, 50)
        expect(paid.text).toContain('(50 keywords)')
        expect(paid.button).toBe('Upgrade plan')
        expect(keywordLimitReachedCopy({ plan: 'free' }, 5).button).toBe('Subscribe')
    })
})

describe('isKeywordLimitError', () => {
    it('detects the keyword limit error thrown by a request', () => {
        expect(isKeywordLimitError({ payload: { code: 'keyword_limit_reached' } })).toBe(true)
        expect(isKeywordLimitError({ payload: { code: 'plan_required' } })).toBe(false)
        expect(isKeywordLimitError(null)).toBe(false)
    })
})

describe('accountAtKeywordLimit', () => {
    const error = (data) => ({ payload: { code: 'keyword_limit_reached', ...data } })

    it('is true only when the keywords tracked across all sites reach the limit', () => {
        expect(accountAtKeywordLimit(error({ limit: 50, current_active: 50 }))).toBe(true)
        expect(accountAtKeywordLimit(error({ limit: 50, current_active: 48 }))).toBe(false)
        expect(accountAtKeywordLimit(error({ limit: 0, current_active: 0 }))).toBe(false)
        expect(accountAtKeywordLimit(error({}))).toBe(false)
        expect(accountAtKeywordLimit({ payload: { code: 'plan_required', limit: 1, current_active: 1 } })).toBe(false)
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

    it('posts the country and language setting', async () => {
        const fetchMock = stubFetch()
        await saveRankLocale('GB', 'en')

        expect(fetchMock.mock.calls[0][0]).toBe('/wp-json/statute-seo/v1/rank-tracking/locale')
        expect(fetchMock.mock.calls[0][1].method).toBe('POST')
        expect(JSON.parse(fetchMock.mock.calls[0][1].body)).toEqual({ country: 'GB', language: 'en' })
    })
})

describe('languageOptions', () => {
    it('names every language and sorts by name', () => {
        const options = languageOptions('en')
        expect(options.find((option) => option.value === 'de').label).toBe('German')
        const labels = options.map((option) => option.label)
        expect(labels).toEqual([...labels].sort((a, b) => a.localeCompare(b)))
    })
})

describe('rowLocaleLabel', () => {
    const locale = { country: 'US', language: 'en' }

    it('names the country and language of a keyword checked elsewhere', () => {
        expect(rowLocaleLabel({ country: 'DE', language: 'de' }, locale, 'en')).toBe('Germany, German')
        expect(rowLocaleLabel({ country: 'GB', language: 'en' }, locale, 'en')).toBe('United Kingdom, English')
    })

    it('says nothing when the keyword matches the setting or names no country', () => {
        expect(rowLocaleLabel({ country: 'US', language: 'en' }, locale, 'en')).toBe('')
        expect(rowLocaleLabel({ country: '', language: 'en' }, locale, 'en')).toBe('')
        expect(rowLocaleLabel({ country: 'DE', language: 'de' }, null, 'en')).toBe('')
    })
})

describe('rankCheckPrice', () => {
    it('reads the rank check price from the cloud context', () => {
        expect(rankCheckPrice({ pricing: { rank_check: { credits: 1, per_keywords: 10 } } })).toEqual({ credits: 1, per_keywords: 10 })
    })

    it('is null when the price is missing, malformed or free', () => {
        expect(rankCheckPrice(null)).toBeNull()
        expect(rankCheckPrice({ pricing: { actions: null, optimize: null } })).toBeNull()
        expect(rankCheckPrice({ pricing: { rank_check: 1 } })).toBeNull()
        expect(rankCheckPrice({ pricing: { rank_check: { credits: 1, per_keywords: 0 } } })).toBeNull()
        expect(rankCheckPrice({ pricing: { rank_check: { credits: 0, per_keywords: 10 } } })).toBeNull()
    })
})

describe('trackingNotice', () => {
    const tracking = (status, balance) => ({
        status,
        reason: status === 'active' ? null : 'credits_exhausted',
        price: { credits: 1, per_keywords: 10 },
        daily_cost: 5,
        credit_balance: balance,
    })

    it('shows nothing when tracking is active or unknown', () => {
        expect(trackingNotice(tracking('active', 9))).toBeNull()
        expect(trackingNotice(null)).toBeNull()
        expect(trackingNotice(undefined)).toBeNull()
        expect(trackingNotice({ status: 'stopped' })).toBeNull()
    })

    it('reports a paused check with the balance', () => {
        expect(trackingNotice(tracking('paused', 0))).toEqual({ status: 'paused', balance: 0, covered: 0 })
    })

    it('reports how many keywords a limited balance covers, in whole batches', () => {
        expect(trackingNotice(tracking('limited', 3))).toEqual({ status: 'limited', balance: 3, covered: 30 })
        expect(trackingNotice({ ...tracking('limited', 7), price: { credits: 2, per_keywords: 10 } })).toEqual({ status: 'limited', balance: 7, covered: 30 })
    })

    it('reports a limited check without a count when the price is unknown', () => {
        expect(trackingNotice({ ...tracking('limited', 3), price: null })).toEqual({ status: 'limited', balance: 3, covered: null })
    })
})

describe('rankPlanGateCopy', () => {
    it('offers Subscribe to the free plan and pay as you go', () => {
        for (const plan of ['free', 'payg', null]) {
            const copy = rankPlanGateCopy({ plan })
            expect(copy.button).toBe('Subscribe')
            expect(copy.text).toContain('Subscribe to a plan')
            expect(copy.text).not.toContain('Upgrade')
        }
    })

    it('offers Upgrade to a paid plan', () => {
        const copy = rankPlanGateCopy({ plan: 'starter' })
        expect(copy.button).toBe('Upgrade plan')
        expect(copy.text).toContain('Upgrade your plan')
    })
})
