/**
 * Statute SEO - Find a block on the screen, for the inline Content AI panel.
 *
 * The block editor canvas may be in an iframe (`editor-canvas`), so a block's
 * element is looked up in the page and in that frame, and its position is
 * turned into page viewport coordinates.
 *
 * @since 1.0.0
 */

/**
 * The element of a block, and the frame it is in.
 *
 * @since 1.0.0
 *
 * @param {string}   clientId Block client ID.
 * @param {Document} [doc]    The page document.
 * @returns {{element: Element, frame: Element|null}|null} The element and its iframe, or null when it is not on the screen.
 */
export function findBlockElement(clientId, doc = document) {
    const id = `block-${clientId}`
    const element = doc.getElementById(id)
    if (element) return { element, frame: null }

    const frame = doc.querySelector('iframe[name="editor-canvas"]')
    const inner = frame && frame.contentDocument ? frame.contentDocument.getElementById(id) : null
    return inner ? { element: inner, frame } : null
}

/**
 * Where the panel of a block goes: the highlighted text inside the block, or the block itself.
 *
 * @since 1.0.0
 *
 * @param {string}   clientId Block client ID.
 * @param {Document} [doc]    The page document.
 * @returns {{top: number, bottom: number, left: number}|null} Viewport pixels, or null when the block is not on the screen.
 */
export function blockAnchor(clientId, doc = document) {
    const found = findBlockElement(clientId, doc)
    if (!found) return null

    const { element, frame } = found
    const selection = element.ownerDocument.getSelection()
    let rect = element.getBoundingClientRect()
    if (selection && selection.rangeCount > 0 && !selection.isCollapsed && element.contains(selection.anchorNode)) {
        const range = selection.getRangeAt(0).getBoundingClientRect()
        if (range.width > 0 || range.height > 0) rect = range
    }

    const offset = frame ? frame.getBoundingClientRect() : { top: 0, left: 0 }
    return { top: rect.top + offset.top, bottom: rect.bottom + offset.top, left: rect.left + offset.left }
}

/**
 * Put focus back in a block.
 *
 * @since 1.0.0
 *
 * @param {string}   clientId Block client ID.
 * @param {Document} [doc]    The page document.
 * @returns {void}
 */
export function focusBlock(clientId, doc = document) {
    const found = findBlockElement(clientId, doc)
    if (!found) return
    const { element } = found
    const editable = element.isContentEditable ? element : element.querySelector('[contenteditable="true"]')
    ;(editable || element).focus({ preventScroll: true })
}
