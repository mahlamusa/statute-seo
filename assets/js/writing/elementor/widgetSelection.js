/**
 * Statute SEO - The text selected in an Elementor widget.
 *
 * An author selects text in a Text Editor or Heading widget either in the
 * preview (Elementor's inline editing) or, for the Text Editor, in the
 * panel's visual editor. Either way the selection is described the same way
 * for {@see replaceTextRange}: its text, the text before it in the widget,
 * and the number of non-whitespace characters before it.
 *
 * @since 1.0.0
 */
import { countVisible } from './htmlTextRange'

// When each tracked document's selection last changed, as a running count.
const changed = new WeakMap()
let clock = 0

/**
 * Record when a document's selection changes, so the newest selection wins.
 *
 * @since 1.0.0
 *
 * @param {Document|null} doc The preview's document or a panel editor's.
 * @returns {void}
 */
export function trackSelectionChanges(doc) {
    if (!doc || changed.has(doc) || typeof doc.addEventListener !== 'function') return
    changed.set(doc, 0)
    doc.addEventListener('selectionchange', () => changed.set(doc, ++clock))
}

/**
 * When a document's selection last changed.
 *
 * @since 1.0.0
 *
 * @param {Document|null} doc Document.
 * @returns {number} Count; 0 when untracked or unchanged.
 */
function changedAt(doc) {
    return (doc && changed.get(doc)) || 0
}

/**
 * Describe a DOM range inside a root element.
 *
 * @since 1.0.0
 *
 * @param {Range}   range Selected range.
 * @param {Element} root  The element holding the widget's content.
 * @returns {{text: string, before: string, offset: number}|null} The selection, or null when it is empty.
 */
export function describeRange(range, root) {
    const text = String(range.toString())
    if (text.trim() === '') return null

    const before = root.ownerDocument.createRange()
    before.setStart(root, 0)
    before.setEnd(range.startContainer, range.startOffset)
    const prefix = String(before.toString())
    return { text, before: prefix, offset: countVisible(prefix) }
}

/**
 * The selection inside a widget.
 *
 * Both the panel's visual editor and the preview keep their selection
 * after the author clicks elsewhere, so when both have one inside the
 * widget, the one that changed last wins (the panel's on a tie).
 *
 * @since 1.0.0
 *
 * @param {Object}      options
 * @param {Object}      options.container   Elementor container of the widget.
 * @param {string}      options.key         The widget's content setting, `editor` or `title`.
 * @param {Object|null} [options.panelEditor] The panel's TinyMCE editor, when the panel shows one.
 * @returns {{text: string, before: string, offset: number}|null} The selection, or null when nothing in the widget is selected.
 */
export function readWidgetSelection({ container, key, panelEditor = null }) {
    try {
        const panel = panelEditor && !panelEditor.isHidden() && !panelEditor.selection.isCollapsed()
            ? describeRange(panelEditor.selection.getRng(), panelEditor.getBody())
            : null
        const preview = previewSelection(container, key)
        if (panel && preview) {
            return changedAt(preview.doc) > changedAt(panelEditor.getDoc()) ? preview.found : panel
        }
        return panel || (preview ? preview.found : null)
    } catch (error) {
        // A preview or editor that is gone or changed shape: act on the whole widget.
        return null
    }
}

/**
 * The preview's selection, when it is inside the widget.
 *
 * @since 1.0.0
 *
 * @param {Object} container Elementor container of the widget.
 * @param {string} key       The widget's content setting.
 * @returns {{found: Object, doc: Document}|null} The described selection and the preview's document.
 */
function previewSelection(container, key) {
    const el = container && container.view ? container.view.el : null
    const root = el ? el.querySelector(`[data-elementor-setting-key="${key}"]`) : null
    const selection = root ? root.ownerDocument.defaultView.getSelection() : null
    if (!selection || selection.rangeCount === 0 || selection.isCollapsed) return null

    const range = selection.getRangeAt(0)
    const found = root.contains(range.commonAncestorContainer) ? describeRange(range, root) : null
    return found ? { found, doc: root.ownerDocument } : null
}
