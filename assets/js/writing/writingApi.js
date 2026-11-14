/**
 * Statute SEO - Plugin REST client for the writing routes.
 *
 * Calls `statute-seo/v1/write/*` with the localized nonce. Errors carry the
 * body the PHP controller built (for a cloud error the mapped body
 * `handleCloudError()` reads) as `payload`, and the HTTP status as `status`.
 *
 * @since 1.0.0
 */
import { cloudRequest } from '@/js/cloud/cloudContext'

/**
 * Ask for a stream ticket.
 *
 * @since 1.0.0
 *
 * @param {Object} run Run: `action`, `tool`, `tier`, `language`, `max_words`, `post_id`, `voice_id`, `input`.
 * @returns {Promise<{ticket: string, stream_url: string, expires_in: number, run_id: string, estimate: Object|null}>} Ticket.
 */
export function requestTicket(run) {
    return cloudRequest('write/ticket', { method: 'POST', body: JSON.stringify(run) })
}

/**
 * Save a finished, stopped or failed streamed run to the history.
 *
 * @since 1.0.0
 *
 * @param {Object} run `cloud_run_id`, `kind`, `tool`, `post_id`, `voice_id`, `language`, `tier`, `input`, `output`, `sources`, `words`, `credits` and `status`.
 * @returns {Promise<{id: number}>} The saved run's ID.
 */
export function completeRun(run) {
    return cloudRequest('write/complete', { method: 'POST', body: JSON.stringify(run) })
}

/**
 * Run the request as a background job.
 *
 * @since 1.0.0
 *
 * @param {Object} run Same fields as for {@see requestTicket}.
 * @returns {Promise<{job_id: string, status: string, eta_seconds: number|null}>} Job receipt.
 */
export function startJob(run) {
    return cloudRequest('write/job', { method: 'POST', body: JSON.stringify(run) })
}

/**
 * Where a background job stands.
 *
 * @since 1.0.0
 *
 * @param {string} jobId Job ID.
 * @returns {Promise<{status: string, run?: Object}>} `pending`, `unknown`, or `done` or `failed` with the saved run.
 */
export function pollJob(jobId) {
    return cloudRequest('write/job', { query: { job_id: jobId } })
}

export default { requestTicket, completeRun, startJob, pollJob }
