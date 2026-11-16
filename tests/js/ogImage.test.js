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

const READY = { status: 'ready', url: 'https://cloud.test/a.jpg', background: 'featured', template: 'minimal' }

describe('social image api', () => {
    beforeEach(() => vi.unstubAllGlobals())
    afterEach(() => vi.unstubAllGlobals())

    it('posts the post id, background and template and returns the preview', async () => {
        const fetch = respond([200, READY])
        const api = await loadApi(fetch)

        await expect(api.previewOgImage(5, 'featured', 'minimal')).resolves.toEqual(READY)
        const [url, options] = fetch.mock.calls[0]
        expect(url).toBe('/wp-json/statute-seo/v1/ai/og-image')
        expect(options.method).toBe('POST')
        expect(JSON.parse(options.body)).toEqual({ post_id: 5, background: 'featured', template: 'minimal' })
        expect(options.headers['X-WP-Nonce']).toBe('n1')
    })

    it('returns a queued render without an image', async () => {
        const queued = { status: 'queued', job_id: 'j-1', eta_seconds: 5 }
        const api = await loadApi(respond([200, queued]))

        await expect(api.previewOgImage(5, 'plain', 'gradient')).resolves.toEqual(queued)
    })

    it('throws when neither an image nor a queued render came back', async () => {
        const api = await loadApi(respond([200, { status: 'ready' }]))

        await expect(api.previewOgImage(5, 'plain', 'gradient')).rejects.toThrow('Statute Cloud did not return an image.')
    })

    it('throws the mapped cloud error so the Connect dialog can open', async () => {
        const body = { code: 'not_connected', message: 'Connect', cta: 'connect' }
        const api = await loadApi(respond([409, body]))

        const error = await api.previewOgImage(5, 'plain', 'gradient').catch((err) => err)
        expect(error.status).toBe(409)
        expect(error.payload).toEqual(body)
    })

    it('reads the state of a post', async () => {
        const fetch = respond([200, { render: null, background: 'plain' }])
        const api = await loadApi(fetch)

        await api.fetchOgImageState(5)
        expect(fetch.mock.calls[0][0]).toBe('/wp-json/statute-seo/v1/ai/og-image?post_id=5')
    })

    it('posts the post id to make an AI background', async () => {
        const fetch = respond([200, { attachment_id: 9, url: 'https://site.test/bg.jpg' }])
        const api = await loadApi(fetch)

        await expect(api.makeOgBackground(5)).resolves.toEqual({ attachment_id: 9, url: 'https://site.test/bg.jpg' })
        expect(fetch.mock.calls[0][0]).toBe('/wp-json/statute-seo/v1/ai/og-image/background')
        expect(JSON.parse(fetch.mock.calls[0][1].body)).toEqual({ post_id: 5 })
    })

    it('takes over the saved image fields except those the user is editing', async () => {
        const { savedFieldUpdates } = await loadApi(respond([200, {}]))
        const fields = {
            _statute_seo_facebook_image: 'https://site.test/new.jpg',
            _statute_seo_facebook_image_id: '77',
            _statute_seo_twitter_image: 'https://site.test/mine.jpg',
            _statute_seo_twitter_image_id: '12',
            _statute_seo_title: 'not an image field',
        }

        expect(savedFieldUpdates(fields, ['_statute_seo_twitter_image', '_statute_seo_twitter_image_id'])).toEqual({
            _statute_seo_facebook_image: 'https://site.test/new.jpg',
            _statute_seo_facebook_image_id: '77',
        })
        expect(savedFieldUpdates(undefined, [])).toEqual({})
    })

    it('saves only the five default fields', async () => {
        const fetch = respond([200, { template: 'minimal' }])
        const api = await loadApi(fetch)

        await api.saveOgImageDefaults({ template: 'minimal', primary_color: '#000000', secondary_color: '', logo_source: 'none', logo_url: '', can_edit: true })
        expect(JSON.parse(fetch.mock.calls[0][1].body)).toEqual({ template: 'minimal', primary_color: '#000000', secondary_color: '', logo_source: 'none', logo_url: '' })
    })

    it('uses and discards the preview of a post', async () => {
        const fetch = respond([200, { status: 'ready', attachment_id: 7, url: 'https://site.test/a.jpg', applied: ['facebook', 'twitter'] }], [200, { discarded: true }])
        const api = await loadApi(fetch)

        await expect(api.useOgImage(5)).resolves.toMatchObject({ attachment_id: 7, applied: ['facebook', 'twitter'] })
        await expect(api.discardOgImage(5)).resolves.toEqual({ discarded: true })
        expect(fetch.mock.calls[0][0]).toBe('/wp-json/statute-seo/v1/ai/og-image/use')
        expect(fetch.mock.calls[1][0]).toBe('/wp-json/statute-seo/v1/ai/og-image/discard')
        expect(fetch.mock.calls.map(([, options]) => JSON.parse(options.body))).toEqual([{ post_id: 5 }, { post_id: 5 }])
    })

    it('starts a background at overlay over an image, else at the site template', async () => {
        const { defaultTemplate } = await loadApi(respond([200, {}]))

        expect(defaultTemplate(true, 'minimal')).toBe('overlay')
        expect(defaultTemplate(false, 'minimal')).toBe('minimal')
    })

    it('finds the images the user set themselves, saved or being edited', async () => {
        const { ownImageNetworks } = await loadApi(respond([200, {}]))
        const fields = { _statute_seo_facebook_image: 'https://site.test/mine.jpg', _statute_seo_twitter_image: '' }

        expect(ownImageNetworks(['twitter'], fields, [])).toEqual(['twitter'])
        expect(ownImageNetworks([], fields, ['_statute_seo_facebook_image'])).toEqual(['facebook'])
        expect(ownImageNetworks(['twitter'], fields, ['_statute_seo_twitter_image']), 'A cleared unsaved field is not an image to keep.').toEqual([])
        expect(ownImageNetworks(undefined, fields, [])).toEqual([])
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
