/**
 * Statute SEO - SEO bulk actions for other plugins' screens.
 *
 * Runs the Posts list bulk actions for a screen that keeps its own
 * selection, such as the Licensio Knowledge Base Articles app, whose script
 * is a separate bundle and so cannot open the drawer app's dialogs itself.
 * The screen dispatches a cancelable `statute-seo:bulk` event on the window
 * with `{ action, ids, labels, onQueued }`, where `labels` holds the
 * singular and plural labels of the screen's post type, such as Article and
 * Articles, which the audit and optimize notices name the items by. The
 * drawer app takes it (cancels it) and puts a promise on `detail.result`:
 *
 * - `optimize` opens the optimize scope modal, or the Connect dialog, and
 *   resolves once it is open; the confirmed optimize is queued through REST
 *   and starts the screen's progress banner (lib/bulkBanner.js).
 * - `meta` opens the bulk titles and descriptions dialog, or the Connect
 *   dialog, and resolves once it is open. The screen shows the progress of
 *   a queued run itself, with the Posts list progress banner
 *   (lib/bulkBanner.js), which the dialog starts with its window event.
 * - `audit` queues an SEO audit of every post the user may edit through
 *   REST, in batches, shows the Posts list notice with the queued, skipped
 *   and failed counts and resolves once every batch has run. When the user may
 *   edit none of the posts, the notice says so and `onQueued` is not
 *   called.
 *
 * `onQueued` is called once the work is queued, so the screen can refresh
 * its rows. It is never called when the user closes a dialog without
 * running it.
 *
 * @since 1.0.0
 */
import { watch } from 'vue'
import { _n, sprintf } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import { BULK_STARTED_EVENT } from '@/js/lib/bulkEvents'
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
 * queued, so the user learns why. Names the items by the screen's post type
 * labels: the singular label for one item, the plural label otherwise.
 *
 * @since 1.0.0
 *
 * @param {{singular: string, plural: string}} labels Labels of the screen's post type, such as Article and Articles.
 * @param {{queued: number, skipped: number, too_long: number, in_progress: number, not_audited: number}} result Bulk optimize response.
 * @returns {string} The notice; empty when there is nothing to report.
 */
export function optimizeNotice(labels, result) {
    const count = (key) => Number((result && result[key]) || 0)
    const label = (number) => (1 === number ? labels.singular : labels.plural)
    const parts = []
    const queued = count('queued')
    const skipped = count('skipped')
    const tooLong = count('too_long')
    const inProgress = count('in_progress')
    const notAudited = count('not_audited')

    /* translators: 1: number of items queued, 2: post type label for that number, such as Posts or Article. */
    if (queued > 0) parts.push(sprintf(_n('%1$d %2$s queued for SEO optimization.', '%1$d %2$s queued for SEO optimization.', queued, 'statute-seo'), queued, label(queued)))
    /* translators: 1: number of items skipped, 2: post type label for that number, such as Posts or Article. */
    if (skipped > 0) parts.push(sprintf(_n('%1$d %2$s skipped: nothing to optimize.', '%1$d %2$s skipped: nothing to optimize.', skipped, 'statute-seo'), skipped, label(skipped)))
    /* translators: 1: number of items skipped for length, 2: post type label for that number, such as Posts or Article. */
    if (tooLong > 0) parts.push(sprintf(_n('%1$d %2$s skipped: too long to optimize with AI.', '%1$d %2$s skipped: too long to optimize with AI.', tooLong, 'statute-seo'), tooLong, label(tooLong)))
    /* translators: 1: number of items skipped because an AI optimization is still running for them, 2: post type label for that number, such as Posts or Article. */
    if (inProgress > 0) parts.push(sprintf(_n('%1$d %2$s skipped: an AI optimization is already running for it.', '%1$d %2$s skipped: an AI optimization is already running for them.', inProgress, 'statute-seo'), inProgress, label(inProgress)))
    /* translators: 1: number of items skipped because they have no SEO audit yet, 2: post type label for that number, such as Posts or Article. */
    if (notAudited > 0) parts.push(sprintf(_n('%1$d %2$s skipped: it has no SEO audit yet. An audit is now running in the background; optimize it again in a few minutes.', '%1$d %2$s skipped: they have no SEO audit yet. An audit is now running for them in the background; optimize them again in a few minutes.', notAudited, 'statute-seo'), notAudited, label(notAudited)))

    return parts.join(' ')
}

/**
 * Open the optimize scope modal, or the Connect dialog, for the posts.
 *
 * Once posts are queued, the window hears the started event, as after a
 * titles and descriptions run, so the screen's progress banner shows the run
 * straight away.
 *
 * @since 1.0.0
 *
 * @param {number[]} ids      Selected posts.
 * @param {Function} onQueued Called once the optimize is queued.
 * @param {{singular: string, plural: string}} labels Labels of the screen's post type, which the notice names the posts by.
 * @returns {Promise<void>} Resolves once the dialog is open.
 */
async function optimize(ids, onQueued, labels) {
    await openPostsOptimize(ids, (result) => {
        const notice = optimizeNotice(labels, result)
        if (notice) message.success(notice)
        if (Number((result && result.queued) || 0) > 0) window.dispatchEvent(new CustomEvent(BULK_STARTED_EVENT))
        onQueued()
    })
}

/**
 * Open the bulk titles and descriptions dialog, or the Connect dialog, for the posts.
 *
 * The dialog tells the window when it queued a run, before it closes; the
 * listener goes once the dialog closes, so a later run from elsewhere never
 * calls this screen's `onQueued`. The same event starts the screen's
 * progress banner, which shows the run and leads to the review list.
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
    const listener = () => onQueued()
    window.addEventListener(BULK_STARTED_EVENT, listener)
    const stop = watch(() => dialog.view, (view) => {
        if (view) return
        window.removeEventListener(BULK_STARTED_EVENT, listener)
        stop()
    })
}

/**
 * The notice of a queued bulk audit, as the Posts list shows it.
 *
 * Names the items by the screen's post type labels: the singular label for
 * one item, the plural label otherwise.
 *
 * @since 1.0.0
 *
 * @param {{singular: string, plural: string}} labels Labels of the screen's post type, such as Article and Articles.
 * @param {number} queued     Items queued for SEO audit.
 * @param {number} skipped    Items skipped: not editable by the user, of a type with no SEO audit, or missing.
 * @param {number} [failed=0] Items of the batches whose request failed.
 * @returns {string} The notice; empty when there is nothing to report.
 */
export function auditNotice(labels, queued, skipped, failed = 0) {
    const label = (count) => (1 === count ? labels.singular : labels.plural)
    const parts = []

    /* translators: 1: number of items queued, 2: post type label for that number, such as Posts or Article. */
    if (queued > 0) parts.push(sprintf(_n('%1$d %2$s queued for SEO audit.', '%1$d %2$s queued for SEO audit.', queued, 'statute-seo'), queued, label(queued)))
    /* translators: 1: number of items skipped, 2: post type label for that number, such as Posts or Article. */
    if (skipped > 0) parts.push(sprintf(_n('%1$d %2$s skipped: you are not allowed to edit it.', '%1$d %2$s skipped: you are not allowed to edit them.', skipped, 'statute-seo'), skipped, label(skipped)))
    /* translators: 1: number of items whose request failed, 2: post type label for that number, such as Posts or Article. */
    if (failed > 0) parts.push(sprintf(_n('%1$d %2$s could not be queued for SEO audit.', '%1$d %2$s could not be queued for SEO audit.', failed, 'statute-seo'), failed, label(failed)))

    return parts.join(' ')
}

/**
 * Whether the bulk audit route refused a batch because the user may edit none of its posts.
 *
 * Other 403s, such as an expired nonce, are real errors.
 *
 * @since 1.0.0
 *
 * @param {Error} error Error thrown by bulkAuditPosts().
 * @returns {boolean} True for the route's own refusal.
 */
function isAuditRefused(error) {
    return 403 === error.status && 'rest_forbidden' === (error.payload || {}).code
}

/**
 * Queue an SEO audit of the posts, AUDIT_BATCH at a time, and show the Posts list notice.
 *
 * Each batch queues the posts the user may edit and counts the rest as
 * skipped. A batch the route refuses because the user may edit none of its
 * posts counts as skipped too, so the other batches still run. A batch that
 * fails for any other reason counts as failed and the other batches still
 * run, so the notice keeps the count of the posts already queued. When
 * every batch is refused, or nothing is queued, the notice says why and the
 * screen keeps its selection, as it would show only a generic error for a
 * rejection. When nothing is queued and a batch failed, the first failure
 * is rethrown, so the screen shows its error.
 *
 * @since 1.0.0
 *
 * @param {number[]} ids      Selected posts.
 * @param {Function} onQueued Called once every batch has run, when at least one post was queued.
 * @param {{singular: string, plural: string}} labels Labels of the screen's post type, which the notice names the posts by.
 * @returns {Promise<void>} Resolves once every batch has run.
 * @throws {Error} When a batch fails for a reason other than the route's refusal and no post was queued.
 */
async function audit(ids, onQueued, labels) {
    let queued = 0
    let skipped = 0
    let failed = 0
    let firstError = null
    for (let i = 0; i < ids.length; i += AUDIT_BATCH) {
        const batch = ids.slice(i, i + AUDIT_BATCH)
        try {
            const result = await bulkAuditPosts(batch)
            queued += result.queued
            skipped += result.skipped
        } catch (error) {
            if (isAuditRefused(error)) {
                skipped += batch.length
                continue
            }
            failed += batch.length
            firstError = firstError || error
        }
    }

    if (firstError && 0 === queued) throw firstError

    const notice = auditNotice(labels, queued, skipped, failed)
    if (notice) message[queued > 0 && 0 === failed ? 'success' : 'warning'](notice)
    if (queued > 0) await onQueued()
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
        detail.result = run(ids, onQueued, detail.labels)
    }

    target.addEventListener(HOST_BULK_EVENT, listener)

    return () => target.removeEventListener(HOST_BULK_EVENT, listener)
}
