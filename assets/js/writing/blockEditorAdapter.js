/**
 * Statute SEO - Editor adapter for the block editor.
 *
 * Works on whole blocks: a selection is the selected block or blocks, and
 * replacing or inserting turns the HTML into blocks with Gutenberg's own
 * paste handling (`rawHandler`), which also strips what blocks cannot hold.
 * Replacing is one `replaceBlocks` call, so it is one undo step. The `wp.data`
 * and `wp.blocks` APIs are the ones WordPress already loads, passed in so the
 * adapter can be tested.
 *
 * @since 1.0.0
 */
import { assertEditorAdapter, htmlToText, lastWords } from './editorAdapter'

const STORE = 'core/block-editor'

/**
 * Create the block editor adapter.
 *
 * @since 1.0.0
 *
 * @param {Object}   deps
 * @param {Object}   deps.data   `wp.data`: `select` and `dispatch`.
 * @param {Object}   deps.blocks `wp.blocks`: `rawHandler`, `createBlock` and `getBlockContent`.
 * @param {function} [deps.getDomSelection] Returns the browser's selection.
 * @returns {Object} Adapter, see `editorAdapter.js`.
 */
export function createBlockEditorAdapter({ data, blocks, getDomSelection = () => window.getSelection() }) {
    const editor = () => data.select(STORE)
    const actions = () => data.dispatch(STORE)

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

    /**
     * Text of a block.
     *
     * @param {Object} block Block.
     * @returns {string} Plain text.
     */
    function blockText(block) {
        return htmlToText(blocks.getBlockContent(block))
    }

    /**
     * Client IDs of the selected blocks.
     *
     * @returns {string[]} IDs, in document order.
     */
    function selectedIds() {
        const ids = editor().getSelectedBlockClientIds()
        return Array.isArray(ids) ? ids : []
    }

    return assertEditorAdapter({
        kind: 'block',

        getSelection() {
            const dom = getDomSelection()
            const text = dom && !dom.isCollapsed ? String(dom.toString()).trim() : ''
            if (text !== '') return text
            return editor().getBlocksByClientId(selectedIds()).map(blockText).join('\n\n').trim()
        },

        getTextBefore(maxWords) {
            const ids = selectedIds()
            const all = editor().getBlocks()
            const index = ids.length > 0 ? all.findIndex((block) => block.clientId === editor().getBlockHierarchyRootClientId(ids[0])) : -1
            const before = index === -1 ? all : all.slice(0, index + 1)
            return lastWords(before.map(blockText).join('\n\n'), maxWords)
        },

        getContent() {
            return editor().getBlocks().map(blockText).join('\n\n').trim()
        },

        replaceSelection(html) {
            const ids = selectedIds()
            if (ids.length === 0) throw new Error('Nothing is selected.')
            actions().replaceBlocks(ids, toBlocks(html))
        },

        insertBelow(html) {
            const ids = selectedIds()
            if (ids.length === 0) {
                actions().insertBlocks(toBlocks(html), editor().getBlockCount())
                return
            }
            const last = ids[ids.length - 1]
            actions().insertBlocks(toBlocks(html), editor().getBlockIndex(last) + 1, editor().getBlockRootClientId(last) || undefined)
        },

        appendBlocks(html) {
            actions().insertBlocks(toBlocks(html), editor().getBlockCount())
        },
    })
}
