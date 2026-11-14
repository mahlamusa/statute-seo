/**
 * Statute SEO - Editor adapter for the block editor.
 *
 * Works on the selection the block editor keeps in its store, so it also
 * works when the editor canvas is in an iframe. Two kinds of selection:
 *
 * - A text range inside one rich text field of one block (a paragraph, a
 *   heading, a list item, a table cell). With nothing highlighted, the range
 *   is the whole field the cursor is in. Replacing splices the new text into
 *   the field with Gutenberg's rich text API and updates the block in one
 *   `updateBlockAttributes` call. When the new text is more than one
 *   paragraph (a list, several paragraphs), a paragraph or heading is split
 *   around the range and the new blocks go in between, in one
 *   `replaceBlocks` call; in any other field (a list item, a table cell, a
 *   caption) the new text goes into the field as lines. A change is refused
 *   when the field was edited since the selection was captured, so it never
 *   lands on the wrong words.
 * - Whole blocks (several blocks selected, or a block selected without a
 *   text cursor). Replacing turns the HTML into blocks with Gutenberg's own
 *   paste handling (`rawHandler`), which also strips what blocks cannot
 *   hold, in one `replaceBlocks` call.
 *
 * Either way a change is one undo step. New blocks are inserted after the
 * selection at the nearest level that allows them. The `wp.data`,
 * `wp.blocks` and `wp.richText` APIs are the ones WordPress already loads,
 * passed in so the adapter can be tested.
 *
 * @since 1.0.0
 */
import { assertEditorAdapter, htmlToText, lastWords, trimRange } from './editorAdapter'
import { escapeHtml } from './outputHtml'

const STORE = 'core/block-editor'

// Blocks that may be split around a range: plain text blocks whose text is their `content`.
const SPLITTABLE = ['core/paragraph', 'core/heading']

/**
 * Read a value at a dotted path, such as `body.0.cells.1.content`.
 *
 * @since 1.0.0
 *
 * @param {Object} object Object.
 * @param {string} path   Dotted path.
 * @returns {*} The value, or undefined when the path does not exist.
 */
function readPath(object, path) {
    return path.split('.').reduce((value, key) => (value === null || value === undefined ? undefined : value[key]), object)
}

/**
 * The attributes to update to set a value at a dotted path.
 *
 * Copies every object and array on the path, so the block's current
 * attributes are never changed in place.
 *
 * @since 1.0.0
 *
 * @param {Object} attributes Block attributes.
 * @param {string} path       Dotted path.
 * @param {*}      value      New value.
 * @returns {Object} The top-level attribute to update, with the value set inside it.
 */
function writePath(attributes, path, value) {
    const [head, ...rest] = path.split('.')
    const set = (object, keys) => {
        const copy = Array.isArray(object) ? object.slice() : { ...object }
        const [key, ...more] = keys
        copy[key] = more.length > 0 ? set(object[key], more) : value
        return copy
    }
    return { [head]: rest.length > 0 ? set(attributes[head], rest) : value }
}

/**
 * Create the block editor adapter.
 *
 * @since 1.0.0
 *
 * @param {Object} deps
 * @param {Object} deps.data     `wp.data`: `select` and `dispatch`.
 * @param {Object} deps.blocks   `wp.blocks`: `rawHandler`, `createBlock`, `cloneBlock` and `getBlockContent`.
 * @param {Object} deps.richText `wp.richText`: `create`, `slice`, `insert`, `getTextContent` and `toHTMLString`.
 * @returns {Object} Adapter, see `editorAdapter.js`.
 */
export function createBlockEditorAdapter({ data, blocks, richText }) {
    const editor = () => data.select(STORE)
    const actions = () => data.dispatch(STORE)

    /**
     * Blocks for an HTML string.
     *
     * @since 1.0.0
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
     * @since 1.0.0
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
     * @since 1.0.0
     *
     * @returns {string[]} IDs, in document order.
     */
    function selectedIds() {
        const ids = editor().getSelectedBlockClientIds()
        return Array.isArray(ids) ? ids : []
    }

    /**
     * Text of the top-level blocks before the one that holds a block.
     *
     * @since 1.0.0
     *
     * @param {string|null} clientId Block, or null for no block.
     * @param {boolean} including Whether to include the top-level block itself.
     * @returns {string} Text.
     */
    function textOfBlocksBefore(clientId, including) {
        const all = editor().getBlocks()
        const index = clientId ? all.findIndex((block) => block.clientId === editor().getBlockHierarchyRootClientId(clientId)) : -1
        const before = index === -1 ? all : all.slice(0, including ? index + 1 : index)
        return before.map(blockText).join('\n\n')
    }

    /**
     * The text range the store's selection marks in one rich text field.
     *
     * @since 1.0.0
     *
     * @returns {Object|null} `{ clientId, key, block, record, from, to, cursor }`, or null when the selection is not inside one field.
     */
    function captureRange() {
        const start = editor().getSelectionStart() || {}
        const end = editor().getSelectionEnd() || {}
        if (!start.clientId || start.clientId !== end.clientId || !start.attributeKey || start.attributeKey !== end.attributeKey) return null

        const block = editor().getBlock(start.clientId)
        const value = block ? readPath(block.attributes, start.attributeKey) : undefined
        if (value === undefined || value === null || typeof value === 'object' && typeof value.toHTMLString !== 'function') return null

        const record = richText.create({ html: value })
        const startOffset = typeof start.offset === 'number' ? start.offset : 0
        const endOffset = typeof end.offset === 'number' ? end.offset : startOffset
        let from = Math.min(startOffset, endOffset)
        let to = Math.max(startOffset, endOffset)
        const cursor = to
        // Nothing highlighted: the command works on the whole field.
        if (from === to) {
            from = 0
            to = record.text.length
        }
        // Spaces at the ends of the selection stay in the text around it.
        const trimmed = trimRange(record.text, from, to)
        return { clientId: start.clientId, key: start.attributeKey, block, record, from: trimmed.from, to: trimmed.to, cursor }
    }

    /**
     * The block a captured selection was made in, as it is now.
     *
     * @since 1.0.0
     *
     * @param {string} clientId Block client ID.
     * @returns {Object} Block.
     * @throws {Error} When the block was removed since.
     */
    function currentBlock(clientId) {
        const block = editor().getBlock(clientId)
        if (!block) throw new Error('The selected block is no longer in the post.')
        return block
    }

    /**
     * Insert blocks after a block, at the nearest level that allows all of them.
     *
     * A paragraph cannot go inside a list or a table, so after a list item
     * it goes after the list.
     *
     * @since 1.0.0
     *
     * @param {string}   clientId Block to insert after.
     * @param {Object[]} list     Blocks to insert.
     * @returns {void}
     */
    function insertAfter(clientId, list) {
        let current = clientId
        for (;;) {
            const root = editor().getBlockRootClientId(current) || undefined
            if (!root || list.every((block) => editor().canInsertBlockType(block.name, root))) {
                actions().insertBlocks(list, editor().getBlockIndex(current) + 1, root)
                return
            }
            current = root
        }
    }

    /**
     * The field of a captured range as it is now.
     *
     * @since 1.0.0
     *
     * @param {Object} range Captured range.
     * @returns {{block: Object, record: Object}} The block and the field's rich text value.
     * @throws {Error} When the block was removed or the field changed since the range was captured.
     */
    function currentField(range) {
        const block = currentBlock(range.clientId)
        const record = richText.create({ html: readPath(block.attributes, range.key) })
        if (record.text !== range.record.text) throw new Error('The selected text changed since the command started.')
        return { block, record }
    }

    /**
     * Put a rich text value into a range of a field, as one undo step.
     *
     * @since 1.0.0
     *
     * @param {Object} range  Captured range.
     * @param {Object} insert Rich text value to put in.
     * @returns {void}
     */
    function splice(range, insert) {
        const { block, record } = currentField(range)
        const value = richText.insert(record, insert, range.from, range.to)
        const store = actions()
        // A change right after typing in the same field would otherwise join the typing's undo step.
        if (typeof store.__unstableMarkLastChangeAsPersistent === 'function') store.__unstableMarkLastChangeAsPersistent()
        store.updateBlockAttributes(range.clientId, writePath(block.attributes, range.key, richText.toHTMLString({ value })))
    }

    /**
     * Replace a range of a field with HTML.
     *
     * @since 1.0.0
     *
     * @param {Object} range Captured range.
     * @param {string} html  Sanitized HTML.
     * @returns {void}
     */
    function replaceRange(range, html) {
        const list = toBlocks(html)

        if (list.length === 1 && list[0].name === 'core/paragraph') {
            splice(range, richText.create({ html: list[0].attributes.content }))
            return
        }

        const { block, record } = currentField(range)
        const root = editor().getBlockRootClientId(range.clientId) || undefined
        const splittable = SPLITTABLE.includes(block.name) && range.key === 'content' && (block.innerBlocks || []).length === 0
        if (splittable && [block, ...list].every((item) => editor().canInsertBlockType(item.name, root))) {
            const length = record.text.length
            const around = []
            if (range.from > 0) around.push(blocks.cloneBlock(block, { content: richText.toHTMLString({ value: richText.slice(record, 0, range.from) }) }))
            const after = range.to < length ? [blocks.cloneBlock(block, { content: richText.toHTMLString({ value: richText.slice(record, range.to, length) }) })] : []
            actions().replaceBlocks([range.clientId], [...around, ...list, ...after])
            return
        }

        // Splitting is not possible here (a list item, a table cell, a caption or a citation): keep the text, one line per paragraph or item.
        const lines = list.map(blockText).join('\n').split('\n').map((line) => line.trim()).filter(Boolean)
        splice(range, richText.create({ html: lines.map(escapeHtml).join('<br>') }))
    }

    /**
     * Capture the current selection.
     *
     * @since 1.0.0
     *
     * @returns {Object} See `captureSelection()` in `editorAdapter.js`.
     */
    function captureSelection() {
        const range = captureRange()

        if (range) {
            const text = richText.getTextContent(richText.slice(range.record, range.from, range.to)).trim()
            const textUpToCursor = richText.getTextContent(richText.slice(range.record, 0, range.cursor))
            return {
                text,
                textBefore: (maxWords) => lastWords(`${textOfBlocksBefore(range.clientId, false)}\n\n${textUpToCursor}`, maxWords),
                replaceSelection: (html) => replaceRange(range, html),
                insertBelow: (html) => insertAfter(range.clientId, toBlocks(html)),
            }
        }

        const ids = selectedIds()
        return {
            text: editor().getBlocksByClientId(ids).map(blockText).join('\n\n').trim(),
            textBefore: (maxWords) => lastWords(textOfBlocksBefore(ids.length > 0 ? ids[0] : null, true), maxWords),
            replaceSelection(html) {
                if (ids.length === 0) throw new Error('Nothing is selected.')
                ids.forEach(currentBlock)
                actions().replaceBlocks(ids, toBlocks(html))
            },
            insertBelow(html) {
                if (ids.length === 0) {
                    actions().insertBlocks(toBlocks(html), editor().getBlockCount())
                    return
                }
                insertAfter(currentBlock(ids[ids.length - 1]).clientId, toBlocks(html))
            },
        }
    }

    return assertEditorAdapter({
        kind: 'block',

        getSelection() {
            return captureSelection().text
        },

        getTextBefore(maxWords) {
            return captureSelection().textBefore(maxWords)
        },

        getContent() {
            return editor().getBlocks().map(blockText).join('\n\n').trim()
        },

        replaceSelection(html) {
            captureSelection().replaceSelection(html)
        },

        insertBelow(html) {
            captureSelection().insertBelow(html)
        },

        appendBlocks(html) {
            actions().insertBlocks(toBlocks(html), editor().getBlockCount())
        },

        captureSelection,
    })
}
