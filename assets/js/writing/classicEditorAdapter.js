/**
 * Statute SEO - Editor adapter for the classic editor.
 *
 * Works on the TinyMCE editor of the Visual tab, and on the content textarea
 * when the Text tab is showing. Every change to the Visual tab is wrapped in
 * `undoManager.transact()`, so it is one undo step. TinyMCE sanitizes what it
 * inserts as well; the HTML given here is already sanitized by the caller.
 *
 * A captured selection keeps a TinyMCE bookmark and puts it back before a
 * change, and refuses the change when the text there changed meanwhile or
 * the Visual tab is no longer showing. With nothing highlighted, it is the block (paragraph, heading,
 * list item) the cursor is in. A single paragraph replacing text inside one
 * block goes in without its `<p>`, so a paragraph never ends up inside
 * another.
 *
 * @since 1.0.0
 */
import { assertEditorAdapter, htmlToText, lastWords, trimRange } from './editorAdapter'

const SINGLE_PARAGRAPH = /^\s*<p>((?:(?!<\/?p[\s>])[\s\S])*)<\/p>\s*$/i

/**
 * The inside of HTML that is one paragraph.
 *
 * @since 1.0.0
 *
 * @param {string} html HTML.
 * @returns {string} The paragraph's inner HTML, or the HTML unchanged when it is not exactly one paragraph.
 */
export function unwrapSingleParagraph(html) {
    const match = String(html).match(SINGLE_PARAGRAPH)
    return match ? match[1] : html
}

/**
 * Create the classic editor adapter.
 *
 * @since 1.0.0
 *
 * @param {Object} deps
 * @param {Object} deps.tinymce   The `tinymce` global.
 * @param {Object} [deps.textarea] The content textarea, used when the Visual tab is not showing.
 * @param {string} [deps.editorId] ID of the editor, `content` on the post screen.
 * @returns {Object} Adapter, see `editorAdapter.js`.
 */
export function createClassicEditorAdapter({ tinymce, textarea = null, editorId = 'content' }) {
    /**
     * The Visual tab's editor, when it is the one showing.
     *
     * @since 1.0.0
     *
     * @returns {Object|null} TinyMCE editor.
     */
    function visual() {
        const editor = tinymce && tinymce.get ? tinymce.get(editorId) : null
        return editor && !editor.isHidden() ? editor : null
    }

    /**
     * Text before the cursor in the Visual tab.
     *
     * @since 1.0.0
     *
     * @param {Object} editor   TinyMCE editor.
     * @param {number} maxWords Most words.
     * @returns {string} Text.
     */
    function visualTextBefore(editor, maxWords) {
        const range = editor.selection.getRng()
        const before = editor.getDoc().createRange()
        before.setStart(editor.getBody(), 0)
        before.setEnd(range.endContainer || range.startContainer, range.endContainer ? range.endOffset : range.startOffset)
        return lastWords(before.toString(), maxWords)
    }

    /**
     * Insert HTML after the block the selection ends in, in the Visual tab.
     *
     * @since 1.0.0
     *
     * @param {Object} editor TinyMCE editor.
     * @param {string} html   HTML.
     * @returns {void}
     */
    function visualInsertBelow(editor, html) {
        const block = editor.dom.getParent(editor.selection.getEnd(), editor.dom.isBlock)
        if (block) {
            editor.dom.insertAfter(editor.dom.createFragment(html), block)
        } else {
            editor.insertContent(html)
        }
    }

    /**
     * Leave the spaces at the ends of the Visual tab's selection out of it.
     *
     * Only the ends inside a text node move; the output of a command never
     * starts or ends with a space, so this keeps the spaces around a Replace.
     *
     * @since 1.0.0
     *
     * @param {Object} editor TinyMCE editor.
     * @returns {void}
     */
    function trimVisualSelection(editor) {
        const range = editor.selection.getRng()
        if (!range || range.collapsed) return
        const { startContainer: start, endContainer: end } = range
        const TEXT = 3
        if (start === end && start.nodeType === TEXT) {
            const trimmed = trimRange(start.data, range.startOffset, range.endOffset)
            range.setStart(start, trimmed.from)
            range.setEnd(end, trimmed.to)
        } else {
            if (start.nodeType === TEXT) range.setStart(start, trimRange(start.data, range.startOffset, start.data.length).from)
            if (end.nodeType === TEXT) range.setEnd(end, trimRange(end.data, 0, range.endOffset).to)
        }
        editor.selection.setRng(range)
    }

    /**
     * Capture the selection of the Visual tab.
     *
     * @since 1.0.0
     *
     * @param {Object} editor TinyMCE editor.
     * @returns {Object} Captured selection.
     */
    function captureVisual(editor) {
        trimVisualSelection(editor)
        const selection = editor.selection
        const collapsed = selection.isCollapsed()
        const isBlock = (node) => editor.dom.isBlock(node)
        const startBlock = editor.dom.getParent(selection.getStart(), isBlock)
        const oneBlock = Boolean(startBlock) && startBlock === editor.dom.getParent(selection.getEnd(), isBlock)
        const bookmark = selection.getBookmark(2, true)
        const text = collapsed ? (startBlock ? String(startBlock.textContent) : '') : String(selection.getContent({ format: 'text' }))
        const textBefore = visualTextBefore(editor, Number.MAX_SAFE_INTEGER)

        /**
         * Put the captured selection back.
         *
         * @since 1.0.0
         *
         * @returns {void}
         * @throws {Error} When the Visual tab is no longer showing, or the text changed since the selection was captured.
         */
        function restore() {
            // A change made in the hidden Visual tab would not be saved: the Text tab's textarea is.
            if (editor.isHidden()) throw new Error('The Visual tab is not showing.')
            editor.focus()
            selection.moveToBookmark(bookmark)
            if (collapsed && startBlock && editor.getBody().contains(startBlock)) selection.select(startBlock, true)
            const now = collapsed ? (startBlock ? String(startBlock.textContent) : '') : String(selection.getContent({ format: 'text' }))
            if (now !== text) throw new Error('The selected text changed since the command started.')
        }

        return {
            text: text.trim(),
            textBefore: (maxWords) => lastWords(textBefore, maxWords),
            replaceSelection(html) {
                restore()
                editor.undoManager.transact(() => selection.setContent(oneBlock ? unwrapSingleParagraph(html) : html))
            },
            insertBelow(html) {
                restore()
                editor.undoManager.transact(() => visualInsertBelow(editor, html))
            },
        }
    }

    /**
     * Capture the selection of the Text tab.
     *
     * @since 1.0.0
     *
     * @returns {Object} Captured selection.
     */
    function captureText() {
        const value = textarea ? textarea.value : ''
        // Spaces at the ends of the selection stay in the text around it.
        const { from: start, to: end } = textarea ? trimRange(value, textarea.selectionStart, textarea.selectionEnd) : { from: 0, to: 0 }
        return {
            text: value.slice(start, end).trim(),
            textBefore: (maxWords) => lastWords(htmlToText(value.slice(0, end)), maxWords),
            replaceSelection(html) {
                if (textarea) textarea.setRangeText(html, start, end, 'end')
            },
            insertBelow(html) {
                if (textarea) textarea.setRangeText('\n\n' + html, end, end, 'end')
            },
        }
    }

    /**
     * Capture the current selection.
     *
     * @since 1.0.0
     *
     * @returns {Object} See `captureSelection()` in `editorAdapter.js`.
     */
    function captureSelection() {
        const editor = visual()
        return editor ? captureVisual(editor) : captureText()
    }

    return assertEditorAdapter({
        kind: 'classic',

        getSelection() {
            const editor = visual()
            if (editor) return String(editor.selection.getContent({ format: 'text' })).trim()
            return textarea ? textarea.value.slice(textarea.selectionStart, textarea.selectionEnd).trim() : ''
        },

        getTextBefore(maxWords) {
            const editor = visual()
            if (editor) return visualTextBefore(editor, maxWords)
            return textarea ? lastWords(htmlToText(textarea.value.slice(0, textarea.selectionStart)), maxWords) : ''
        },

        getContent() {
            const editor = visual()
            return htmlToText(editor ? editor.getContent() : textarea ? textarea.value : '')
        },

        replaceSelection(html) {
            const editor = visual()
            if (editor) {
                editor.undoManager.transact(() => editor.selection.setContent(html))
            } else if (textarea) {
                textarea.setRangeText(html, textarea.selectionStart, textarea.selectionEnd, 'end')
            }
        },

        insertBelow(html) {
            const editor = visual()
            if (editor) {
                editor.undoManager.transact(() => visualInsertBelow(editor, html))
            } else if (textarea) {
                textarea.setRangeText('\n\n' + html, textarea.selectionEnd, textarea.selectionEnd, 'end')
            }
        },

        appendBlocks(html) {
            const editor = visual()
            if (editor) {
                editor.undoManager.transact(() => editor.setContent(editor.getContent() + html))
            } else if (textarea) {
                textarea.value = textarea.value + '\n\n' + html
            }
        },

        captureSelection,
    })
}
