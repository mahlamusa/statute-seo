/**
 * Tests for the internal link suggestions REST helpers and tool registration.
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

/**
 * Import fresh modules against a stubbed window and fetch.
 *
 * @param {Function} fetchImpl fetch stub.
 * @returns {Promise<Object>} The api module.
 */
async function loadApi(fetchImpl) {
    vi.resetModules()
    vi.stubGlobal('window', { statuteSeoConfig: { restUrl: '/wp-json/statute-seo/v1/', nonce: 'n1', cloud: { context: {}, tools: [] } } })
    vi.stubGlobal('fetch', fetchImpl)
    return import('@/js/internal-links/api')
}

/**
 * A fetch stub answering with one JSON body.
 *
 * @param {number} status HTTP status.
 * @param {Object} body   JSON body.
 * @returns {Function} Mocked fetch.
 */
function respond(status, body) {
    return vi.fn(async () => ({ ok: status < 400, status, json: async () => body }))
}

describe('internal link suggestions api', () => {
    beforeEach(() => vi.unstubAllGlobals())
    afterEach(() => vi.unstubAllGlobals())

    it('asks for suggestions with the post id and force flag', async () => {
        const fetch = respond(202, { status: 'pending', hash: 'abc', suggestions: [] })
        const api = await loadApi(fetch)

        const status = await api.requestSuggestions(5, true)

        expect(status.hash).toBe('abc')
        const [url, options] = fetch.mock.calls[0]
        expect(url).toBe('/wp-json/statute-seo/v1/ai/internal-links')
        expect(options.method).toBe('POST')
        expect(JSON.parse(options.body)).toEqual({ post_id: 5, force: true })
        expect(options.headers['X-WP-Nonce']).toBe('n1')
    })

    it('polls by hash and reads the latest list without one', async () => {
        const fetch = respond(200, { status: 'completed', suggestions: [] })
        const api = await loadApi(fetch)

        await api.fetchSuggestions(5, 'abc')
        await api.fetchSuggestions(5)

        expect(fetch.mock.calls[0][0]).toBe('/wp-json/statute-seo/v1/ai/internal-links?post_id=5&hash=abc')
        expect(fetch.mock.calls[1][0]).toBe('/wp-json/statute-seo/v1/ai/internal-links?post_id=5')
    })

    it('sends only ids when inserting, undoing or dismissing', async () => {
        const fetch = respond(200, { inserted: true })
        const api = await loadApi(fetch)

        await api.insertSuggestion(5, 7)
        await api.dismissSuggestion(5, 8)
        await api.undoInsertedLink(5, 7)

        expect(fetch.mock.calls[0][0]).toBe('/wp-json/statute-seo/v1/ai/internal-links/insert')
        expect(JSON.parse(fetch.mock.calls[0][1].body)).toEqual({ post_id: 5, target_post_id: 7 })
        expect(fetch.mock.calls[1][0]).toBe('/wp-json/statute-seo/v1/ai/internal-links/dismiss')
        expect(JSON.parse(fetch.mock.calls[1][1].body)).toEqual({ post_id: 5, target_post_id: 8 })
        expect(fetch.mock.calls[2][0]).toBe('/wp-json/statute-seo/v1/ai/internal-links/undo')
        expect(fetch.mock.calls[2][1].method).toBe('POST')
        expect(JSON.parse(fetch.mock.calls[2][1].body)).toEqual({ post_id: 5, target_post_id: 7 })
    })

    it('recognises a cloud without the endpoint', async () => {
        const api = await loadApi(respond(501, { code: 'not_available', message: 'Not yet' }))

        const error = await api.requestSuggestions(5).catch((err) => err)

        expect(api.isNotAvailable(error)).toBe(true)
        expect(api.isNotAvailable(new Error('other'))).toBe(false)
    })

    it('formats confidence and drops a target from the list', async () => {
        const api = await loadApi(respond(200, {}))

        expect(api.confidencePercent(0.834)).toBe(83)
        expect(api.confidencePercent(4)).toBe(100)
        expect(api.confidencePercent(undefined)).toBe(null)
        expect(api.withoutTarget([{ target_post_id: 7 }, { target_post_id: 8 }], 7)).toEqual([{ target_post_id: 8 }])
    })

    it('decodes the HTML entities of rendered titles', async () => {
        const api = await loadApi(respond(200, {}))

        expect(api.decodeEntities('Slip &#038; Fall &#8211; What&#8217;s Next')).toBe('Slip & Fall – What’s Next')
        expect(api.decodeEntities('&lt;b&gt; &quot;Wills&quot; &#x27;Trusts&#X27;')).toBe('<b> "Wills" \'Trusts\'')
        expect(api.decodeEntities('&amp;lt; stays one level')).toBe('&lt; stays one level')
        expect(api.decodeEntities('&unknown; &#0; plain')).toBe('&unknown; &#0; plain')
        expect(api.decodeEntities(undefined)).toBe('')
    })
})

describe('internal link suggestions tool registration', () => {
    afterEach(() => vi.unstubAllGlobals())

    it('adds the component to the tool PHP listed', async () => {
        vi.resetModules()
        vi.stubGlobal('window', { statuteSeoConfig: { cloud: { context: {}, tools: [{ id: 'internal-links', label: 'Internal link suggestions', action: 'internal_links' }] } } })
        await import('@/js/cloud/tools/internal-links')
        const { getAiTools } = await import('@/js/cloud/aiTools')

        const tools = getAiTools()
        expect(tools).toHaveLength(1)
        expect(tools[0].id).toBe('internal-links')
        expect(tools[0].component).toBeTruthy()
        expect(typeof tools[0].component.__asyncLoader).toBe('function')
    })

    it('adds no tool when PHP left it out for the user', async () => {
        vi.resetModules()
        vi.stubGlobal('window', { statuteSeoConfig: { cloud: { context: {}, tools: [] } } })
        await import('@/js/cloud/tools/internal-links')
        const { getAiTools } = await import('@/js/cloud/aiTools')

        expect(getAiTools()).toHaveLength(0)
    })
})
