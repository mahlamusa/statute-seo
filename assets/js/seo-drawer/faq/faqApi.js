/**
 * Statute SEO - REST calls of the FAQ generator in the SEO drawer.
 *
 * Errors carry the HTTP status as `status` and the body as `payload`, so the
 * shared AI button opens the Connect or credits dialog and the job poller
 * stops on a fatal status.
 *
 * @since 1.0.0
 */
import { cloudRequest } from '@/js/cloud/cloudContext'

/**
 * Queue a FAQ job for a post.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {Promise<{job_id: string, status: string}>}
 */
export function startFaq(postId) {
    return cloudRequest('ai/faq', { method: 'POST', body: JSON.stringify({ post_id: postId }) })
}

/**
 * Latest FAQ status of a post.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {Promise<{status: string, faqs: Array<{question: string, answer: string}>, message?: string}>} status is none, queued, completed or failed.
 */
export function fetchFaqStatus(postId) {
    return cloudRequest(`ai/faq/${postId}`)
}
