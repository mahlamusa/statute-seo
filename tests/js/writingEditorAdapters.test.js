/**
 * Tests for the editor adapters, the output conversion, the sanitizer and the preview helpers.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { assertEditorAdapter, htmlToText, lastWords, trimRange } from '@/js/writing/editorAdapter'
import { createBlockEditorAdapter } from '@/js/writing/blockEditorAdapter'
import { createClassicEditorAdapter, unwrapSingleParagraph } from '@/js/writing/classicEditorAdapter'
import { pickEditorAdapter } from '@/js/writing/pickEditorAdapter'
import { outputToHtml } from '@/js/writing/outputHtml'
import { createHtmlSanitizer } from '@/js/writing/sanitizeHtml'
import { applyPreviewAction, createSentenceAnnouncer } from '@/js/writing/previewState'

/**
 * A fake of `wp.richText` on plain text: a value is `{ text }`, and HTML is taken as text.
 *
 * @returns {Object} Rich text API.
 */
function fakeRichText() {
    return {
        create: ({ html }) => ({ text: String(html) }),
        slice: (value, start, end) => ({ text: value.text.slice(start, end) }),
        insert: (value, insert, start, end) => ({ text: value.text.slice(0, start) + insert.text + value.text.slice(end) }),
        getTextContent: (value) => value.text,
        toHTMLString: ({ value }) => value.text,
    }
}

/**
 * A fake block editor: three paragraph blocks and a list with one item, the second paragraph selected.
 *
 * @param {string[]} selected Selected client IDs.
 * @param {Object} [range] Store selection: `{ start, end }` as `getSelectionStart()` and `getSelectionEnd()` return them.
 * @returns {Object} `data`, `blocks`, `richText`, the block list and the dispatch spies.
 */
function fakeBlockEditor(selected = ['b'], range = {}) {
    const list = [
        { clientId: 'a', name: 'core/paragraph', html: '<p>First paragraph here.</p>', attributes: { content: 'First paragraph here.' } },
        { clientId: 'b', name: 'core/paragraph', html: '<p>Second one.</p>', attributes: { content: 'Second one.' } },
        { clientId: 'c', name: 'core/paragraph', html: '<p>Third.</p>', attributes: { content: 'Third.' } },
        { clientId: 't', name: 'core/table', html: '<table></table>', attributes: { body: [{ cells: [{ content: 'Cell text' }] }] } },
    ]
    const items = [{ clientId: 'li', name: 'core/list-item', html: '<li>Item</li>', attributes: { content: 'Item' } }]
    const all = [...list, ...items]
    const parents = { li: 't' }
    const dispatch = { replaceBlocks: vi.fn(), insertBlocks: vi.fn(), updateBlockAttributes: vi.fn(), __unstableMarkLastChangeAsPersistent: vi.fn() }
    const select = {
        getSelectedBlockClientIds: () => selected,
        getSelectionStart: () => range.start || {},
        getSelectionEnd: () => range.end || range.start || {},
        getBlock: (id) => all.find((b) => b.clientId === id) || null,
        getBlocksByClientId: (ids) => all.filter((b) => ids.includes(b.clientId)),
        getBlocks: () => list,
        getBlockHierarchyRootClientId: (id) => parents[id] || id,
        getBlockCount: () => list.length,
        getBlockIndex: (id) => (parents[id] ? 0 : list.findIndex((b) => b.clientId === id)),
        getBlockRootClientId: (id) => parents[id] || '',
        // Only list items may go inside the parent block; anything goes at the top level.
        canInsertBlockType: (name, root) => !root || name === 'core/list-item',
    }
    const blocks = {
        rawHandler: vi.fn(({ HTML }) => (HTML === '' ? [] : [{ clientId: 'new', name: 'core/paragraph', html: HTML, attributes: { content: HTML.replace(/<\/?p>/g, '') } }])),
        createBlock: vi.fn((name, attributes) => ({ name, attributes })),
        cloneBlock: vi.fn((block, attributes) => ({ clone: block.clientId, ...attributes })),
        getBlockContent: (block) => block.html,
    }
    return { data: { select: () => select, dispatch: () => dispatch }, blocks, richText: fakeRichText(), dispatch, list }
}

/**
 * A selection inside one field of a block.
 *
 * @param {string} clientId Block.
 * @param {string} key      Attribute key.
 * @param {number} start    Start offset.
 * @param {number} end      End offset.
 * @returns {Object} Range for {@see fakeBlockEditor}.
 */
function inField(clientId, key, start, end) {
    return { start: { clientId, attributeKey: key, offset: start }, end: { clientId, attributeKey: key, offset: end } }
}

describe('block editor adapter', () => {
    it('implements the contract', () => {
        expect(() => assertEditorAdapter(createBlockEditorAdapter(fakeBlockEditor()))).not.toThrow()
    })

    it('reads the selected blocks as the selection when no text range is selected', () => {
        expect(createBlockEditorAdapter(fakeBlockEditor(['b', 'c'])).getSelection()).toBe('Second one.\n\nThird.')
    })

    it('reads the text before the cursor up to the selected block, limited in words', () => {
        const adapter = createBlockEditorAdapter(fakeBlockEditor(['b']))
        expect(adapter.getTextBefore(1000)).toBe('First paragraph here. Second one.')
        expect(adapter.getTextBefore(3)).toBe('here. Second one.')
        expect(adapter.getContent()).toBe('First paragraph here.\n\nSecond one.\n\nThird.')
    })

    it('replaces the selected blocks in one replaceBlocks call, which is one undo step', () => {
        const { dispatch, ...deps } = fakeBlockEditor(['b'])

        createBlockEditorAdapter(deps).replaceSelection('<p>New</p>')

        expect(dispatch.replaceBlocks).toHaveBeenCalledOnce()
        expect(dispatch.replaceBlocks.mock.calls[0][0]).toEqual(['b'])
        expect(dispatch.replaceBlocks.mock.calls[0][1][0].html).toBe('<p>New</p>')
    })

    it('refuses to replace when nothing is selected', () => {
        expect(() => createBlockEditorAdapter(fakeBlockEditor([])).replaceSelection('<p>x</p>')).toThrow('Nothing is selected.')
    })

    it('inserts after the last selected block, or at the end without a selection, and appends at the end', () => {
        const withSelection = fakeBlockEditor(['b'])
        createBlockEditorAdapter(withSelection).insertBelow('<p>Below</p>')
        expect(withSelection.dispatch.insertBlocks.mock.calls[0].slice(1)).toEqual([2, undefined])

        const none = fakeBlockEditor([])
        const adapter = createBlockEditorAdapter(none)
        adapter.insertBelow('<p>End</p>')
        adapter.appendBlocks('<p>End</p>')
        expect(none.dispatch.insertBlocks.mock.calls[0][1]).toBe(4)
        expect(none.dispatch.insertBlocks.mock.calls[1][1]).toBe(4)
    })

    it('makes a paragraph when the HTML makes no blocks', () => {
        const { blocks, dispatch, ...deps } = fakeBlockEditor([])
        blocks.rawHandler.mockReturnValue([])

        createBlockEditorAdapter({ ...deps, blocks }).appendBlocks('plain')

        expect(blocks.createBlock).toHaveBeenCalledWith('core/paragraph', { content: 'plain' })
        expect(dispatch.insertBlocks).toHaveBeenCalled()
    })
})

describe('block editor adapter: text ranges', () => {
    it('reads a highlighted range, and the whole field when nothing is highlighted', () => {
        expect(createBlockEditorAdapter(fakeBlockEditor(['a'], inField('a', 'content', 6, 15))).getSelection()).toBe('paragraph')
        expect(createBlockEditorAdapter(fakeBlockEditor(['a'], inField('a', 'content', 3, 3))).getSelection()).toBe('First paragraph here.')
    })

    it('reads the text before the cursor, inside the block too', () => {
        const target = createBlockEditorAdapter(fakeBlockEditor(['b'], inField('b', 'content', 6, 6))).captureSelection()
        expect(target.textBefore(1000)).toBe('First paragraph here. Second')
    })

    it('splices a single paragraph into the range with one attribute update, as one undo step', () => {
        const { dispatch, ...deps } = fakeBlockEditor(['a'], inField('a', 'content', 6, 15))

        createBlockEditorAdapter(deps).replaceSelection('<p>sentence</p>')

        expect(dispatch.__unstableMarkLastChangeAsPersistent).toHaveBeenCalledOnce()
        expect(dispatch.updateBlockAttributes).toHaveBeenCalledOnce()
        expect(dispatch.updateBlockAttributes).toHaveBeenCalledWith('a', { content: 'First sentence here.' })
        expect(dispatch.replaceBlocks).not.toHaveBeenCalled()
    })

    it('keeps the spaces at the ends of the selection when replacing', () => {
        const { dispatch, ...deps } = fakeBlockEditor(['a'], inField('a', 'content', 5, 16))

        createBlockEditorAdapter(deps).replaceSelection('<p>sentence</p>')

        expect(dispatch.updateBlockAttributes).toHaveBeenCalledWith('a', { content: 'First sentence here.' })
    })

    it('replaces the whole field when nothing was highlighted, keeping the block', () => {
        const { dispatch, ...deps } = fakeBlockEditor(['c'], inField('c', 'content', 2, 2))

        createBlockEditorAdapter(deps).replaceSelection('<p>Better.</p>')

        expect(dispatch.updateBlockAttributes).toHaveBeenCalledWith('c', { content: 'Better.' })
    })

    it('splits the block around the range when the output is several blocks', () => {
        const { dispatch, blocks, ...deps } = fakeBlockEditor(['a'], inField('a', 'content', 6, 15))
        blocks.rawHandler.mockReturnValue([{ name: 'core/list', html: '<ul><li>x</li></ul>' }])

        createBlockEditorAdapter({ ...deps, blocks }).replaceSelection('<ul><li>x</li></ul>')

        expect(dispatch.replaceBlocks).toHaveBeenCalledWith(['a'], [
            { clone: 'a', content: 'First ' },
            { name: 'core/list', html: '<ul><li>x</li></ul>' },
            { clone: 'a', content: ' here.' },
        ])
        expect(dispatch.updateBlockAttributes).not.toHaveBeenCalled()
    })

    it('writes several blocks as lines where blocks are not allowed, such as a table cell', () => {
        const { dispatch, blocks, ...deps } = fakeBlockEditor(['t'], inField('t', 'body.0.cells.0.content', 0, 4))
        blocks.rawHandler.mockReturnValue([{ name: 'core/list', html: '<ul><li>a &amp; b</li><li>c</li></ul>' }])

        createBlockEditorAdapter({ ...deps, blocks }).replaceSelection('<ul><li>a &amp; b</li><li>c</li></ul>')

        expect(dispatch.updateBlockAttributes).toHaveBeenCalledWith('t', { body: [{ cells: [{ content: 'a &amp; b<br>c text' }] }] })
    })

    it('replaces text in a table cell without touching the other cells', () => {
        const editor = fakeBlockEditor(['t'], inField('t', 'body.0.cells.0.content', 0, 4))
        const before = editor.list[3].attributes

        createBlockEditorAdapter(editor).replaceSelection('<p>Row</p>')

        expect(editor.dispatch.updateBlockAttributes).toHaveBeenCalledWith('t', { body: [{ cells: [{ content: 'Row text' }] }] })
        expect(before.body[0].cells[0].content).toBe('Cell text')
    })

    it('inserts below a list item after the parent block, where a paragraph is allowed', () => {
        const { dispatch, ...deps } = fakeBlockEditor(['li'], inField('li', 'content', 0, 0))

        createBlockEditorAdapter(deps).insertBelow('<p>After</p>')

        expect(dispatch.insertBlocks.mock.calls[0].slice(1)).toEqual([4, undefined])
    })

    it('keeps acting on the captured range after the selection moved', () => {
        const editor = fakeBlockEditor(['a'], inField('a', 'content', 0, 5))
        const target = createBlockEditorAdapter(editor).captureSelection()
        editor.data.select().getSelectionStart = () => ({ clientId: 'c', attributeKey: 'content', offset: 1 })

        target.replaceSelection('<p>Opening</p>')

        expect(editor.dispatch.updateBlockAttributes).toHaveBeenCalledWith('a', { content: 'Opening paragraph here.' })
    })

    it('refuses to change a field that was edited since the range was captured', () => {
        const editor = fakeBlockEditor(['a'], inField('a', 'content', 0, 5))
        const target = createBlockEditorAdapter(editor).captureSelection()
        editor.list[0].attributes = { content: 'Typed more. First paragraph here.' }

        expect(() => target.replaceSelection('<p>x</p>')).toThrow('changed')
        expect(editor.dispatch.updateBlockAttributes).not.toHaveBeenCalled()
    })

    it('never splits a block on a secondary field such as a caption: the output goes in as lines', () => {
        const { dispatch, blocks, list, ...deps } = fakeBlockEditor(['t'], inField('t', 'caption', 0, 0))
        list[3].attributes.caption = 'Old caption'
        blocks.rawHandler.mockReturnValue([{ name: 'core/paragraph', html: '<p>One</p>' }, { name: 'core/paragraph', html: '<p>Two</p>' }])

        createBlockEditorAdapter({ ...deps, list, blocks }).replaceSelection('<p>One</p><p>Two</p>')

        expect(dispatch.replaceBlocks).not.toHaveBeenCalled()
        expect(dispatch.updateBlockAttributes).toHaveBeenCalledWith('t', { caption: 'One<br>Two' })
    })

    it('refuses to change a block that was removed since', () => {
        const editor = fakeBlockEditor(['a'], inField('a', 'content', 0, 5))
        const target = createBlockEditorAdapter(editor).captureSelection()
        editor.data.select().getBlock = () => null

        expect(() => target.replaceSelection('<p>x</p>')).toThrow('no longer in the post')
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

/**
 * A fake TinyMCE editor for captured selections, logging what happens in order.
 *
 * @param {boolean} collapsed Whether nothing is highlighted.
 * @param {boolean} sameBlock Whether the selection starts and ends in one block.
 * @returns {Object} The tinymce global, the editor and the log.
 */
function fakeCaptureTinymce(collapsed, sameBlock = true) {
    const log = []
    const first = { textContent: 'Whole paragraph.' }
    const second = { textContent: 'Other.' }
    const editor = {
        isHidden: () => false,
        focus: () => log.push('focus'),
        selection: {
            isCollapsed: () => collapsed,
            getStart: () => first,
            getEnd: () => (sameBlock ? first : second),
            getContent: () => ' part ',
            getBookmark: () => 'bookmark',
            moveToBookmark: (bookmark) => log.push(['moveToBookmark', bookmark]),
            select: (node, content) => log.push(['select', node.textContent, content]),
            setContent: (html) => log.push(['setContent', html]),
            getRng: () => ({ startContainer: 'node', startOffset: 3, endContainer: 'node', endOffset: 5 }),
            setRng: () => {},
        },
        undoManager: { transact: vi.fn((fn) => { log.push('transact'); fn() }) },
        dom: { getParent: (node) => node, isBlock: () => true, insertAfter: (fragment, node) => log.push(['insertAfter', fragment, node.textContent]), createFragment: (html) => `frag:${html}` },
        getBody: () => ({ contains: () => true }),
        getDoc: () => ({ createRange: () => ({ setStart() {}, setEnd() {}, toString: () => 'one two three four' }) }),
    }
    return { tinymce: { get: () => editor }, editor, log }
}

describe('classic editor adapter: captured selections', () => {
    it('captures the highlighted text, and puts the bookmark back before replacing in one undo step', () => {
        const { tinymce, log } = fakeCaptureTinymce(false)
        const target = createClassicEditorAdapter({ tinymce }).captureSelection()

        expect(target.text).toBe('part')
        expect(target.textBefore(2)).toBe('three four')
        target.replaceSelection('<p>new <em>text</em></p>')

        expect(log).toEqual(['focus', ['moveToBookmark', 'bookmark'], 'transact', ['setContent', 'new <em>text</em>']])
    })

    it('works on the whole block the cursor is in when nothing is highlighted', () => {
        const { tinymce, log } = fakeCaptureTinymce(true)
        const target = createClassicEditorAdapter({ tinymce }).captureSelection()

        expect(target.text).toBe('Whole paragraph.')
        target.replaceSelection('<p>Better.</p>')

        expect(log).toContainEqual(['select', 'Whole paragraph.', true])
        expect(log[log.length - 1]).toEqual(['setContent', 'Better.'])
    })

    it('keeps block HTML when the selection spans blocks, and inserts below the captured block', () => {
        const { tinymce, log } = fakeCaptureTinymce(false, false)
        const target = createClassicEditorAdapter({ tinymce }).captureSelection()

        target.replaceSelection('<p>One</p>')
        target.insertBelow('<p>Two</p>')

        expect(log).toContainEqual(['setContent', '<p>One</p>'])
        expect(log[log.length - 1]).toEqual(['insertAfter', 'frag:<p>Two</p>', 'Other.'])
    })

    it('refuses a change when the text changed since, or the Visual tab is hidden now', () => {
        const changed = fakeCaptureTinymce(false)
        const target = createClassicEditorAdapter({ tinymce: changed.tinymce }).captureSelection()
        changed.editor.selection.getContent = () => 'other words'
        expect(() => target.replaceSelection('<p>x</p>')).toThrow('changed')

        const hidden = fakeCaptureTinymce(false)
        const second = createClassicEditorAdapter({ tinymce: hidden.tinymce }).captureSelection()
        hidden.editor.isHidden = () => true
        expect(() => second.insertBelow('<p>x</p>')).toThrow('Visual tab')
        expect(hidden.log).not.toContain('transact')
    })

    it('captures the textarea selection of the Text tab', () => {
        const textarea = { value: 'Hello big world', selectionStart: 6, selectionEnd: 9, setRangeText: vi.fn() }
        const target = createClassicEditorAdapter({ tinymce: fakeTinymce(true).tinymce, textarea }).captureSelection()
        textarea.selectionStart = 0
        textarea.selectionEnd = 0

        expect(target.text).toBe('big')
        expect(target.textBefore(1)).toBe('big')
        target.replaceSelection('small')
        expect(textarea.setRangeText).toHaveBeenCalledWith('small', 6, 9, 'end')
    })

    it('keeps the spaces at the ends of a Text tab selection', () => {
        const textarea = { value: 'the schedule. working day', selectionStart: 13, selectionEnd: 21, setRangeText: vi.fn() }
        const target = createClassicEditorAdapter({ tinymce: fakeTinymce(true).tinymce, textarea }).captureSelection()

        expect(target.text).toBe('working')
        target.replaceSelection('busy')
        expect(textarea.setRangeText).toHaveBeenCalledWith('busy', 14, 21, 'end')
    })

    it('narrows a Visual tab selection to leave out the spaces at its ends', () => {
        const node = { nodeType: 3, data: 'the schedule. working day' }
        const range = {
            collapsed: false,
            startContainer: node,
            startOffset: 13,
            endContainer: node,
            endOffset: 22,
            setStart(container, offset) { this.startOffset = offset },
            setEnd(container, offset) { this.endOffset = offset },
        }
        const { tinymce, editor } = fakeCaptureTinymce(false)
        editor.selection.getRng = () => range
        editor.selection.setRng = vi.fn()

        createClassicEditorAdapter({ tinymce }).captureSelection()

        expect(range.startOffset).toBe(14)
        expect(range.endOffset).toBe(21)
        expect(editor.selection.setRng).toHaveBeenCalledWith(range)
    })

    it('unwraps exactly one paragraph only', () => {
        expect(unwrapSingleParagraph('<p>A <b>b</b></p>')).toBe('A <b>b</b>')
        expect(unwrapSingleParagraph('<p>A</p><p>B</p>')).toBe('<p>A</p><p>B</p>')
        expect(unwrapSingleParagraph('<ul><li>A</li></ul>')).toBe('<ul><li>A</li></ul>')
    })
})

describe('trimRange', () => {
    it('leaves the spaces at the ends of a range out of it', () => {
        expect(trimRange('the schedule. working day', 13, 22)).toEqual({ from: 14, to: 21 })
        expect(trimRange('a\u00a0b', 1, 3)).toEqual({ from: 2, to: 3 })
    })

    it('keeps a range of only spaces as it is', () => {
        expect(trimRange('a   b', 1, 4)).toEqual({ from: 1, to: 4 })
    })
})

describe('pickEditorAdapter', () => {
    it('picks the block editor when its store exists', () => {
        const { data, blocks, richText } = fakeBlockEditor()
        expect(pickEditorAdapter({ wp: { data, blocks, richText } }).kind).toBe('block')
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
    it('makes paragraphs and line breaks from plain text, and keeps closed inline tags', () => {
        expect(outputToHtml('One\nline\n\nTwo <b>x</b>')).toBe('<p>One<br>line</p>\n<p>Two <b>x</b></p>')
        expect(outputToHtml('Two < three')).toBe('<p>Two &lt; three</p>')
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
