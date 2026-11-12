/**
 * Statute SEO - Optimize with AI from screens outside the editor.
 *
 * Opens the optimize scope modal for one post (Site Auditor post rows) or
 * several (Dashboard AI card), or the Connect dialog when the site cannot
 * use Statute Cloud, and queues the optimize the user confirms through REST.
 * The screen must mount the scope modal and the Connect and credits dialogs.
 *
 * @since 1.0.0
 */
import { useCloudContext } from '@/js/cloud/cloudContext'
import { openConnectWhenNeeded } from '@/js/cloud/cloudDialogs'
import { handleCloudError } from '@/js/cloud/handleCloudError'
import { bulkOptimizePosts, optimizePost } from '../api'
import { openBulkOptimize } from '../triggers/bulkOptimize'
import { openOptimizeScope } from './useOptimizeScope'

/**
 * Scope modal confirm callback that sends a request and reports its response.
 *
 * A cloud error (not connected, out of credits, plan) closes the modal and
 * opens the matching dialog; any other error stays inside the modal.
 *
 * @since 1.0.0
 *
 * @param {Function} send     Called with the chosen groups and the modal options; returns the request promise.
 * @param {Function} onQueued Called with the response once the request succeeded.
 * @returns {Function} Confirm callback for openOptimizeScope().
 */
export function queueOnConfirm(send, onQueued) {
    return async (groups, options) => {
        let result
        try {
            result = await send(groups, options || {})
        } catch (err) {
            if (handleCloudError(err)) return
            throw err
        }
        onQueued(result)
    }
}

/**
 * Open the scope modal for one post; it previews with a fresh audit.
 *
 * @since 1.0.0
 *
 * @param {number}   postId   Post to optimize.
 * @param {Function} onQueued Called with the optimize response.
 * @param {Object}   cloud    Cloud context.
 * @returns {boolean} True when the scope modal opened.
 */
export function openPostOptimize(postId, onQueued, cloud = useCloudContext()) {
    if (openConnectWhenNeeded(cloud)) return false
    openOptimizeScope({
        postIds: [postId],
        onConfirm: queueOnConfirm((groups, options) => optimizePost(postId, groups, Boolean(options.featuredImage)), onQueued),
    })
    return true
}

/**
 * Open the bulk scope modal for several posts; it reads their stored audits.
 *
 * Only the posts the modal previewed are sent, so the charge matches its estimate.
 *
 * @since 1.0.0
 *
 * @param {number[]} postIds  Posts to optimize.
 * @param {Function} onQueued Called with the bulk optimize response.
 * @param {Object}   cloud    Cloud context.
 * @returns {boolean} True when the scope modal opened.
 */
export function openPostsOptimize(postIds, onQueued, cloud = useCloudContext()) {
    return openBulkOptimize(
        postIds,
        queueOnConfirm((groups, options) => bulkOptimizePosts(options.postIds || [], groups, Boolean(options.featuredImage)), onQueued),
        cloud,
    )
}
