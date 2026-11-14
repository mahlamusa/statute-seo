/**
 * Statute SEO - The product description editors, as targets for AI text.
 *
 * The product screen's AI buttons work on a whole field: the description
 * (the post content) or the short description (the excerpt). A target reads
 * the field as text, replaces it, or adds to its end, each change one undo
 * step. In the classic product editor both fields are TinyMCE editors (or
 * their textareas on the Text tab). When a site edits products with the
 * block editor, the description is the block content and the short
 * description stays a TinyMCE editor in its meta box.
 *
 * @since 1.0.0
 */
import { htmlToText } from '../editorAdapter'

/**
 * A target for a TinyMCE editor and its textarea.
 *
 * @since 1.0.0
 *
 * @param {Object} deps
 * @param {Object} deps.tinymce  The `tinymce` global.
 * @param {Object} deps.textarea The editor's textarea.
 * @param {string} deps.editorId Editor ID: `content` or `excerpt`.
 * @returns {{getText: function(): string, replaceAll: function(string): void, append: function(string): void}} Target.
 */
export function createClassicFieldTarget({ tinymce, textarea, editorId }) {
    /**
     * The Visual tab's editor, when it is the one showing.
     *
     * @returns {Object|null} TinyMCE editor.
     */
    function visual() {
        const editor = tinymce && tinymce.get ? tinymce.get(editorId) : null
        return editor && !editor.isHidden() ? editor : null
    }

    /**
     * Tell WordPress the textarea changed, so the post knows it has unsaved changes.
     *
     * @returns {void}
     */
    function changed() {
        if (textarea && typeof Event === 'function') textarea.dispatchEvent(new Event('change', { bubbles: true }))
    }

    return {
        getText() {
            const editor = visual()
            return htmlToText(editor ? editor.getContent() : textarea ? textarea.value : '')
        },
        replaceAll(html) {
            const editor = visual()
            if (editor) {
                editor.undoManager.transact(() => editor.setContent(html))
                editor.save()
            } else if (textarea) {
                textarea.value = html
            }
            changed()
        },
        append(html) {
            const editor = visual()
            if (editor) {
                editor.undoManager.transact(() => editor.setContent(editor.getContent() + html))
                editor.save()
            } else if (textarea) {
                textarea.value = textarea.value.trim() === '' ? html : `${textarea.value}\n\n${html}`
            }
            changed()
        },
    }
}

/**
 * A target for the block editor's content.
 *
 * @since 1.0.0
 *
 * @param {Object} deps
 * @param {Object} deps.data   `wp.data`: `select` and `dispatch`.
 * @param {Object} deps.blocks `wp.blocks`: `rawHandler`, `createBlock` and `getBlockContent`.
 * @returns {{getText: function(): string, replaceAll: function(string): void, append: function(string): void}} Target.
 */
export function createBlockFieldTarget({ data, blocks }) {
    const STORE = 'core/block-editor'

    /**
     * Blocks for an HTML string.
     *
     * @param {string} html Sanitized HTML.
     * @returns {Object[]} Blocks; a paragraph holding the HTML when it makes none.
     */
    function toBlocks(html) {
        const list = blocks.rawHandler({ HTML: html })
        return list.length > 0 ? list : [blocks.createBlock('core/paragraph', { content: html })]
    }

    return {
        getText() {
            return data.select(STORE).getBlocks().map((block) => htmlToText(blocks.getBlockContent(block))).join('\n\n').trim()
        },
        replaceAll(html) {
            const ids = data.select(STORE).getBlocks().map((block) => block.clientId)
            if (ids.length > 0) data.dispatch(STORE).replaceBlocks(ids, toBlocks(html))
            else data.dispatch(STORE).insertBlocks(toBlocks(html), 0)
        },
        append(html) {
            data.dispatch(STORE).insertBlocks(toBlocks(html), data.select(STORE).getBlockCount())
        },
    }
}

/**
 * The product name as the user has it now.
 *
 * @since 1.0.0
 *
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {string} Title from the classic title field or the block editor, or an empty string.
 */
export function currentProductName(env = window) {
    const field = env.document ? env.document.getElementById('title') : null
    if (field) return String(field.value || '')
    try {
        const editor = env.wp && env.wp.data ? env.wp.data.select('core/editor') : null
        if (editor && editor.getEditedPostAttribute) return String(editor.getEditedPostAttribute('title') || '')
    } catch (error) {
        // No block editor on this screen.
    }
    return ''
}
