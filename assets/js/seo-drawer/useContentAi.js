/**
 * Statute SEO - Run a Content AI tool and pick up its result on its own.
 *
 * A Content AI request answers with the cached result or queues a job; a
 * queued job is polled through its status route until the result is stored,
 * so nobody clicks twice. Used by the editor drawer AI tab (meta, keywords
 * and readability) and the Generate with AI buttons on the SEO title and
 * meta description fields.
 *
 * Errors thrown by `run` are left to the caller (AiActionButton opens the
 * Connect or credits dialog for cloud errors); `fail` records any other one.
 *
 * @since 1.0.0
 */
import { reactive, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import { useJobResult } from '@/js/composables/useJobResult'
import { fetchContentAiStatus } from './api'

/**
 * Create a Content AI runner.
 *
 * @since 1.0.0
 *
 * @param {string}   path    Endpoint segment of the tool (generate-meta, keywords or readability).
 * @param {Function} request Sends the request; receives the post ID and overrides and resolves to the cached or queued response.
 * @returns {{state: {data: Object|null, error: string, polling: boolean}, run: Function, fail: Function, reset: Function}}
 */
export function useContentAi(path, request) {
    const job = useJobResult({
        fetchStatus: (postId, jobId, hash) => fetchContentAiStatus(path, postId, jobId, hash),
    })
    const state = reactive({ data: null, error: '', polling: job.polling })

    watch(job.status, (status) => {
        if (status === 'completed') {
            state.data = (job.result.value && job.result.value.data) || null
        } else if (status === 'failed') {
            state.error = job.error.value || __( 'The AI could not finish this request. Try again.', 'statute-seo' )
        } else if (status === 'timeout') {
            state.error = __( 'Statute Cloud is taking longer than usual. Try again in a few minutes.', 'statute-seo' )
        }
    }, { flush: 'sync' })

    /**
     * Send the request; a queued job is polled until its result arrives.
     *
     * @param {number} postId    Post ID.
     * @param {Object} overrides Draft overrides sent with the request.
     * @returns {Promise<Object>} The cached or queued response.
     * @throws {Error} When the request fails.
     */
    async function run(postId, overrides = {}) {
        job.stop()
        state.error = ''
        const result = await request(postId, overrides)
        if (result && result.cached) {
            state.data = result.data || null
        } else if (result && result.job_id) {
            job.start(postId, result.job_id, result.hash)
        }
        return result
    }

    /**
     * Record an error that no dialog handled.
     *
     * @param {*} err Error thrown by run().
     * @returns {void}
     */
    function fail(err) {
        state.error = (err && err.message) || __( 'Request failed. Try again.', 'statute-seo' )
    }

    /**
     * Forget the result and stop polling, for example when another post opens.
     *
     * @returns {void}
     */
    function reset() {
        job.stop()
        state.data = null
        state.error = ''
    }

    return { state, run, fail, reset }
}
