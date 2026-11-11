/**
 * Statute SEO - Posts-list "Generate SEO titles and descriptions" bulk action.
 *
 * Opens the bulk titles and descriptions dialog instead of submitting the
 * bulk action, or the Connect dialog when the site is not connected to
 * Statute Cloud or its address changed since it connected. The dialog queues the run through REST, so the form never
 * submits this action. Also opens the review list when the progress banner
 * asks for it.
 *
 * @since 1.0.0
 */
import { BULK_META_ACTION } from '../constants'
import { REVIEW_EVENT } from '@/js/bulk-meta/bulkMeta'
import { openBulkMetaGenerate, openBulkMetaReview } from '@/js/bulk-meta/useBulkMetaDialog'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { openConnectWhenNeeded } from '@/js/cloud/cloudDialogs'
import { isFilterSubmit } from '@/js/lib/filterSubmit'
import { chosenAction } from './bulkOptimize'

/**
 * Open the dialog that comes before a bulk titles and descriptions run.
 *
 * @since 1.0.0
 *
 * @param {Array<number|string>} postIds Selected posts.
 * @param {Object}               cloud   Cloud context.
 * @returns {boolean} True when the generate dialog opened.
 */
export function openBulkMeta(postIds, cloud = useCloudContext()) {
    if (openConnectWhenNeeded(cloud)) return false
    openBulkMetaGenerate(postIds)
    return true
}

/**
 * Install the submit interceptor on the Posts list and the review listener.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
export function installBulkMetaTrigger() {
    window.addEventListener(REVIEW_EVENT, () => openBulkMetaReview())

    const form = document.getElementById('posts-filter')
    if (!form) return

    form.addEventListener('submit', (event) => {
        if (isFilterSubmit(event) || chosenAction(form) !== BULK_META_ACTION) return
        event.preventDefault()

        const postIds = Array.from(form.querySelectorAll('input[name="post[]"]:checked')).map((input) => input.value)
        if (!postIds.length) return
        openBulkMeta(postIds)
    })
}
