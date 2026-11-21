/**
 * Statute SEO - Bulk progress banner of the Licensio Knowledge Base Articles app.
 *
 * Shows the Posts list progress banner (lib/bulkBanner.js) on the Articles
 * app, so a bulk titles and descriptions run started there shows its
 * progress and offers the review list when it ends, or whenever suggestions
 * from earlier runs wait for review. The KB extension API has
 * no place for a page-level notice, so the banner goes in the app's page
 * body, below the page title and above the toolbar, the bulk bar and the
 * list: in the page flow, under the sticky KB header, never over it. The
 * list's refreshes replace only the rows, so the banner stays.
 *
 * The rows of articles that got new values are refreshed through the app's
 * `ctx.refresh( ids )`. The app hands `ctx` only to extension handlers, so
 * the column cells and the bulk actions pass theirs on with rememberContext().
 *
 * @since 1.0.0
 */
import { createBulkBanner } from '../lib/bulkBanner'

/**
 * The last app context a Statute SEO handler got.
 *
 * @since 1.0.0
 *
 * @type {Object|null}
 */
let context = null

/**
 * Keep the app context, to refresh rows from the banner.
 *
 * @since 1.0.0
 *
 * @param {Object} ctx Extension context with `refresh( ids )`.
 * @returns {void}
 */
export function rememberContext(ctx) {
    if (ctx && 'function' === typeof ctx.refresh) context = ctx
}

/**
 * Refresh the rows of the articles that got new values.
 *
 * Without a context no Statute SEO column is shown, so no row shows a
 * changed value.
 *
 * @since 1.0.0
 *
 * @param {number[]} ids Article IDs.
 * @returns {void}
 */
export function refreshRows(ids) {
    if (context) context.refresh(ids)
}

/**
 * Put the banner in the Articles app page, below the page title.
 *
 * Before the app has rendered, the banner goes below the screen's header
 * marker, where WordPress puts admin notices.
 *
 * @since 1.0.0
 *
 * @param {HTMLElement} el Banner.
 * @param {Document} [doc] Page document.
 * @returns {void}
 */
export function mountArticleBanner(el, doc = document) {
    const head = doc.querySelector('#lkb-main > .lkb-page__head')
    if (head) {
        head.after(el)
        return
    }
    const headerEnd = doc.querySelector('.wp-header-end')
    if (headerEnd) {
        headerEnd.after(el)
        return
    }
    doc.body.appendChild(el)
}

/**
 * Start the banner on the Articles app.
 *
 * @since 1.0.0
 *
 * @param {{restUrl: string, nonce: string, bulkActive: boolean, reviewWaiting: boolean}|undefined} config Banner data PHP localised, missing on the other KB screens.
 * @param {Window} [target] Window the banner runs in.
 * @returns {boolean} Whether the banner started.
 */
export function installArticleBulkBanner(config, target = window) {
    if (!config || !config.restUrl) return false

    createBulkBanner({
        restUrl: config.restUrl,
        nonce: config.nonce,
        mount: (el) => mountArticleBanner(el, target.document),
        onSaved: refreshRows,
        target,
    }).start(Boolean(config.bulkActive), Boolean(config.reviewWaiting))

    return true
}
