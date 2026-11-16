/**
 * Tests for the article wizard controller against fake Statute Cloud streams.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { initialRunState } from '@/js/writing/createWritingRun'
import { readStream } from '@/js/writing/streamClient'
import { initialWizardState, toggleSource } from '@/js/writing/wizard/articleWizard'
import { createArticleWizardController, researchNotice, writeStatusAfter } from '@/js/writing/wizard/articleWizardController'
import { outlineFrom } from '@/js/writing/wizard/outline'
import { chunkBytes, fakeFetch, sseBytes } from './fixtures/fakeStream'

const TICKET = { ticket: 'tkt', stream_url: 'https://api.test/v1/write/stream', run_id: 'run-1', reserved_credits: 3 }

/**
 * Events of a JSON step that streams an object.
 *
 * @param {Object} value   Object the step writes.
 * @param {number} credits Credits charged.
 * @param {Array}  [before] Events before the text.
 * @returns {Array} Events.
 */
function jsonEvents(value, credits, before = []) {
    const text = '```json\n' + JSON.stringify(value) + '\n```'
    return [
        ...before,
        { event: 'delta', data: { text: text.slice(0, 9) } },
        { event: 'delta', data: { text: text.slice(9) } },
        { event: 'done', data: { words: 20, credits_charged: credits, credit_balance: 50 } },
    ]
}

/**
 * A controller whose runs stream the given events, one list per run.
 *
 * @param {Array[]} runs  Events of each run, in order.
 * @param {Object}  [overrides] `state`, `api`, `editor`, `generateImages`, `sideloadImage`.
 * @returns {Object} Controller, state and spies.
 */
function setup(runs, overrides = {}) {
    let call = 0
    const state = overrides.state || initialWizardState()
    state.brief.keyword = 'trail shoes'
    const api = {
        requestTicket: vi.fn(async () => TICKET),
        completeRun: vi.fn(async () => ({ id: 1 })),
        startJob: vi.fn(),
        pollJob: vi.fn(),
        ...(overrides.api || {}),
    }
    const editor = {
        appendHtml: vi.fn(),
        setTitle: vi.fn(),
        setSlug: vi.fn(),
        saveDraft: vi.fn(async () => {}),
        insertFaq: vi.fn(() => true),
        saveSeo: vi.fn(async () => 82),
        setFeaturedImage: vi.fn(() => true),
        insertAfterHeading: vi.fn(() => true),
        ...(overrides.editor || {}),
    }
    const runState = initialRunState()
    const controller = createArticleWizardController({
        state,
        runState,
        api,
        readStream: (options) => readStream({ ...options, fetchImpl: fakeFetch(chunkBytes(sseBytes(runs[Math.min(call++, runs.length - 1)]), 5)) }),
        editor,
        post: { postId: 7 },
        generateImages: overrides.generateImages || vi.fn(async () => ({})),
        sideloadImage: overrides.sideloadImage || vi.fn(async () => ({})),
    })
    return { controller, state, runState, api, editor }
}

const SOURCES = {
    keyword: 'trail shoes',
    country: 'US',
    sources: [
        { id: 1, rank: 1, url: 'https://a.test/1', title: 'A', domain: 'a.test', description: 'About A' },
        { id: 2, rank: 2, url: 'https://b.test/2', title: 'B', domain: 'b.test', description: 'About B' },
    ],
    questions: ['Are trail shoes waterproof?'],
    related_searches: [],
    typical_words: 1700,
}

describe('article wizard controller', () => {
    it('keeps the research sources and summary', async () => {
        const { controller, state, api } = setup([
            jsonEvents({ topics: [{ topic: 'Grip', sources: [1] }], gaps: ['Price'], questions: ['How long do they last?'] }, 3, [{ event: 'sources', data: SOURCES }]),
        ])

        await controller.research()

        expect(state.research.sources.map((source) => source.id)).toEqual([1, 2])
        expect(state.research.questions).toEqual(['Are trail shoes waterproof?'])
        expect(state.research.typicalWords).toBe(1700)
        expect(state.research.summary.gaps).toEqual(['Price'])
        expect(state.credits).toBe(3)
        expect(api.requestTicket.mock.calls[0][0]).toMatchObject({ action: 'article.research', tier: 'standard', kind: 'article' })
        // The research run's history entry keeps the sources it found.
        expect(api.completeRun.mock.calls[0][0].sources).toHaveLength(2)
    })

    it('goes on without research when search research is not set up on Statute Cloud', async () => {
        const refused = Object.assign(new Error('Search is not configured.'), { status: 503, payload: { code: 'serp_not_configured', message: 'Search is not configured.' } })
        const { controller, state } = setup([[]], { api: { requestTicket: vi.fn(async () => { throw refused }) } })

        await controller.research()

        expect(state.research).toBeNull()
        expect(state.researchSkipped).toBe(researchNotice('serp_not_configured'))
    })

    it('goes on without research when the stream reports a research error', async () => {
        const { controller, state } = setup([[{ event: 'error', data: { code: 'research_empty', message: 'Nothing', refunded: true } }]])

        await controller.research()

        expect(state.researchSkipped).toBe(researchNotice('research_empty'))
    })

    it('lets the user retry other research failures, and still allows going on', async () => {
        const { controller, state } = setup([[{ event: 'error', data: { code: 'provider_error', message: 'Broke', refunded: true } }]])

        await expect(controller.research()).rejects.toThrow('Broke')
        expect(state.researchSkipped).not.toBe('')
    })

    it('fills titles and an outline, with the ticked research only', async () => {
        const { controller, state, api } = setup([
            jsonEvents({ topics: [], gaps: [], questions: [] }, 3, [{ event: 'sources', data: SOURCES }]),
            jsonEvents({ titles: ['One', 'Two'] }, 1),
            jsonEvents({ sections: [{ heading: 'Fit', subheadings: ['Toe box'] }, { heading: 'Grip' }] }, 1),
        ])
        await controller.research()
        toggleSource(state, 2)

        await controller.titles()
        expect(state.titles).toEqual(['One', 'Two'])
        expect(state.title).toBe('One')
        const research = api.requestTicket.mock.calls[1][0].input.research
        expect(research).toContain('https://a.test/1')
        expect(research).not.toContain('https://b.test/2')

        await controller.outline()
        expect(state.outline.map((section) => section.heading)).toEqual(['Fit', 'Grip'])
        expect(api.requestTicket.mock.calls[2][0].input).toMatchObject({ title: 'One', target_words: 1500 })
    })

    it('reports an answer it cannot read', async () => {
        const { controller } = setup([[{ event: 'delta', data: { text: 'Sorry, no.' } }, { event: 'done', data: { words: 2, credits_charged: 1, credit_balance: 1 } }]])

        await expect(controller.titles()).rejects.toMatchObject({ code: 'unreadable' })
    })

    it('writes each section into the editor, saves the draft and the history with headings and sources', async () => {
        const state = initialWizardState()
        state.title = 'Best trail shoes'
        state.outline = outlineFrom([{ heading: 'Fit' }, { heading: 'Grip' }])
        state.research = { sources: [{ id: 1, url: 'https://a.test/1', title: 'A' }, { id: 2, url: 'https://b.test/2', title: 'B' }], questions: [], summary: { topics: [], gaps: [], questions: [] } }
        state.excludedSources = [2]
        const { controller, api, editor } = setup([[
            { event: 'meta', data: { run_id: 'run-9', tier: 'premium', model_family: 'claude' } },
            { event: 'section', data: { index: 0, total: 2, heading: 'Fit', subheadings: [], brief: false, target_words: 700 } },
            { event: 'delta', data: { text: '<p>Snug fit.</p>' } },
            { event: 'usage', data: { words: 2, credits: 1, section: 0 } },
            { event: 'section', data: { index: 1, total: 2, heading: 'Grip', subheadings: [], brief: false, target_words: 700 } },
            { event: 'delta', data: { text: '<p>Good grip.</p>' } },
            { event: 'done', data: { words: 4, credits_charged: 2, credit_balance: 40 } },
        ]], { state })

        await controller.write()

        expect(editor.setTitle).toHaveBeenCalledWith('Best trail shoes')
        expect(editor.appendHtml.mock.calls.map((args) => args[0])).toEqual(['<h2>Fit</h2>\n<p>Snug fit.</p>', '<h2>Grip</h2>\n<p>Good grip.</p>'])
        expect(state.writeStatus).toBe('done')
        expect(state.words).toBe(4)
        expect(state.credits).toBe(2)
        expect(editor.saveDraft).toHaveBeenCalledOnce()
        const saved = api.completeRun.mock.calls[0][0]
        expect(saved.output).toBe('<h2>Fit</h2>\n<p>Snug fit.</p>\n<h2>Grip</h2>\n<p>Good grip.</p>')
        expect(saved.sources).toEqual([{ url: 'https://a.test/1', title: 'A' }])
        expect(saved).toMatchObject({ kind: 'article', tool: 'article-section', status: 'done' })
    })

    it('keeps what was written when the stream breaks, and continues from the next section', async () => {
        const state = initialWizardState()
        state.title = 'T'
        state.outline = outlineFrom([{ heading: 'Fit' }, { heading: 'Grip' }, { heading: 'Price' }])
        const { controller, api, editor } = setup([
            [
                { event: 'section', data: { index: 0, heading: 'Fit' } },
                { event: 'delta', data: { text: '<p>Snug.</p>' } },
                { event: 'section', data: { index: 1, heading: 'Grip' } },
                { event: 'delta', data: { text: '<p>Half' } },
                { event: 'error', data: { code: 'provider_error', message: 'Broke', refunded: false, words: 3, credits_charged: 1 } },
            ],
            [
                { event: 'section', data: { index: 2, heading: 'Price' } },
                { event: 'delta', data: { text: '<p>Cheap.</p>' } },
                { event: 'done', data: { words: 1, credits_charged: 1, credit_balance: 3 } },
            ],
        ], { state })

        await controller.write()
        expect(state.writeStatus).toBe('interrupted')
        expect(state.written.map((section) => section.index)).toEqual([0, 1])
        expect(editor.saveDraft).toHaveBeenCalledOnce()

        await controller.write(true)
        expect(api.requestTicket.mock.calls[1][0].input).toMatchObject({ start_at: 2, written: '<h2>Fit</h2>\n<p>Snug.</p>\n<h2>Grip</h2>\n<p>Half' })
        expect(editor.setTitle).toHaveBeenCalledOnce()
        expect(state.writeStatus).toBe('done')
        expect(state.written.map((section) => section.index)).toEqual([0, 1, 2])
        expect(editor.appendHtml).toHaveBeenCalledTimes(3)
    })

    it('fills the SEO fields, saves the slug and reads the score', async () => {
        const state = initialWizardState()
        state.title = 'T'
        state.written = [{ index: 0, heading: 'Fit', html: '<h2>Fit</h2><p>x</p>' }]
        const { controller, editor } = setup([jsonEvents({ title: 'SEO T', description: 'D', focus_keyword: 'trail shoes', keywords: ['Trail Shoes', 'grip'], slug: 'trail-shoes' }, 1)], { state })

        await controller.seo()

        expect(editor.setSlug).toHaveBeenCalledWith('trail-shoes')
        expect(editor.saveDraft).toHaveBeenCalledWith({ slug: 'trail-shoes' })
        expect(editor.saveSeo).toHaveBeenCalledWith({ title: 'SEO T', description: 'D', keywords: ['trail shoes', 'grip'] })
        expect(state.score).toBe(82)
        expect(state.extras.seo).toBe('done')
    })

    it('inserts the FAQ from the questions searchers ask, and saves', async () => {
        const state = initialWizardState()
        state.title = 'T'
        state.research = { sources: [], questions: ['Waterproof?'], summary: { topics: [], gaps: [], questions: [] } }
        const { controller, api, editor } = setup([jsonEvents({ faqs: [{ question: 'Waterproof?', answer: 'Some are.' }] }, 1)], { state })

        await controller.faq()

        expect(api.requestTicket.mock.calls[0][0].input.questions).toEqual(['Waterproof?'])
        expect(editor.insertFaq).toHaveBeenCalledWith([{ question: 'Waterproof?', answer: 'Some are.' }])
        expect(editor.saveDraft).toHaveBeenCalledOnce()
        expect(state.extras.faq).toBe('done')
    })

    it('marks a failed FAQ for another try', async () => {
        const { controller, state } = setup([jsonEvents({ faqs: [] }, 1)])
        state.title = 'T'

        await expect(controller.faq()).rejects.toThrow()
        expect(state.extras.faq).toBe('failed')
    })

    it('skips images while the AI images routes are not available', async () => {
        const notImplemented = Object.assign(new Error('Not yet'), { status: 501, payload: { code: 'images_unavailable' } })
        const generateImages = vi.fn(async () => { throw notImplemented })
        const { controller, state } = setup([[]], { generateImages })
        state.brief.imageCount = 2

        await controller.images()

        expect(generateImages).toHaveBeenCalledTimes(1)
        expect(state.extras.images).toBe('unavailable')
        expect(state.images).toEqual([])
    })

    it('generates options for the featured and section images, then places only the picked ones', async () => {
        const option = (id) => ({ id, url: `https://api.test/i/${id}`, alt: `Alt ${id}` })
        const generateImages = vi.fn(async ({ context }) => {
            const name = context.section_heading || context.title
            return { images: [option(`${name}-1`), option(`${name}-2`)], prompt_used: `A scene about ${name}` }
        })
        const sideloadImage = vi.fn(async ({ url }) => ({ id: url.endsWith('Trail shoes-2') ? 40 : 41, url: 'https://example.com/a.jpg', alt: 'Alt' }))
        const { controller, state, editor } = setup([[]], { generateImages, sideloadImage })
        state.title = 'Trail shoes'
        state.brief.keyword = 'trail shoes'
        state.brief.featuredImage = true
        state.brief.imageCount = 1
        state.brief.imageStyle = 'watercolour'
        state.brief.imageAspectRatio = '4:3'
        state.brief.imageMode = 'poster'
        state.written = [{ index: 0, heading: 'Fit', html: '<p>Snug</p>' }, { index: 1, heading: 'Grip', html: '' }]

        await controller.images()

        expect(generateImages).toHaveBeenCalledTimes(2)
        expect(generateImages).toHaveBeenCalledWith({
            post_id: 7,
            context: { title: 'Trail shoes', focus_keyword: 'trail shoes', excerpt: 'Snug' },
            mode: 'poster',
            style: 'watercolour',
            aspect_ratio: '4:3',
            count: 1,
        })
        expect(generateImages).toHaveBeenCalledWith(expect.objectContaining({ context: { title: 'Trail shoes', section_heading: 'Fit', section_text: 'Snug' }, mode: 'scene' }))
        expect(state.images.map((slot) => [slot.key, slot.status])).toEqual([['featured', 'ready'], ['section-0', 'ready']])
        expect(state.images[0].promptUsed).toBe('A scene about Trail shoes')
        expect(state.extras.images).toBe('done')
        expect(sideloadImage).not.toHaveBeenCalled()

        await controller.useImage('featured', 'Trail shoes-2')
        expect(sideloadImage).toHaveBeenCalledTimes(1)
        expect(sideloadImage).toHaveBeenCalledWith({ url: 'https://api.test/i/Trail shoes-2', alt: 'Alt Trail shoes-2', title: 'Trail shoes', prompt: 'A scene about Trail shoes', post_id: 7 })
        expect(editor.setFeaturedImage).toHaveBeenCalledWith(40)
        expect(state.images[0].status).toBe('added')

        await controller.useImage('section-0', 'Fit-1')
        expect(sideloadImage).toHaveBeenLastCalledWith(expect.objectContaining({ title: 'Fit', prompt: 'A scene about Fit' }))
        expect(editor.insertAfterHeading).toHaveBeenCalledWith('Fit', expect.stringContaining('wp-image-41'))
        expect(editor.saveDraft).toHaveBeenCalledTimes(2)
    })

    it('draws an edited prompt used exactly on Try again, and asks from the article when it is unchanged', async () => {
        const generateImages = vi.fn()
            .mockResolvedValueOnce({ images: [{ id: 'a', url: 'https://api.test/a' }], prompt_used: 'A raised bed being watered' })
            .mockResolvedValueOnce({ images: [{ id: 'b', url: 'https://api.test/b' }], prompt_used: 'A watering can by a raised bed' })
            .mockResolvedValueOnce({ images: [{ id: 'c', url: 'https://api.test/c' }], prompt_used: 'A raised bed at dawn, exactly' })
        const { controller, state } = setup([[]], { generateImages })
        state.title = 'Watering a raised bed'
        state.brief.featuredImage = true

        await controller.images()
        await controller.anotherImage('featured')
        expect(generateImages.mock.calls[1][0]).not.toHaveProperty('exact')
        expect(state.images[0].editedPrompt).toBe('A watering can by a raised bed')

        state.images[0].editedPrompt = ' A raised bed at dawn '
        await controller.anotherImage('featured')
        expect(generateImages.mock.calls[2][0]).toMatchObject({ prompt: 'A raised bed at dawn', exact: true, context: { title: 'Watering a raised bed' } })
        expect(state.images[0].options.map((option) => option.promptUsed)).toEqual(['A raised bed being watered', 'A watering can by a raised bed', 'A raised bed at dawn, exactly'])
    })

    it('skips an image and retries only the images that failed', async () => {
        const failure = Object.assign(new Error('Busy'), { status: 503, payload: { code: 'provider_unavailable' } })
        const generateImages = vi.fn()
            .mockResolvedValueOnce({ images: [{ id: 'a', url: 'https://api.test/a' }] })
            .mockRejectedValueOnce(failure)
            .mockResolvedValueOnce({ images: [{ id: 'b', url: 'https://api.test/b' }] })
        const { controller, state } = setup([[]], { generateImages })
        state.title = 'Trail shoes'
        state.brief.featuredImage = true
        state.brief.imageCount = 1
        state.written = [{ index: 0, heading: 'Fit', html: '' }]

        await controller.images()
        expect(state.extras.images).toBe('failed')
        expect(state.images[1].message).toBe('Busy')

        controller.skipImage('featured')
        await controller.images()
        expect(generateImages).toHaveBeenCalledTimes(3)
        expect(state.images.map((slot) => slot.status)).toEqual(['skipped', 'ready'])
        expect(state.extras.images).toBe('done')
    })

    it('makes another option on Try again and counts the credits of every image', async () => {
        const failure = Object.assign(new Error('Busy'), { status: 503, payload: { code: 'provider_unavailable' } })
        const generateImages = vi.fn()
            .mockResolvedValueOnce({ images: [{ id: 'a', url: 'https://api.test/a' }], credits_charged: 2 })
            .mockResolvedValueOnce({ images: [{ id: 'b', url: 'https://api.test/b' }], credits_charged: 2 })
            .mockRejectedValueOnce(failure)
        const { controller, state } = setup([[]], { generateImages })
        state.title = 'Trail shoes'
        state.brief.featuredImage = true

        await controller.images()
        await controller.anotherImage('featured')

        expect(state.images[0].options.map((option) => option.id)).toEqual(['a', 'b'])
        expect(state.images[0].status).toBe('ready')
        expect(state.credits).toBe(4)

        // A failed extra option keeps the options already made.
        await controller.anotherImage('featured')
        expect(state.images[0].status).toBe('ready')
        expect(state.images[0].options).toHaveLength(2)
        expect(state.images[0].message).toBe('Busy')
    })

    it('adds a Sources section once, with the ticked sources', async () => {
        const state = initialWizardState()
        state.research = { sources: [{ id: 1, url: 'https://a.test/?a=1&b=2', title: 'A <b>' }, { id: 2, url: 'https://b.test', title: 'B' }], questions: [], summary: { topics: [], gaps: [], questions: [] } }
        state.excludedSources = [2]
        const { controller, editor } = setup([[]], { state })

        await controller.insertSources()
        await controller.insertSources()

        expect(editor.appendHtml).toHaveBeenCalledOnce()
        expect(editor.appendHtml.mock.calls[0][0]).toBe('<h2>Sources</h2>\n<ul><li><a href="https://a.test/?a=1&amp;b=2">A &lt;b&gt;</a></li></ul>')
        expect(editor.saveDraft).toHaveBeenCalledOnce()
    })

    it('keeps paid research sources when the summary cannot be read', async () => {
        const { controller, state } = setup([[
            { event: 'sources', data: SOURCES },
            { event: 'delta', data: { text: 'not json' } },
            { event: 'done', data: { words: 2, credits_charged: 3, credit_balance: 1 } },
        ]])

        await controller.research()

        expect(state.research.sources).toHaveLength(2)
        expect(state.research.summary).toEqual({ topics: [], gaps: [], questions: [] })
    })

    it('treats a run that ended before the last section as stopped, and an early stop as no failure', () => {
        expect(writeStatusAfter('done', 2, true)).toBe('stopped')
        expect(writeStatusAfter('done', 3, false)).toBe('done')
        expect(writeStatusAfter('done', 0, true)).toBe('failed')
        expect(writeStatusAfter('stopped', 0, true)).toBe('idle')
        expect(writeStatusAfter('interrupted', 1, true)).toBe('interrupted')
        expect(writeStatusAfter('stopped', 1, true)).toBe('stopped')
    })
})
