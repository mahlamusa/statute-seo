/**
 * Tests for the content brief requests and helpers.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import {
    COUNTRIES,
    contentBriefAvailable,
    countryOptions,
    createContentBriefDraft,
    defaultCountry,
    fetchContentBrief,
    isSerpNotConfigured,
    startContentBrief,
} from '@/js/cloud/contentBrief'

describe('defaultCountry', () => {
    it('takes the region of the language tag when the cloud supports it', () => {
        expect(defaultCountry('en-GB')).toBe('GB')
        expect(defaultCountry('de_de')).toBe('DE')
    })

    it('falls back to US', () => {
        expect(defaultCountry('en')).toBe('US')
        expect(defaultCountry('is-IS')).toBe('US')
        expect(defaultCountry('')).toBe('US')
    })
})

describe('countryOptions', () => {
    it('lists every supported country once, sorted by name', () => {
        const options = countryOptions('en')
        expect(options).toHaveLength(COUNTRIES.length)
        expect(options.map((option) => option.value).sort()).toEqual([...COUNTRIES].sort())
        const labels = options.map((option) => option.label)
        expect(labels).toEqual([...labels].sort((a, b) => a.localeCompare(b)))
        expect(options.find((option) => option.value === 'GB').label).toBe('United Kingdom')
    })

    it('uses the code as the name when names are unavailable', () => {
        const spy = vi.spyOn(Intl, 'DisplayNames').mockImplementation(() => {
            throw new RangeError('unsupported')
        })
        expect(countryOptions('xx').find((option) => option.value === 'US').label).toBe('US')
        spy.mockRestore()
    })
})

describe('isSerpNotConfigured', () => {
    it('is true only for the serp_not_configured answer', () => {
        expect(isSerpNotConfigured({ status: 503, payload: { code: 'serp_not_configured' } })).toBe(true)
        expect(isSerpNotConfigured({ status: 503, payload: { code: 'cloud_unreachable' } })).toBe(false)
        expect(isSerpNotConfigured(new Error('x'))).toBe(false)
        expect(isSerpNotConfigured(null)).toBe(false)
    })
})

describe('contentBriefAvailable', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('is true only when PHP registered the tool for this user', () => {
        vi.stubGlobal('window', { statuteSeoDrawer: { cloud: { tools: [{ id: 'content-brief', label: 'Content brief' }] } } })
        expect(contentBriefAvailable()).toBe(true)

        vi.stubGlobal('window', { statuteSeoDrawer: { cloud: { tools: [{ id: 'other', label: 'Other' }] } } })
        expect(contentBriefAvailable()).toBe(false)

        vi.stubGlobal('window', { statuteSeoDrawer: {} })
        expect(contentBriefAvailable()).toBe(false)
    })
})

describe('content brief requests', () => {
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

    it('reads the latest brief', async () => {
        const fetchMock = stubFetch({ status: 'idle' })

        await expect(fetchContentBrief()).resolves.toEqual({ status: 'idle' })
        expect(fetchMock.mock.calls[0][0]).toBe('/wp-json/statute-seo/v1/content-brief')
    })

    it('starts a brief with the keyword and country', async () => {
        const fetchMock = stubFetch({ status: 'pending' }, 202)

        await startContentBrief('trail shoes', 'GB')

        const [url, options] = fetchMock.mock.calls[0]
        expect(url).toBe('/wp-json/statute-seo/v1/content-brief')
        expect(options.method).toBe('POST')
        expect(JSON.parse(options.body)).toEqual({ keyword: 'trail shoes', country: 'GB' })
        expect(options.headers['X-WP-Nonce']).toBe('n')
    })

    it('throws the not configured answer so the panel can show its notice', async () => {
        stubFetch({ code: 'serp_not_configured', message: 'Not configured' }, 503)

        const error = await startContentBrief('shoes', 'US').catch((err) => err)
        expect(error.status).toBe(503)
        expect(isSerpNotConfigured(error)).toBe(true)
    })

    it('creates the draft', async () => {
        const fetchMock = stubFetch({ post_id: 7, edit_url: 'https://site.test/wp-admin/post.php?post=7&action=edit' }, 201)

        await expect(createContentBriefDraft()).resolves.toMatchObject({ post_id: 7 })
        const [url, options] = fetchMock.mock.calls[0]
        expect(url).toBe('/wp-json/statute-seo/v1/content-brief/draft')
        expect(options.method).toBe('POST')
    })
})
