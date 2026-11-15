/**
 * Tests for the writing tools library, custom template forms and the product screen buttons.
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { buildLibrary, filterLibrary, firstProblem, initialValues, inputWordsOf, refineRequest, toolRunRequest } from '@/js/writing/toolLibrary'
import { emptyField, fieldNameFromLabel, formToTemplate, templateToForm, unknownPlaceholders } from '@/js/writing/templateForm'
import { factsText, productRunEstimate, productRunEstimates, productRunRequest } from '@/js/writing/product/productRuns'
import { createBlockFieldTarget, createClassicFieldTarget, currentProductName } from '@/js/writing/product/productFields'
import { createTemplate, deleteTemplate, listTemplates, listTools, productFacts, updateTemplate } from '@/js/writing/toolsApi'
import { fakeToolCatalogue } from './fixtures/fakeToolCatalogue'

const FACTS = { product_name: 'Trail boot', attributes: 'Colour: Red, Blue', categories: 'Shoes', price: 'USD 80', description: '', short_description: '' }

describe('buildLibrary and filterLibrary', () => {
    it('groups built-in tools and custom templates by category, templates marked custom', () => {
        const library = buildLibrary(fakeToolCatalogue(), { email: 'Email' })

        expect(library.map((category) => category.id)).toEqual(['product', 'blog', 'email'])
        expect(library[2].label).toBe('Email')
        const template = library[2].entries[0]
        expect(template).toMatchObject({ key: 'custom:12', kind: 'custom', tier: 'premium', voiceId: 'voice-1' })
        expect(library[0].entries[0]).toMatchObject({ key: 'tool:product_description', kind: 'tool', defaultWords: 250, maxWords: 600 })
    })

    it('leaves out empty categories and labels unknown ones from their ID', () => {
        const catalogue = { categories: [{ id: 'media', label: 'Media' }], tools: [], templates: [{ id: 1, name: 'X', category: 'press_kit', fields: [] }] }

        expect(buildLibrary(catalogue).map((category) => category.label)).toEqual(['Press kit'])
        expect(buildLibrary(null)).toEqual([])
    })

    it('searches names, descriptions and category labels', () => {
        const library = buildLibrary(fakeToolCatalogue())

        expect(filterLibrary(library, '').length).toBe(3)
        expect(filterLibrary(library, 'PERSUASIVE')[0].entries.map((entry) => entry.id)).toEqual(['product_description'])
        expect(filterLibrary(library, 'blog')[0].id).toBe('blog')
        expect(filterLibrary(library, 'nothing like this')).toEqual([])
    })
})

describe('tool forms and runs', () => {
    const library = buildLibrary(fakeToolCatalogue())
    const product = library[0].entries[0]
    const template = library[2].entries[0]

    it('prefills product fields from the facts, cut to the field length, and picks the first option of a required select', () => {
        expect(initialValues(product, FACTS)).toEqual({ product_name: 'Trail boot', attributes: 'Colour: Red, Blue', tone: 'fun' })
        expect(initialValues(product, { product_name: 'A very long product name' }).product_name).toBe('A very lon')
        expect(initialValues(product)).toEqual({ product_name: '', attributes: '', tone: 'fun' })
    })

    it('finds the first problem in field order', () => {
        expect(firstProblem(product, { product_name: '', tone: 'fun' })).toEqual({ field: 'product_name', problem: 'required' })
        expect(firstProblem(product, { product_name: 'x'.repeat(11), tone: 'fun' })).toEqual({ field: 'product_name', problem: 'too_long' })
        expect(firstProblem(product, { product_name: 'Boot', tone: 'angry' })).toEqual({ field: 'tone', problem: 'not_an_option' })
        expect(firstProblem(product, { product_name: 'Boot', tone: 'calm' })).toBeNull()
    })

    it('builds a tool run and a template run, with the words kept inside the tool range', () => {
        const run = toolRunRequest(product, { values: { product_name: ' Boot ', attributes: '', tone: 'calm' }, tier: 'premium', maxWords: 5000, voiceId: 'v', postId: 7 })

        expect(run).toEqual({
            action: 'tool',
            kind: 'tool',
            tool: 'product_description',
            tier: 'premium',
            language: 'auto',
            max_words: 600,
            post_id: 7,
            voice_id: 'v',
            input: { tool: 'product_description', fields: { product_name: 'Boot', tone: 'calm' } },
        })
        expect(toolRunRequest(product, { values: {}, tier: 'standard', maxWords: 10, voiceId: '', postId: 0 }).max_words).toBe(50)

        const custom = toolRunRequest(template, { values: { event: 'Launch' }, tier: 'standard', maxWords: 300, voiceId: '', postId: 0 })
        expect(custom).toMatchObject({ action: 'custom', kind: 'custom', tool: 'custom_12', input: { template_id: 12, fields: { event: 'Launch' } } })
        expect(custom.input).not.toHaveProperty('instructions')
    })

    it('runs the catalogue Freeform tool as the freeform action with its fields as the input', () => {
        const catalogue = { categories: [], tools: [{ id: 'freeform', action: 'freeform', category: 'other', name: 'Freeform', min_words: 20, max_words: 2000, default_words: 500, fields: [] }] }
        const freeform = buildLibrary(catalogue)[0].entries[0]
        freeform.fields = [{ name: 'prompt', label: 'Prompt', type: 'textarea', required: true, options: [] }, { name: 'context', label: 'Context', type: 'textarea', required: false, options: [] }]

        expect(toolRunRequest(freeform, { values: { prompt: 'Write a haiku', context: '' }, tier: 'standard', maxWords: 500, voiceId: '', postId: 0 })).toMatchObject({
            action: 'freeform',
            kind: 'tool',
            tool: 'freeform',
            max_words: 500,
            input: { prompt: 'Write a haiku' },
        })
    })

    it('makes the last result longer or shorter through a freeform rewrite that keeps the run details', () => {
        const previous = toolRunRequest(product, { values: { product_name: 'Boot', tone: 'fun' }, tier: 'premium', maxWords: 250, voiceId: 'v', postId: 7 })
        const output = Array.from({ length: 80 }, () => 'word').join(' ')

        const longer = refineRequest(previous, output, 'longer')
        expect(longer).toMatchObject({ action: 'freeform', kind: 'tool', tool: 'product_description', tier: 'premium', voice_id: 'v', post_id: 7, max_words: 160 })
        expect(longer.input.context).toBe(output)
        expect(longer.input.prompt).toMatch(/twice as long/)

        const shorter = refineRequest(previous, output, 'shorter')
        expect(shorter.max_words).toBe(40)
        expect(shorter.input.prompt).toMatch(/half as long/)
        expect(refineRequest(previous, 'Tiny.', 'shorter').max_words).toBe(20)
    })

    it('counts the words a form sends', () => {
        expect(inputWordsOf({ a: 'two words', b: 'three more words' })).toBe(5)
    })
})

describe('custom template form', () => {
    it('makes field names from labels', () => {
        expect(fieldNameFromLabel('Event name & date')).toBe('event_name_date')
        expect(fieldNameFromLabel('Café')).toBe('cafe')
        expect(fieldNameFromLabel('2nd guest')).toBe('f_2nd_guest')
    })

    it('finds placeholders that are not fields', () => {
        expect(unknownPlaceholders('Write {event} for {audience} and {event}.', [{ name: 'event' }])).toEqual(['audience'])
    })

    it('round-trips a template, with select options as one line', () => {
        const saved = {
            id: 3,
            name: 'Invite',
            category: 'email',
            description: 'D',
            instructions: 'Invite to {event}.',
            voice_id: '',
            tier: 'premium',
            fields: [{ name: 'mood', label: 'Mood', type: 'select', required: true, help: '', options: [{ value: 'warm', label: 'warm' }, { value: 'formal', label: 'formal' }] }],
        }
        const form = templateToForm(saved)
        expect(form.fields[0].options).toBe('warm, formal')

        form.fields.push({ ...emptyField(), label: 'Event date' }, emptyField())
        const body = formToTemplate(form)
        expect(body.fields.map((field) => field.name)).toEqual(['mood', 'event_date'])
        expect(body.fields[0].options).toEqual([{ value: 'warm', label: 'warm' }, { value: 'formal', label: 'formal' }])
        expect(body.fields[1].options).toEqual([])
        expect(body).not.toHaveProperty('id')
    })

    it('keeps option labels that differ from their values', () => {
        const form = templateToForm({ id: 1, name: 'T', fields: [{ name: 'size', label: 'Size', type: 'select', options: [{ value: 's', label: 'Small' }, { value: 'm', label: 'm' }] }] })
        expect(form.fields[0].options).toBe('s|Small, m')
        expect(formToTemplate(form).fields[0].options).toEqual([{ value: 's', label: 'Small' }, { value: 'm', label: 'm' }])
    })
})

describe('product buttons', () => {
    const library = buildLibrary(fakeToolCatalogue()).flatMap((category) => category.entries)

    it('Write uses the catalogue tool prefilled with the facts', () => {
        const run = productRunRequest({ button: 'write', field: 'description', facts: FACTS, text: '', library, tier: 'standard', postId: 9 })

        expect(run).toMatchObject({ action: 'tool', tool: 'product_description', post_id: 9, max_words: 250 })
        expect(run.input.fields.product_name).toBe('Trail boot')
    })

    it('Write falls back to a freeform request from the facts when Statute Cloud has no such tool', () => {
        const run = productRunRequest({ button: 'write', field: 'short_description', facts: FACTS, text: '', library, tier: 'premium', postId: 9 })

        expect(run).toMatchObject({ action: 'freeform', kind: 'tool', tool: 'short_description', tier: 'premium', max_words: 50 })
        expect(run.input.context).toContain('Product name: Trail boot')
        expect(run.input.context).not.toContain('Current description')
    })

    it('Improve and Shorten rewrite the current text, and need some', () => {
        const text = Array.from({ length: 100 }, () => 'word').join(' ')

        const improve = productRunRequest({ button: 'improve', field: 'description', facts: FACTS, text, library, tier: 'standard', postId: 9 })
        expect(improve).toMatchObject({ action: 'freeform', tool: 'product_improve', max_words: 130 })
        expect(improve.input.context).toBe(text)

        expect(productRunRequest({ button: 'shorten', field: 'description', facts: FACTS, text, library, tier: 'standard', postId: 9 }).max_words).toBe(50)
        expect(productRunRequest({ button: 'shorten', field: 'description', facts: FACTS, text: '  ', library, tier: 'standard', postId: 9 })).toBeNull()
    })

    // Writing prices as Statute Cloud reports them in the cloud context.
    const CONTEXT = {
        pricing: {
            writing: {
                tiers: {
                    standard: { words_per_credit: 100, input_words_per_credit: 50, minimum_credits: 1 },
                    premium: { words_per_credit: 25, input_words_per_credit: 50, minimum_credits: 2 },
                },
            },
        },
    }

    it('estimates each button from the request it would send, before it runs', () => {
        const text = Array.from({ length: 100 }, () => 'word').join(' ')
        const ranges = productRunEstimates({ field: 'description', facts: FACTS, text, library, tier: 'standard', postId: 9 }, CONTEXT)

        // Each range is the run's words out plus what it works on (the facts, or the text; the context of a freeform run).
        const max = (button, tier, outPerCredit) => {
            const run = productRunRequest({ button, field: 'description', facts: FACTS, text, library, tier, postId: 9 })
            return Math.ceil(run.max_words / outPerCredit + inputWordsOf(run.input.fields || { context: run.input.context }) / 50)
        }
        expect(ranges.write).toEqual({ min: 1, max: max('write', 'standard', 100) })
        expect(ranges.improve).toEqual({ min: 1, max: max('improve', 'standard', 100) })
        expect(ranges.shorten).toEqual({ min: 1, max: max('shorten', 'standard', 100) })
        // Shorten: 50 words out is one credit, and the 100 words of text are two more.
        expect(ranges.shorten).toEqual({ min: 1, max: 3 })

        const premium = productRunEstimates({ field: 'description', facts: FACTS, text, library, tier: 'premium', postId: 9 }, CONTEXT)
        expect(premium.shorten).toEqual({ min: 2, max: max('shorten', 'premium', 25) })
    })

    it('has no estimate without text to work on or without prices', () => {
        const empty = productRunEstimates({ field: 'description', facts: FACTS, text: '', library, tier: 'standard', postId: 9 }, CONTEXT)
        expect(empty.improve).toBeNull()
        expect(empty.shorten).toBeNull()
        expect(empty.write).not.toBeNull()

        const unpriced = productRunEstimates({ field: 'description', facts: FACTS, text: 'Some text', library, tier: 'standard', postId: 9 }, { pricing: { writing: null } })
        expect(unpriced).toEqual({ write: null, improve: null, shorten: null })
        expect(productRunEstimate(null, CONTEXT)).toBeNull()
    })

    it('lists only the known facts as context', () => {
        expect(factsText({ product_name: 'Boot', price: '', other: 'x' })).toBe('Product name: Boot')
    })
})

describe('product field targets', () => {
    it('reads, replaces and appends to a TinyMCE field as one undo step each', () => {
        let content = '<p>Old text</p>'
        const editor = {
            isHidden: () => false,
            getContent: () => content,
            setContent: vi.fn((html) => { content = html }),
            save: vi.fn(),
            undoManager: { transact: vi.fn((fn) => fn()) },
        }
        const textarea = { value: '', dispatchEvent: vi.fn() }
        const target = createClassicFieldTarget({ tinymce: { get: (id) => (id === 'excerpt' ? editor : null) }, textarea, editorId: 'excerpt' })

        expect(target.getText()).toBe('Old text')
        target.replaceAll('<p>New</p>')
        expect(content).toBe('<p>New</p>')
        target.append('<ul><li>A</li></ul>')
        expect(content).toBe('<p>New</p><ul><li>A</li></ul>')
        expect(editor.undoManager.transact).toHaveBeenCalledTimes(2)
        expect(editor.save).toHaveBeenCalledTimes(2)
    })

    it('works on the textarea when the Text tab shows', () => {
        const textarea = { value: 'Plain', dispatchEvent: vi.fn() }
        const target = createClassicFieldTarget({ tinymce: { get: () => ({ isHidden: () => true }) }, textarea, editorId: 'content' })

        target.append('<p>More</p>')
        expect(textarea.value).toBe('Plain\n\n<p>More</p>')
        target.replaceAll('<p>Only</p>')
        expect(textarea.value).toBe('<p>Only</p>')
    })

    it('replaces all blocks in one call, or appends blocks, in the block editor', () => {
        const dispatch = { replaceBlocks: vi.fn(), insertBlocks: vi.fn() }
        const select = { getBlocks: () => [{ clientId: 'a', html: '<p>One</p>' }, { clientId: 'b', html: '<p>Two</p>' }], getBlockCount: () => 2 }
        const blocks = { rawHandler: ({ HTML }) => [{ name: 'core/paragraph', HTML }], createBlock: vi.fn(), getBlockContent: (block) => block.html }
        const target = createBlockFieldTarget({ data: { select: () => select, dispatch: () => dispatch }, blocks })

        expect(target.getText()).toBe('One\n\nTwo')
        target.replaceAll('<p>New</p>')
        expect(dispatch.replaceBlocks).toHaveBeenCalledWith(['a', 'b'], [{ name: 'core/paragraph', HTML: '<p>New</p>' }])
        target.append('<p>End</p>')
        expect(dispatch.insertBlocks).toHaveBeenCalledWith([{ name: 'core/paragraph', HTML: '<p>End</p>' }], 2)
    })

    it('reads the product name from the classic title, else the block editor', () => {
        expect(currentProductName({ document: { getElementById: () => ({ value: 'Boot' }) } })).toBe('Boot')
        const wp = { data: { select: () => ({ getEditedPostAttribute: () => 'Block boot' }) } }
        expect(currentProductName({ document: { getElementById: () => null }, wp })).toBe('Block boot')
        expect(currentProductName({})).toBe('')
    })
})

describe('tools REST client', () => {
    let calls

    beforeEach(() => {
        calls = []
        globalThis.window = { statuteSeoDrawer: { restUrl: 'https://site.test/wp-json/statute-seo/v1/', nonce: 'n' } }
        globalThis.fetch = vi.fn(async (url, init) => {
            calls.push({ url, init })
            return { ok: true, status: 200, json: async () => ({}) }
        })
    })

    afterEach(() => {
        delete globalThis.window
        delete globalThis.fetch
    })

    it('calls the tools, product and template routes', async () => {
        await listTools()
        await productFacts(5)
        await listTemplates()
        await createTemplate({ name: 'A' })
        await updateTemplate(3, { name: 'B' })
        await deleteTemplate(3)

        expect(calls.map((call) => `${call.init.method || 'GET'} ${call.url.replace('https://site.test/wp-json/statute-seo/v1/', '')}`)).toEqual([
            'GET write/tools',
            'GET write/tools/product?post_id=5',
            'GET write/templates',
            'POST write/templates',
            'PUT write/templates/3',
            'DELETE write/templates/3',
        ])
        expect(JSON.parse(calls[4].init.body)).toEqual({ name: 'B' })
    })
})
