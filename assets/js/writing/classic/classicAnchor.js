/**
 * Statute SEO - Where the inline Content AI panel goes in the classic editor.
 *
 * @since 1.0.0
 */

/**
 * The selection of a TinyMCE editor in page viewport coordinates.
 *
 * The editor's content is in an iframe, so the selection's position inside
 * it is moved by the iframe's position. A caret with no size (an empty
 * line) falls back to the block it is in.
 *
 * @since 1.0.0
 *
 * @param {Object} editor TinyMCE editor.
 * @returns {{top: number, bottom: number, left: number}|null} Viewport pixels, or null when the editor has no frame on the screen.
 */
export function classicAnchor(editor) {
    const frame = editor.iframeElement || null
    if (!frame) return null

    let rect = editor.selection.getRng().getBoundingClientRect()
    if (rect.width === 0 && rect.height === 0) {
        const block = editor.dom.getParent(editor.selection.getNode(), editor.dom.isBlock)
        rect = (block || editor.getBody()).getBoundingClientRect()
    }

    const offset = frame.getBoundingClientRect()
    const top = Math.max(offset.top, Math.min(rect.top + offset.top, offset.bottom))
    const bottom = Math.max(offset.top, Math.min(rect.bottom + offset.top, offset.bottom))
    return { top, bottom, left: rect.left + offset.left }
}
