/**
 * Statute SEO - SEO bulk actions of the Licensio Knowledge Base Articles app.
 *
 * Optimize SEO, Generate SEO titles and descriptions and Run SEO Audit hand
 * the selected articles to the SEO drawer app, which opens the Posts list
 * dialogs or queues the audits (see seo-drawer/triggers/hostBulk.js). Once
 * the work is queued, the selection is cleared and the selected rows refresh.
 * The bulk bar stays busy until the dialog is open or the audits are queued,
 * never while the user is still in a dialog. The bulk progress banner
 * refreshes the rows of a bulk run's articles as their new values arrive.
 * The request carries the article labels, so the audit and optimize
 * notices say Articles rather than posts.
 *
 * @since 1.0.0
 */
import { rememberContext } from './articleBulkBanner'

/**
 * Bulk action keys, as PHP declares them, and the drawer action each runs.
 *
 * @since 1.0.0
 */
export const BULK_ACTIONS = Object.freeze({
    'statute-seo/optimize': 'optimize',
    'statute-seo/meta': 'meta',
    'statute-seo/audit': 'audit',
})

/**
 * Event the drawer app runs the bulk actions on.
 *
 * @since 1.0.0
 */
export const HOST_BULK_EVENT = 'statute-seo:bulk'

/**
 * Ask the SEO drawer app to run a bulk action.
 *
 * @since 1.0.0
 *
 * @param {string}   action   `optimize`, `meta` or `audit`.
 * @param {number[]} ids      Selected articles.
 * @param {{singular: string, plural: string}} labels The article post type's labels.
 * @param {Function} onQueued Called once the work is queued.
 * @param {Window}   [target] Event target the drawer listens on.
 * @returns {Promise<void>} Settles when the drawer's run does.
 */
export function requestBulk(action, ids, labels, onQueued, target = window) {
    const detail = { action, ids, labels, onQueued, result: undefined }
    const event = new CustomEvent(HOST_BULK_EVENT, { detail, cancelable: true })

    if (target.dispatchEvent(event)) {
        return Promise.reject(new Error('The Statute SEO drawer is not loaded.'))
    }

    return Promise.resolve(detail.result)
}

/**
 * Create the bulk action handlers of the Articles app.
 *
 * @since 1.0.0
 *
 * @param {{singular: string, plural: string}} labels The article post type's labels, as PHP localises them.
 * @param {Window} [target] Event target the drawer listens on.
 * @returns {Object<string, {run: function}>} Handlers keyed by bulk action key.
 */
export function articleBulkActions(labels, target = window) {
    const handlers = {}

    for (const [key, action] of Object.entries(BULK_ACTIONS)) {
        handlers[key] = {
            run(ids, ctx) {
                rememberContext(ctx)
                return requestBulk(action, ids, labels, () => {
                    ctx.clearSelection()
                    return ctx.refresh(ids)
                }, target)
            },
        }
    }

    return handlers
}
