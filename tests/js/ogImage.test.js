/**
 * Tests for the social image REST helpers and tool registration.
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
    return import('@/js/og-image/api')
}

/**
 * A fetch stub answering with the given responses in turn.
 *
 * @param {Array<[number, Object]>} answers HTTP status and JSON body per call.
 * @returns {Function} Mocked fetch.
 */
function respond(...answers) {
    let call = 0
    return vi.fn(async () => {
        const [status, body] = answers[Math.min(call++, answers.length - 1)]
        return { ok: status < 400, status, json: async () => body }
    })
}

const READY = { status: 'ready', attachment_id: 7, url: 'https://site.test/a.png', width: 1200, height: 630 }

describe('social image api', () => {
    beforeEach(() => vi.unstubAllGlobals())
    afterEach(() => vi.unstubAllGlobals())

    it('posts the post id and returns the image', async () => {
        const fetch = respond([200, READY])
        const api = await loadApi(fetch)

        await expect(api.generateOgImage(5)).resolves.toEqual(READY)
        const [url, options] = fetch.mock.calls[0]
        expect(url).toBe('/wp-json/statute-seo/v1/ai/og-image')
        expect(options.method).toBe('POST')
        expect(JSON.parse(options.body)).toEqual({ post_id: 5 })
        expect(options.headers['X-WP-Nonce']).toBe('n1')
    })

    it('asks again after the wait while the cloud is still rendering', async () => {
        const fetch = respond([202, { status: 'rendering', retry_after: 10 }], [200, READY])
        const api = await loadApi(fetch)
        const wait = vi.fn(async () => {})

        await expect(api.generateOgImage(5, wait)).resolves.toEqual(READY)
        expect(fetch).toHaveBeenCalledTimes(2)
        expect(wait).toHaveBeenCalledWith(10000)
    })

    it('gives up after the last attempt', async () => {
        const fetch = respond([202, { status: 'rendering', retry_after: 10 }])
        const api = await loadApi(fetch)
        const wait = vi.fn(async () => {})

        await expect(api.generateOgImage(5, wait)).rejects.toThrow('still being generated')
        expect(fetch).toHaveBeenCalledTimes(api.MAX_ATTEMPTS)
        expect(wait).toHaveBeenCalledTimes(api.MAX_ATTEMPTS - 1)
    })

    it('throws the mapped cloud error so the upgrade dialog can open', async () => {
        const body = { code: 'plan_required', message: 'Upgrade', cta: 'upgrade', required_plan: 'starter' }
        const api = await loadApi(respond([426, body]))

        const error = await api.generateOgImage(5).catch((err) => err)
        expect(error.status).toBe(426)
        expect(error.payload).toEqual(body)
    })

    it('saves only the five default fields', async () => {
        const fetch = respond([200, { template: 'minimal' }])
        const api = await loadApi(fetch)

        await api.saveOgImageDefaults({ template: 'minimal', primary_color: '#000000', secondary_color: '', logo_source: 'none', logo_url: '', can_edit: true })
        expect(JSON.parse(fetch.mock.calls[0][1].body)).toEqual({ template: 'minimal', primary_color: '#000000', secondary_color: '', logo_source: 'none', logo_url: '' })
    })

    it('asks before replacing a different image the user chose', async () => {
        const { replacesChosenImage } = await loadApi(respond([200, {}]))

        expect(replacesChosenImage('', 'https://site.test/a.png')).toBe(false)
        expect(replacesChosenImage('https://site.test/a.png', 'https://site.test/a.png')).toBe(false)
        expect(replacesChosenImage('https://site.test/mine.jpg', 'https://site.test/a.png')).toBe(true)
    })
})

describe('social image tool registration', () => {
    beforeEach(() => vi.unstubAllGlobals())
    afterEach(() => vi.unstubAllGlobals())

    it('adds the settings component to the tool PHP registered', async () => {
        vi.resetModules()
        vi.stubGlobal('window', { statuteSeoConfig: { cloud: { context: {}, tools: [{ id: 'og-image', label: 'Social image', description: 'From PHP', action: 'og_image' }] } } })
        await import('@/js/cloud/tools/og-image')
        const { getAiTools } = await import('@/js/cloud/aiTools')

        const tools = getAiTools()
        expect(tools).toHaveLength(1)
        expect(tools[0]).toMatchObject({ id: 'og-image', action: 'og_image', icon: 'image', description: 'From PHP' })
        expect(tools[0].component).toBeTruthy()
    })

    it('adds no tool when PHP left it out for the user', async () => {
        vi.resetModules()
        vi.stubGlobal('window', { statuteSeoConfig: { cloud: { context: {}, tools: [] } } })
        await import('@/js/cloud/tools/og-image')
        const { getAiTools } = await import('@/js/cloud/aiTools')

        expect(getAiTools()).toHaveLength(0)
    })
})
