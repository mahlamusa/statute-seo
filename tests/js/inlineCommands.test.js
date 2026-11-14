/**
 * Tests for the Content AI inline commands: the command list and requests, the
 * panel flow from the toolbar to Replace, and the block toolbar dropdown.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { COMMAND_ACTION, applyCommandCatalog, buildCommandRun, commandTones, commandLanguages, commandMaxWords, commandText, commandUnavailableError, findCommand, inlineCommands } from '@/js/writing/commands'
import { createWritingRun } from '@/js/writing/createWritingRun'
import { readStream } from '@/js/writing/streamClient'
import { createInlineCommand } from '@/js/writing/inline/inlineCommand'
import { SUPPORTED_BLOCKS, createToolbarFilter, registerBlockToolbar } from '@/js/writing/block-editor/blockToolbar'
import { chunkBytes, fakeFetch, sampleEvents, sseBytes } from './fixtures/fakeStream'

afterEach(() => applyCommandCatalog(null))

const TICKET = { ticket: 'tkt', stream_url: 'https://api.test/v1/write/stream', expires_in: 60, run_id: 'run-1', reserved_credits: 2 }

describe('inline commands', () => {
    it('offers the eleven commands of the spec, Translate in the thirty output languages', () => {
        expect(inlineCommands().map((command) => command.id)).toEqual([
            'improve', 'rewrite', 'shorten', 'expand', 'simplify', 'continue', 'fix_grammar', 'summarize', 'list', 'analogy', 'translate',
        ])
        expect(findCommand('rewrite').tone).toBe(true)
        expect(findCommand('translate').language).toBe(true)
        expect(findCommand('continue').replaces).toBe(false)
        expect(findCommand('nope')).toBeNull()
        expect(commandLanguages()).toHaveLength(30)
    })

    it('sizes the output from the input, within the limits', () => {
        const hundred = Array(100).fill('word').join(' ')
        expect(commandMaxWords(findCommand('expand'), hundred)).toBe(200)
        expect(commandMaxWords(findCommand('shorten'), hundred)).toBe(70)
        expect(commandMaxWords(findCommand('summarize'), 'Two words')).toBe(30)
        expect(commandMaxWords(findCommand('continue'), hundred)).toBe(300)
        expect(commandMaxWords(findCommand('expand'), Array(3000).fill('w').join(' '))).toBe(4000)
    })

    it('builds the command request, with the tone or language only for the commands that use them', () => {
        const options = { text: 'Some text here.', tier: 'premium', voiceId: 'v1', postId: 7, tone: 'friendly', language: 'fr' }

        expect(buildCommandRun(findCommand('rewrite'), options)).toEqual({
            action: COMMAND_ACTION,
            kind: 'command',
            tool: 'rewrite',
            tier: 'premium',
            language: 'auto',
            max_words: 30,
            post_id: 7,
            voice_id: 'v1',
            input: { command: 'rewrite', text: 'Some text here.', tone: 'friendly' },
        })
        expect(buildCommandRun(findCommand('translate'), options)).toMatchObject({ language: 'fr', input: { command: 'translate', text: 'Some text here.' } })
        expect(buildCommandRun(findCommand('translate'), options).input).not.toHaveProperty('language')
        expect(buildCommandRun(findCommand('improve'), options).input).toEqual({ command: 'improve', text: 'Some text here.' })
    })

    it('follows the commands and tones of Statute Cloud catalogue, keeping known labels translated', () => {
        applyCommandCatalog({ commands: [{ id: 'shorten', label: 'Shorten it' }, { id: 'tldr', label: 'TL;DR' }], tones: [{ value: 'informative', label: 'Informative' }, { value: 'witty', label: 'Witty' }] })

        expect(inlineCommands().map((command) => [command.id, command.label])).toEqual([['shorten', 'Shorten'], ['tldr', 'TL;DR']])
        expect(findCommand('tldr')).toMatchObject({ replaces: true, size: { factor: 1.3 } })
        expect(commandTones()).toEqual([{ value: 'informative', label: 'Informative' }, { value: 'witty', label: 'Witty' }])
    })

    it('keeps the built-in lists when the catalogue has none', () => {
        applyCommandCatalog({ available: false, tools: [] })
        expect(inlineCommands()).toHaveLength(11)
        expect(commandTones().map((tone) => tone.value)).toContain('informative')
        applyCommandCatalog(null)
        expect(inlineCommands()).toHaveLength(11)
    })

    it('works on the selection, and Continue writing on the text before the cursor', () => {
        const target = { text: 'Selected', textBefore: vi.fn(() => 'Before') }
        expect(commandText(findCommand('improve'), target)).toBe('Selected')
        expect(commandText(findCommand('continue'), target)).toBe('Before')
        expect(target.textBefore).toHaveBeenCalledWith(1500)
    })

    it('explains a ticket refused because Statute Cloud does not know the action yet', () => {
        const refused = Object.assign(new Error('The selected action is invalid.'), { status: 422 })
        const converted = commandUnavailableError(refused)
        expect(converted.code).toBe('command_unavailable')
        expect(converted.message).toContain('not available on Statute Cloud yet')

        const other = Object.assign(new Error('The input.text field is required.'), { status: 422 })
        expect(commandUnavailableError(other)).toBe(other)
        const credits = Object.assign(new Error('No credits'), { status: 402 })
        expect(commandUnavailableError(credits)).toBe(credits)
    })
})

/**
 * An inline command controller whose run streams from the fake fixtures.
 *
 * @param {Object} [options]
 * @param {Object} [options.target] Captured selection.
 * @param {function} [options.connectWhenNeeded] Connect check.
 * @returns {Object} Controller, the adapter, the API spies and the focus spy.
 */
function setup({ target, connectWhenNeeded } = {}) {
    const api = {
        requestTicket: vi.fn(async () => TICKET),
        completeRun: vi.fn(async () => ({ id: 3 })),
        startJob: vi.fn(),
        pollJob: vi.fn(),
    }
    const run = createWritingRun({
        api,
        readStream: (options) => readStream({ ...options, fetchImpl: fakeFetch(chunkBytes(sseBytes(sampleEvents()), 5)) }),
    })
    const captured = target || {
        text: 'Some selected words.',
        textBefore: () => 'Words before the cursor.',
        replaceSelection: vi.fn(),
        insertBelow: vi.fn(),
    }
    const adapter = { captureSelection: vi.fn(() => captured) }
    const apply = vi.fn((action, { adapter: into, text }) => {
        if (action === 'replace') into.replaceSelection(`<p>${text}</p>`)
        else into.insertBelow(`<p>${text}</p>`)
        return true
    })
    const controller = createInlineCommand({ run, apply, connectWhenNeeded })
    const returnFocus = vi.fn()
    return { controller, adapter, api, target: captured, returnFocus, apply }
}

describe('inline command flow', () => {
    it('streams a command from the toolbar and replaces the captured selection, then gives focus back', async () => {
        const { controller, adapter, api, target, returnFocus } = setup()

        await controller.open({ adapter, commandId: 'shorten', anchor: { top: 1, bottom: 2, left: 3 }, postId: 5, returnFocus })

        expect(adapter.captureSelection).toHaveBeenCalledOnce()
        expect(api.requestTicket).toHaveBeenCalledWith(expect.objectContaining({ action: 'command', tool: 'shorten', post_id: 5, input: { command: 'shorten', text: 'Some selected words.' } }))
        expect(controller.state).toMatchObject({ open: true, phase: 'result', commandId: 'shorten' })
        expect(controller.run.state.status).toBe('done')
        expect(controller.run.state.text).toBe('Café €5 日本語 Hi 😀.')
        expect(controller.run.state.credits).toBe(1)
        expect(api.completeRun).toHaveBeenCalledWith(expect.objectContaining({ kind: 'command', tool: 'shorten', status: 'done' }))

        controller.apply('replace')

        expect(target.replaceSelection).toHaveBeenCalledWith('<p>Café €5 日本語 Hi 😀.</p>')
        expect(controller.state.open).toBe(false)
        expect(returnFocus).toHaveBeenCalledOnce()
    })

    it('inserts below instead when asked', async () => {
        const { controller, adapter, target } = setup()
        await controller.open({ adapter, commandId: 'continue' })

        controller.apply('insert')

        expect(target.insertBelow).toHaveBeenCalledOnce()
        expect(target.replaceSelection).not.toHaveBeenCalled()
    })

    it('asks for the tone first, and Try again runs with the options as they are now', async () => {
        const { controller, adapter, api } = setup()
        await controller.open({ adapter, commandId: 'rewrite' })

        expect(controller.state.phase).toBe('options')
        expect(api.requestTicket).not.toHaveBeenCalled()

        controller.state.tone = 'casual'
        await controller.runCommand()
        controller.state.tier = 'premium'
        await controller.runCommand()

        expect(api.requestTicket.mock.calls[0][0]).toMatchObject({ tier: 'standard', input: { tone: 'casual' } })
        expect(api.requestTicket.mock.calls[1][0]).toMatchObject({ tier: 'premium', input: { tone: 'casual' } })
    })

    it('shows the command list first when opened without a command (classic editor)', async () => {
        const { controller, adapter, api } = setup()
        await controller.open({ adapter })

        expect(controller.state.phase).toBe('menu')
        expect(api.requestTicket).not.toHaveBeenCalled()

        await controller.choose('improve')
        expect(api.requestTicket).toHaveBeenCalledOnce()
    })

    it('says what to do when there is no text, without spending anything', async () => {
        const target = { text: '', textBefore: () => '', replaceSelection: vi.fn(), insertBelow: vi.fn() }
        const { controller, adapter, api } = setup({ target })

        await controller.open({ adapter, commandId: 'improve' })
        expect(controller.state.notice).toContain('Select the text')
        await controller.choose('continue')
        expect(controller.state.notice).toContain('Write something first')
        expect(api.requestTicket).not.toHaveBeenCalled()
    })

    it('opens the Connect dialog instead of running when the site is not connected, and keeps Run there', async () => {
        const { controller, adapter, api } = setup({ connectWhenNeeded: () => true })
        await controller.open({ adapter, commandId: 'improve' })
        expect(api.requestTicket).not.toHaveBeenCalled()
        expect(controller.state.phase).toBe('options')
    })

    it('refuses a selection longer than Statute Cloud accepts, and cuts Continue writing to the last part', async () => {
        const long = 'x'.repeat(30001)
        const { controller, adapter, api } = setup({ target: { text: long, textBefore: () => `start ${long}`, replaceSelection: vi.fn(), insertBelow: vi.fn() } })

        await controller.open({ adapter, commandId: 'improve' })
        expect(controller.state.notice).toContain('too long')
        expect(api.requestTicket).not.toHaveBeenCalled()

        await controller.choose('continue')
        expect(api.requestTicket.mock.calls[0][0].input.text).toHaveLength(30000)
    })

    it('discards: stops the run, forgets the output, leaves the post alone and gives focus back (Esc)', async () => {
        const { controller, adapter, target, returnFocus } = setup()
        await controller.open({ adapter, commandId: 'improve', returnFocus })

        controller.discard()

        expect(controller.state.open).toBe(false)
        expect(controller.run.state.text).toBe('')
        expect(target.replaceSelection).not.toHaveBeenCalled()
        expect(target.insertBelow).not.toHaveBeenCalled()
        expect(returnFocus).toHaveBeenCalledOnce()
    })

    it('keeps the panel open with a message when the text cannot be put in', async () => {
        const { controller, adapter, apply, returnFocus } = setup()
        await controller.open({ adapter, commandId: 'improve', returnFocus })
        apply.mockImplementation(() => { throw new Error('removed') })

        controller.apply('replace')

        expect(controller.state.open).toBe(true)
        expect(controller.state.notice).not.toBe('')
        expect(returnFocus).not.toHaveBeenCalled()
    })
})

/**
 * A fake `wp` global that renders elements as plain objects.
 *
 * @returns {Object} wp.
 */
function fakeWp() {
    const el = (type, props, ...children) => ({ type, props: props || {}, children })
    return {
        element: { createElement: el, Fragment: 'Fragment' },
        blockEditor: { BlockControls: 'BlockControls' },
        components: { ToolbarGroup: 'ToolbarGroup', ToolbarDropdownMenu: 'ToolbarDropdownMenu', SVG: 'SVG', Path: 'Path' },
        compose: { createHigherOrderComponent: (inner) => inner },
        hooks: { addFilter: vi.fn() },
        data: { select: () => ({ isFirstMultiSelectedBlock: (id) => id === 'first' }) },
    }
}

describe('block toolbar dropdown', () => {
    it('adds the Content AI dropdown to the selected supported blocks only', () => {
        const onCommand = vi.fn()
        const render = createToolbarFilter(fakeWp(), onCommand)('BlockEdit')

        for (const name of SUPPORTED_BLOCKS) {
            const tree = render({ name, isSelected: true, clientId: 'c1' })
            expect(tree.type).toBe('Fragment')
        }
        expect(render({ name: 'core/image', isSelected: true, clientId: 'c1' }).type).toBe('BlockEdit')
        expect(render({ name: 'core/paragraph', isSelected: false, clientId: 'c1' }).type).toBe('BlockEdit')
        expect(render({ name: 'core/paragraph', isSelected: false, clientId: 'first' }).type).toBe('Fragment')
    })

    it('lists every command and passes the picked one with the block', () => {
        const onCommand = vi.fn()
        const tree = createToolbarFilter(fakeWp(), onCommand)('BlockEdit')({ name: 'core/table', isSelected: true, clientId: 'c9' })
        const controls = tree.children[1]
        const menu = controls.children[0].children[0]

        expect(controls.props.group).toBe('other')
        expect(menu.type).toBe('ToolbarDropdownMenu')
        expect(menu.props.label).toBe('Content AI')
        expect(menu.props.controls.map((control) => control.title)).toEqual(inlineCommands().map((command) => command.label))

        menu.props.controls[2].onClick()
        expect(onCommand).toHaveBeenCalledWith('shorten', 'c9')
    })

    it('registers on the editor.BlockEdit filter', () => {
        const wp = fakeWp()
        registerBlockToolbar(wp, vi.fn())
        expect(wp.hooks.addFilter).toHaveBeenCalledWith('editor.BlockEdit', 'statute-seo/content-ai-toolbar', expect.any(Function))
    })
})
