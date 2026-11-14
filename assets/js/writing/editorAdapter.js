/**
 * Statute SEO - The editor adapter contract.
 *
 * Writing features never touch an editor directly: they call an adapter, so
 * the same popover, drawer and wizard work in the block editor and the
 * classic editor, and Elementor can implement the contract later without
 * changing them. An adapter has `kind` (`block`, `classic` or `elementor`) and:
 *
 * - `getSelection()`: the selected text, or an empty string.
 * - `getTextBefore(maxWords)`: the text before the cursor, at most `maxWords` words (for Continue writing).
 * - `getContent()`: the whole content as text.
 * - `replaceSelection(html)`: replace the selection with HTML, as one undo step.
 * - `insertBelow(html)`: add HTML after the selection (or the cursor's block), as one undo step.
 * - `appendBlocks(html)`: add HTML at the end of the content, as one undo step.
 * - `captureSelection()`: the current selection, kept for later. Returns
 *   `{ text, textBefore(maxWords), replaceSelection(html), insertBelow(html) }`:
 *   the selected text (the text of the block the cursor is in when nothing is
 *   selected), the text before the cursor, and the two changes, which act on
 *   the captured selection even when the user clicked elsewhere since. The
 *   inline commands capture the selection when a command starts, so Replace
 *   lands where the author chose.
 *
 * Every method that takes HTML receives HTML the caller already sanitized.
 *
 * @since 1.0.0
 */

export const ADAPTER_METHODS = ['getSelection', 'getTextBefore', 'getContent', 'replaceSelection', 'insertBelow', 'appendBlocks', 'captureSelection']

/**
 * Check that an object implements the adapter contract.
 *
 * @since 1.0.0
 *
 * @param {Object} adapter Candidate adapter.
 * @returns {Object} The adapter.
 * @throws {Error} Naming the missing method.
 */
export function assertEditorAdapter(adapter) {
    for (const method of ADAPTER_METHODS) {
        if (!adapter || typeof adapter[method] !== 'function') {
            throw new Error(`Editor adapter is missing ${method}().`)
        }
    }
    if (!adapter.kind) throw new Error('Editor adapter is missing kind.')
    return adapter
}

/**
 * A range of text without the whitespace at its ends.
 *
 * The output of a command never starts or ends with whitespace, so Replace
 * swaps only the selected words and keeps the spaces around them, even when
 * the selection took in a space at either end.
 *
 * @since 1.0.0
 *
 * @param {string} text Text the offsets point into.
 * @param {number} from Start offset.
 * @param {number} to   End offset.
 * @returns {{from: number, to: number}} The narrowed offsets; unchanged when the range holds only whitespace.
 */
export function trimRange(text, from, to) {
    const value = String(text)
    let start = from
    let end = to
    while (start < end && /\s/u.test(value[start])) start++
    while (end > start && /\s/u.test(value[end - 1])) end--
    return start === end ? { from, to } : { from: start, to: end }
}

/**
 * The last words of a text.
 *
 * @since 1.0.0
 *
 * @param {string} text     Text.
 * @param {number} maxWords Most words to keep.
 * @returns {string} The last `maxWords` words, in their original spacing.
 */
export function lastWords(text, maxWords) {
    const words = String(text).trim().split(/\s+/u).filter(Boolean)
    return words.length <= maxWords ? words.join(' ') : words.slice(-maxWords).join(' ')
}

/**
 * Plain text of an HTML string.
 *
 * @since 1.0.0
 *
 * @param {string} html HTML.
 * @returns {string} Text with tags removed and entities for the common characters decoded.
 */
export function htmlToText(html) {
    return String(html)
        .replace(/<(br|\/p|\/h[1-6]|\/li|\/blockquote)\s*\/?>/gi, '\n')
        .replace(/<[^>]*>/g, '')
        .replace(/&nbsp;/g, ' ')
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/&quot;/g, '"')
        .replace(/&amp;/g, '&')
        .trim()
}
