/**
 * Statute SEO - SEO bulk actions for other plugins' screens.
 *
 * Runs the Posts list bulk actions for a screen that keeps its own
 * selection, such as the Licensio Knowledge Base Articles app, whose script
 * is a separate bundle and so cannot open the drawer app's dialogs itself.
 * The screen dispatches a cancelable `statute-seo:bulk` event on the window
 * with `{ action, ids, onQueued }`. The drawer app takes it (cancels it) and
 * puts a promise on `detail.result`:
 *
 * - `optimize` opens the optimize scope modal, or the Connect dialog, and
 *   resolves once it is open; the confirmed optimize is queued through REST.
 * - `meta` opens the bulk titles and descriptions dialog, or the Connect
 *   dialog, and resolves once it is open.
 *   A queued run gets a notice linking to the review list on the AI page.
 * - `audit` queues an SEO audit of every post through REST, in batches, shows
 *   the Posts list notice and resolves once all are queued.
 *
 * `onQueued` is called once the work is queued, so the screen can refresh
 * its rows. It is never called when the user closes a dialog without
 * running it.
 *
 * @since 1.0.0
 */
import { h, watch } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import { STARTED_EVENT } from '@/js/bulk-meta/bulkMeta'
import { BULK_META_TOOL_ID, aiToolUrl } from '@/js/cloud/aiTools'
import { useBulkMetaDialog } from '@/js/bulk-meta/useBulkMetaDialog'
import { bulkAuditPosts } from '../api'
import { openPostsOptimize } from '../optimize/openOptimize'
import { openBulkMeta } from './bulkMeta'

/**
 * Event a screen dispatches to run an SEO bulk action.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const HOST_BULK_EVENT = 'statute-seo:bulk'

/**
 * Most posts one bulk audit request queues (BulkAuditController::MAX_POSTS).
 *
 * @since 1.0.0
 *
 * @type {number}
 */
export const AUDIT_BATCH = 100

/**
 * The notice of a queued bulk optimize, as the Posts list shows it.
 *
 * Unlike the Posts list, the skipped counts show even when nothing was
 * queued, so the user learns why.
 *
 * @since 1.0.0
 *
 * @param {{queued: number, skipped: number, too_long: number, in_progress: number, not_audited: number}} result Bulk optimize response.
 * @returns {string} The notice; empty when there is nothing to report.
 */
export function optimizeNotice(result) {
    const count = (key) => Number((result && result[key]) || 0)
    const parts = []
    const queued = count('queued')
    const skipped = count('skipped')
    const tooLong = count('too_long')
    const inProgress = count('in_progress')
    const notAudited = count('not_audited')

    /* translators: %d: number of posts queued */
    if (queued > 0) parts.push(sprintf(_n('%d post queued for SEO optimization.', '%d posts queued for SEO optimization.', queued, 'statute-seo'), queued))
    /* translators: %d: number of posts skipped */
    if (skipped > 0) parts.push(sprintf(_n('%d post skipped: nothing to optimize.', '%d posts skipped: nothing to optimize.', skipped, 'statute-seo'), skipped))
    /* translators: %d: number of posts skipped */
    if (tooLong > 0) parts.push(sprintf(_n('%d post skipped: too long to optimize with AI.', '%d posts skipped: too long to optimize with AI.', tooLong, 'statute-seo'), tooLong))
    /* translators: %d: number of posts skipped */
    if (inProgress > 0) parts.push(sprintf(_n('%d post skipped: an AI optimization is already running for it.', '%d posts skipped: an AI optimization is already running for them.', inProgress, 'statute-seo'), inProgress))
    /* translators: %d: number of posts skipped */
    if (notAudited > 0) parts.push(sprintf(_n('%d post skipped: it has no SEO audit yet. An audit is now running in the background; optimize it again in a few minutes.', '%d posts skipped: they have no SEO audit yet. An audit is now running for them in the background; optimize them again in a few minutes.', notAudited, 'statute-seo'), notAudited))

    return parts.join(' ')
}

/**
 * Open the optimize scope modal, or the Connect dialog, for the posts.
 *
 * @since 1.0.0
 *
 * @param {number[]} ids      Selected posts.
 * @param {Function} onQueued Called once the optimize is queued.
 * @returns {Promise<void>} Resolves once the dialog is open.
 */
async function optimize(ids, onQueued) {
    await openPostsOptimize(ids, (result) => {
        const notice = optimizeNotice(result)
        if (notice) message.success(notice)
        onQueued()
    })
}

/**
 * Tell the user where a queued bulk titles and descriptions run lands.
 *
 * The link opens the bulk titles and descriptions tool on the AI page, which
 * lists the suggestions waiting for review.
 *
 * @since 1.0.0
 *
 * @param {Object} [config] Drawer config (`window.statuteSeoDrawer`), with `adminUrl`.
 * @returns {void}
 */
export function metaResultsNotice(config = window.statuteSeoDrawer || {}) {
    const text = __( 'Empty fields are filled as Statute Cloud finishes each post. New values for fields that already have one wait for your review.', 'statute-seo' )
    const content = config.adminUrl
        ? h('span', [text, ' ', h('a', { href: aiToolUrl(config.adminUrl, BULK_META_TOOL_ID) }, __( 'Review suggestions', 'statute-seo' ))])
        : text

    message.info({ content, duration: 10 })
}

/**
 * Open the bulk titles and descriptions dialog, or the Connect dialog, for the posts.
 *
 * The dialog tells the window when it queued a run, before it closes; the
 * listener goes once the dialog closes, so a later run from elsewhere never
 * calls this screen's `onQueued`. The Posts list progress banner, which
 * leads to the review list, is not on other screens, so a queued run also
 * gets a notice saying where the results land, with a link to the review
 * list on the AI page.
 *
 * @since 1.0.0
 *
 * @param {number[]} ids      Selected posts.
 * @param {Function} onQueued Called once the run is queued.
 * @returns {Promise<void>} Resolves once the dialog is open.
 */
async function meta(ids, onQueued) {
    if (!(await openBulkMeta(ids))) return

    const dialog = useBulkMetaDialog()
    const listener = () => {
        metaResultsNotice()
        onQueued()
    }
    window.addEventListener(STARTED_EVENT, listener)
    const stop = watch(() => dialog.view, (view) => {
        if (view) return
        window.removeEventListener(STARTED_EVENT, listener)
        stop()
    })
}

/**
 * Queue an SEO audit of the posts, AUDIT_BATCH at a time, and show the Posts list notice.
 *
 * @since 1.0.0
 *
 * @param {number[]} ids      Selected posts.
 * @param {Function} onQueued Called once every batch is queued.
 * @returns {Promise<void>} Resolves once every batch is queued.
 * @throws {Error} When a batch fails; the batches before it stay queued.
 */
async function audit(ids, onQueued) {
    let queued = 0
    for (let i = 0; i < ids.length; i += AUDIT_BATCH) {
        const result = await bulkAuditPosts(ids.slice(i, i + AUDIT_BATCH))
        queued += Number((result && result.queued) || 0)
    }

    /* translators: %d: number of posts queued */
    if (queued > 0) message.success(sprintf(_n('%d post queued for SEO audit.', '%d posts queued for SEO audit.', queued, 'statute-seo'), queued))
    await onQueued()
}

/**
 * The bulk actions, keyed by the `action` a screen asks for.
 *
 * @since 1.0.0
 */
const ACTIONS = new Map([['optimize', optimize], ['meta', meta], ['audit', audit]])

/**
 * Listen for the bulk actions other plugins' screens ask for.
 *
 * @since 1.0.0
 *
 * @param {Window} [target] Event target the screens dispatch on.
 * @returns {function} Stops listening.
 */
export function installHostBulkTrigger(target = window) {
    const listener = (event) => {
        const detail = event.detail || {}
        const run = ACTIONS.get(detail.action)
        if (!run || !Array.isArray(detail.ids)) return

        event.preventDefault()
        const ids = detail.ids.map((id) => parseInt(id, 10)).filter(Boolean)
        const onQueued = 'function' === typeof detail.onQueued ? detail.onQueued : () => {}
        detail.result = run(ids, onQueued)
    }

    target.addEventListener(HOST_BULK_EVENT, listener)

    return () => target.removeEventListener(HOST_BULK_EVENT, listener)
}
