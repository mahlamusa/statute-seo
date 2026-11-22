import '@/css/z-index.css'

/**
 * Injection key of the host that dialogs of an app render into.
 *
 * An app whose styles are scoped to its own root, such as the SEO drawer,
 * provides a function that returns a dialog layer host inside that root, so
 * its dialogs keep the app's tokens and utility classes. Without it, dialogs
 * render into the body-level dialog layer.
 *
 * @since 1.0.0
 *
 * @type {symbol}
 */
export const DIALOG_CONTAINER = Symbol('statuteSeoDialogContainer')

/**
 * Body-level host element for an overlay layer of the stacking scale.
 *
 * ant-design-vue renders toasts and modals into `document.body` with its own
 * z-index (1000 to 1010), which puts them under the SEO drawer. Passing this
 * host as their `getContainer` lifts them to the layer's place in the scale
 * in `assets/css/z-index.css`. The host is created once and reused.
 *
 * @since 1.0.0
 *
 * @param {'dialog'|'toast'} name Layer name.
 *
 * @returns {HTMLElement} The layer's host element.
 */
export function overlayLayer(name) {
    const id = `statute-seo-layer-${name}`
    let layer = document.getElementById(id)
    if (!layer) {
        layer = document.createElement('div')
        layer.id = id
        layer.className = `statute-seo-layer statute-seo-layer--${name}`
        document.body.appendChild(layer)
    }
    return layer
}
