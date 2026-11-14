/**
 * Statute SEO - Editor adapter for the classic editor.
 *
 * Works on the TinyMCE editor of the Visual tab, and on the content textarea
 * when the Text tab is showing. Every change to the Visual tab is wrapped in
 * `undoManager.transact()`, so it is one undo step. TinyMCE sanitizes what it
 * inserts as well; the HTML given here is already sanitized by the caller.
 *
 * @since 1.0.0
 */
import { assertEditorAdapter, htmlToText, lastWords } from './editorAdapter'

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
     * @returns {Object|null} TinyMCE editor.
     */
    function visual() {
        const editor = tinymce && tinymce.get ? tinymce.get(editorId) : null
        return editor && !editor.isHidden() ? editor : null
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
            if (editor) {
                const range = editor.selection.getRng()
                const before = editor.getDoc().createRange()
                before.setStart(editor.getBody(), 0)
                before.setEnd(range.startContainer, range.startOffset)
                return lastWords(before.toString(), maxWords)
            }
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
                editor.undoManager.transact(() => {
                    const block = editor.dom.getParent(editor.selection.getEnd(), editor.dom.isBlock)
                    if (block) {
                        editor.dom.insertAfter(editor.dom.createFragment(html), block)
                    } else {
                        editor.insertContent(html)
                    }
                })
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
    })
}
