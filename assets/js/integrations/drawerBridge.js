/**
 * Statute SEO - Drawer bridge for host apps.
 *
 * Opens the SEO drawer from another plugin's screen and refreshes that
 * screen's rows after a drawer save. The drawer listens for
 * `statute-seo:open` and dispatches `statute-seo:saved` on the window.
 *
 * @since 1.0.0
 */

/**
 * Drawer object type each Licensio Knowledge Base screen lists.
 *
 * @since 1.0.0
 */
export const SCREEN_TYPES = Object.freeze({
    articles: 'post',
    categories: 'term',
    tags: 'term',
})

/**
 * Open the SEO drawer for one object.
 *
 * @since 1.0.0
 *
 * @param {number} id Object ID.
 * @param {string} type Object type: `post` or `term`.
 * @param {Window} [target] Event target the drawer listens on.
 * @returns {void}
 */
export function openSeoDrawer(id, type, target = window) {
    target.dispatchEvent(new CustomEvent('statute-seo:open', { detail: { id, type } }))
}

/**
 * Refresh a row of the host screen whenever the drawer saves it.
 *
 * Saves of another object type are ignored, so a term save never refreshes
 * the article with the same ID.
 *
 * @since 1.0.0
 *
 * @param {Object} ctx Host context with `refresh( ids )` and `screen`.
 * @param {Window} [target] Event target the drawer dispatches on.
 * @returns {function} Stops listening.
 */
export function refreshOnSave(ctx, target = window) {
    const listener = (event) => {
        const detail = event.detail || {}
        const id = parseInt(detail.id, 10)
        const type = SCREEN_TYPES[ctx.screen]
        if (!id || (type && detail.type !== type)) return
        ctx.refresh([id])
    }

    target.addEventListener('statute-seo:saved', listener)

    return () => target.removeEventListener('statute-seo:saved', listener)
}
