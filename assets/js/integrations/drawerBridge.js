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
 * The save listener of each screen, per event target.
 *
 * @since 1.0.0
 *
 * @type {WeakMap<EventTarget, Map<string, {ctx: Object, stop: function}>>}
 */
const wired = new WeakMap()

/**
 * Refresh a row of the host screen whenever the drawer saves it.
 *
 * Saves of another object type are ignored, so a term save never refreshes
 * the article with the same ID. A screen gets one listener per target, so
 * the column cells and the row actions can each call this and a save still
 * refreshes the row once; a later call only swaps in its context.
 *
 * @since 1.0.0
 *
 * @param {Object} ctx Host context with `refresh( ids )` and `screen`.
 * @param {Window} [target] Event target the drawer dispatches on.
 * @returns {function} Stops listening, for every caller on that screen.
 */
export function refreshOnSave(ctx, target = window) {
    if (!wired.has(target)) wired.set(target, new Map())
    const screens = wired.get(target)
    const current = screens.get(ctx.screen)
    if (current) {
        current.ctx = ctx
        return current.stop
    }

    const entry = { ctx, stop: null }
    const listener = (event) => {
        const detail = event.detail || {}
        const id = parseInt(detail.id, 10)
        const type = SCREEN_TYPES[entry.ctx.screen]
        if (!id || (type && detail.type !== type)) return
        entry.ctx.refresh([id])
    }

    entry.stop = () => {
        target.removeEventListener('statute-seo:saved', listener)
        if (screens.get(ctx.screen) === entry) screens.delete(ctx.screen)
    }
    screens.set(ctx.screen, entry)
    target.addEventListener('statute-seo:saved', listener)

    return entry.stop
}
