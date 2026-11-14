/**
 * Tests for the editor adapters, the output conversion, the sanitizer and the preview helpers.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { assertEditorAdapter, htmlToText, lastWords } from '@/js/writing/editorAdapter'
import { createBlockEditorAdapter } from '@/js/writing/blockEditorAdapter'
import { createClassicEditorAdapter } from '@/js/writing/classicEditorAdapter'
import { pickEditorAdapter } from '@/js/writing/pickEditorAdapter'
import { outputToHtml } from '@/js/writing/outputHtml'
import { createHtmlSanitizer } from '@/js/writing/sanitizeHtml'
import { applyPreviewAction, createSentenceAnnouncer } from '@/js/writing/previewState'

/**
 * A fake block editor: three paragraph blocks, the second one selected.
 *
 * @param {string[]} selected Selected client IDs.
 * @returns {Object} `data`, `blocks` and the dispatch spies.
 */
function fakeBlockEditor(selected = ['b']) {
    const list = [
        { clientId: 'a', html: '<p>First paragraph here.</p>' },
        { clientId: 'b', html: '<p>Second one.</p>' },
        { clientId: 'c', html: '<p>Third.</p>' },
    ]
    const dispatch = { replaceBlocks: vi.fn(), insertBlocks: vi.fn() }
    const select = {
        getSelectedBlockClientIds: () => selected,
        getBlocksByClientId: (ids) => list.filter((b) => ids.includes(b.clientId)),
        getBlocks: () => list,
        getBlockHierarchyRootClientId: (id) => id,
        getBlockCount: () => list.length,
        getBlockIndex: (id) => list.findIndex((b) => b.clientId === id),
        getBlockRootClientId: () => '',
    }
    const blocks = {
        rawHandler: vi.fn(({ HTML }) => (HTML === '' ? [] : [{ clientId: 'new', html: HTML }])),
        createBlock: vi.fn((name, attributes) => ({ name, attributes })),
        getBlockContent: (block) => block.html,
    }
    return { data: { select: () => select, dispatch: () => dispatch }, blocks, dispatch }
}

describe('block editor adapter', () => {
    it('implements the contract', () => {
        const { data, blocks } = fakeBlockEditor()
        expect(() => assertEditorAdapter(createBlockEditorAdapter({ data, blocks, getDomSelection: () => null }))).not.toThrow()
    })

    it('reads the selected blocks as the selection, and the browser selection when there is one', () => {
        const { data, blocks } = fakeBlockEditor(['b', 'c'])
        expect(createBlockEditorAdapter({ data, blocks, getDomSelection: () => null }).getSelection()).toBe('Second one.\n\nThird.')
        const dom = { isCollapsed: false, toString: () => ' just this ' }
        expect(createBlockEditorAdapter({ data, blocks, getDomSelection: () => dom }).getSelection()).toBe('just this')
    })

    it('reads the text before the cursor up to the selected block, limited in words', () => {
        const { data, blocks } = fakeBlockEditor(['b'])
        const adapter = createBlockEditorAdapter({ data, blocks, getDomSelection: () => null })
        expect(adapter.getTextBefore(1000)).toBe('First paragraph here. Second one.')
        expect(adapter.getTextBefore(3)).toBe('here. Second one.')
        expect(adapter.getContent()).toBe('First paragraph here.\n\nSecond one.\n\nThird.')
    })

    it('replaces the selected blocks in one replaceBlocks call, which is one undo step', () => {
        const { data, blocks, dispatch } = fakeBlockEditor(['b'])

        createBlockEditorAdapter({ data, blocks, getDomSelection: () => null }).replaceSelection('<p>New</p>')

        expect(dispatch.replaceBlocks).toHaveBeenCalledOnce()
        expect(dispatch.replaceBlocks).toHaveBeenCalledWith(['b'], [{ clientId: 'new', html: '<p>New</p>' }])
    })

    it('refuses to replace when nothing is selected', () => {
        const { data, blocks } = fakeBlockEditor([])
        expect(() => createBlockEditorAdapter({ data, blocks, getDomSelection: () => null }).replaceSelection('<p>x</p>')).toThrow('Nothing is selected.')
    })

    it('inserts after the last selected block, or at the end without a selection, and appends at the end', () => {
        const withSelection = fakeBlockEditor(['b'])
        createBlockEditorAdapter({ ...withSelection, getDomSelection: () => null }).insertBelow('<p>Below</p>')
        expect(withSelection.dispatch.insertBlocks).toHaveBeenCalledWith([{ clientId: 'new', html: '<p>Below</p>' }], 2, undefined)

        const none = fakeBlockEditor([])
        const adapter = createBlockEditorAdapter({ ...none, getDomSelection: () => null })
        adapter.insertBelow('<p>End</p>')
        adapter.appendBlocks('<p>End</p>')
        expect(none.dispatch.insertBlocks).toHaveBeenNthCalledWith(1, [{ clientId: 'new', html: '<p>End</p>' }], 3)
        expect(none.dispatch.insertBlocks).toHaveBeenNthCalledWith(2, [{ clientId: 'new', html: '<p>End</p>' }], 3)
    })

    it('makes a paragraph when the HTML makes no blocks', () => {
        const { data, blocks, dispatch } = fakeBlockEditor([])
        blocks.rawHandler.mockReturnValue([])

        createBlockEditorAdapter({ data, blocks, getDomSelection: () => null }).appendBlocks('plain')

        expect(blocks.createBlock).toHaveBeenCalledWith('core/paragraph', { content: 'plain' })
        expect(dispatch.insertBlocks).toHaveBeenCalled()
    })
})

/**
 * A fake TinyMCE editor with an undo manager that records transactions.
 *
 * @param {boolean} hidden Whether the Visual tab is hidden.
 * @returns {Object} The tinymce global and the editor.
 */
function fakeTinymce(hidden = false) {
    const calls = []
    const block = { tag: 'p' }
    const editor = {
        isHidden: () => hidden,
        selection: {
            getContent: () => ' chosen ',
            setContent: (html) => calls.push(['setContent', html]),
            getEnd: () => block,
            getRng: () => ({ startContainer: 'node', startOffset: 3 }),
        },
        undoManager: { transact: vi.fn((fn) => fn()) },
        dom: { getParent: () => block, isBlock: () => true, insertAfter: (frag, node) => calls.push(['insertAfter', frag, node]), createFragment: (html) => `frag:${html}` },
        insertContent: (html) => calls.push(['insertContent', html]),
        getContent: () => '<p>One</p>',
        setContent: (html) => calls.push(['setEditorContent', html]),
        getBody: () => 'body',
        getDoc: () => ({ createRange: () => ({ setStart() {}, setEnd() {}, toString: () => 'one two three four' }) }),
    }
    return { tinymce: { get: () => editor }, editor, calls }
}

describe('classic editor adapter', () => {
    it('implements the contract and reads from the Visual tab', () => {
        const { tinymce } = fakeTinymce()
        const adapter = assertEditorAdapter(createClassicEditorAdapter({ tinymce }))
        expect(adapter.getSelection()).toBe('chosen')
        expect(adapter.getTextBefore(2)).toBe('three four')
        expect(adapter.getContent()).toBe('One')
    })

    it('changes the Visual tab inside an undo transaction', () => {
        const { tinymce, editor, calls } = fakeTinymce()
        const adapter = createClassicEditorAdapter({ tinymce })

        adapter.replaceSelection('<p>R</p>')
        adapter.insertBelow('<p>I</p>')
        adapter.appendBlocks('<p>A</p>')

        expect(editor.undoManager.transact).toHaveBeenCalledTimes(3)
        expect(calls).toEqual([
            ['setContent', '<p>R</p>'],
            ['insertAfter', 'frag:<p>I</p>', { tag: 'p' }],
            ['setEditorContent', '<p>One</p><p>A</p>'],
        ])
    })

    it('works on the textarea when the Visual tab is hidden', () => {
        const { tinymce } = fakeTinymce(true)
        const textarea = {
            value: 'Hello big world',
            selectionStart: 6,
            selectionEnd: 9,
            setRangeText: vi.fn(),
        }
        const adapter = createClassicEditorAdapter({ tinymce, textarea })

        expect(adapter.getSelection()).toBe('big')
        expect(adapter.getTextBefore(5)).toBe('Hello')
        adapter.replaceSelection('small')
        expect(textarea.setRangeText).toHaveBeenCalledWith('small', 6, 9, 'end')
        adapter.insertBelow('<p>x</p>')
        expect(textarea.setRangeText).toHaveBeenLastCalledWith('\n\n<p>x</p>', 9, 9, 'end')
    })
})

describe('pickEditorAdapter', () => {
    it('picks the block editor when its store exists', () => {
        const { data, blocks } = fakeBlockEditor()
        expect(pickEditorAdapter({ wp: { data, blocks }, getSelection: () => null }).kind).toBe('block')
    })

    it('falls back to the classic editor, and to nothing without an editor', () => {
        const throwing = { select: () => { throw new Error('no store') } }
        expect(pickEditorAdapter({ wp: { data: throwing }, tinymce: fakeTinymce().tinymce, document: { getElementById: () => null } }).kind).toBe('classic')
        expect(pickEditorAdapter({ wp: {}, document: { getElementById: () => null } })).toBeNull()
    })
})

describe('contract helpers', () => {
    it('names the missing method', () => {
        expect(() => assertEditorAdapter({ kind: 'x', getSelection() {} })).toThrow('getTextBefore')
        expect(() => assertEditorAdapter(null)).toThrow()
    })

    it('keeps the last words and strips tags', () => {
        expect(lastWords('a b c d', 2)).toBe('c d')
        expect(lastWords('a b', 5)).toBe('a b')
        expect(htmlToText('<p>A &amp; B</p><p>C<br>D</p>')).toBe('A & B\nC\nD')
    })
})

describe('outputToHtml', () => {
    it('makes paragraphs and line breaks from plain text, and escapes it', () => {
        expect(outputToHtml('One\nline\n\nTwo <b>x</b>')).toBe('<p>One<br>line</p>\n<p>Two &lt;b&gt;x&lt;/b&gt;</p>')
        expect(outputToHtml('   ')).toBe('')
    })

    it('makes lists from paragraphs whose every line is a bullet or a number', () => {
        expect(outputToHtml('Pros:\n\n- Light\n* Cheap <b>\n• Quiet')).toBe('<p>Pros:</p>\n<ul><li>Light</li><li>Cheap &lt;b&gt;</li><li>Quiet</li></ul>')
        expect(outputToHtml('1. One\n2) Two')).toBe('<ol><li>One</li><li>Two</li></ol>')
        expect(outputToHtml('- One\nnot a bullet')).toBe('<p>- One<br>not a bullet</p>')
    })

    it('passes block HTML through', () => {
        expect(outputToHtml('<h2>Title</h2><p>Body</p>')).toBe('<h2>Title</h2><p>Body</p>')
    })
})

describe('createHtmlSanitizer', () => {
    it('sanitizes with the post content allow list', () => {
        const purify = { isSupported: true, sanitize: vi.fn(() => '<p>safe</p>') }

        expect(createHtmlSanitizer(purify)('<p onclick="x">safe</p><script>x</script>')).toBe('<p>safe</p>')

        const config = purify.sanitize.mock.calls[0][1]
        expect(config.ALLOWED_TAGS).toContain('p')
        expect(config.ALLOWED_TAGS).not.toContain('script')
        expect(config.ALLOWED_TAGS).not.toContain('iframe')
        expect(config.ALLOWED_ATTR).not.toContain('onclick')
        expect(config.ALLOW_DATA_ATTR).toBe(false)
    })

    it('never passes HTML through when it cannot sanitize', () => {
        expect(() => createHtmlSanitizer({ isSupported: false })('<p>x</p>')).toThrow('cannot be sanitized')
    })
})

describe('applyPreviewAction', () => {
    const sanitize = (html) => `safe:${html}`

    it('sanitizes the output and replaces or inserts it', () => {
        const adapter = { replaceSelection: vi.fn(), insertBelow: vi.fn() }

        expect(applyPreviewAction('replace', { adapter, text: 'Hi', sanitize })).toBe(true)
        expect(applyPreviewAction('insert', { adapter, text: 'Hi', sanitize })).toBe(true)

        expect(adapter.replaceSelection).toHaveBeenCalledWith('safe:<p>Hi</p>')
        expect(adapter.insertBelow).toHaveBeenCalledWith('safe:<p>Hi</p>')
    })

    it('does nothing without an adapter or text', () => {
        expect(applyPreviewAction('replace', { adapter: null, text: 'Hi', sanitize })).toBe(false)
        expect(applyPreviewAction('replace', { adapter: {}, text: ' ', sanitize })).toBe(false)
    })
})

describe('createSentenceAnnouncer', () => {
    it('announces each finished sentence once, and the unfinished rest at the end', () => {
        const announcer = createSentenceAnnouncer()

        expect(announcer.next('Hello wor')).toEqual([])
        expect(announcer.next('Hello world. How are')).toEqual(['Hello world.'])
        expect(announcer.next('Hello world. How are you? Fine')).toEqual(['How are you?'])
        expect(announcer.next('Hello world. How are you? Fine')).toEqual([])
        expect(announcer.rest('Hello world. How are you? Fine')).toBe('Fine')
    })

    it('treats the CJK full stop as a sentence end without a space after it', () => {
        const announcer = createSentenceAnnouncer()
        expect(announcer.next('こんにちは。あり')).toEqual(['こんにちは。'])
    })

    it('does not split on a decimal point or an abbreviation without a following space', () => {
        const announcer = createSentenceAnnouncer()
        expect(announcer.next('It costs 3.50 in total and more')).toEqual([])
    })
})
