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
 * `resume` picks up the tool's latest job when the panel opens again, so a
 * job started before a tab switch keeps showing and its result arrives.
 *
 * @since 1.0.0
 */
import { reactive, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import { useJobResult } from '@/js/composables/useJobResult'
import { refreshCloudContext } from '@/js/cloud/cloudContext'
import { fetchContentAiStatus } from './api'

/**
 * Create a Content AI runner.
 *
 * @since 1.0.0
 *
 * @param {string}   path    Endpoint segment of the tool (generate-meta, keywords or readability).
 * @param {Function} request Sends the request; receives the post ID and overrides and resolves to the cached or queued response.
 * @returns {{state: {data: Object|null, error: string, polling: boolean}, run: Function, resume: Function, fail: Function, reset: Function}}
 */
export function useContentAi(path, request) {
    const job = useJobResult({
        fetchStatus: (postId, jobId, hash) => fetchContentAiStatus(path, postId, jobId, hash),
    })
    const state = reactive({ data: null, error: '', polling: job.polling })
    // Bumped by run() and reset(), so a request that answers after a newer run or a reset is ignored.
    let current = 0

    watch(job.status, (status) => {
        if (status === 'completed') {
            state.data = (job.result.value && job.result.value.data) || null
        } else if (status === 'failed') {
            state.error = job.error.value || __( 'The AI could not finish this request. Try again.', 'statute-seo' )
        } else if (status === 'timeout') {
            state.error = __( 'Statute Cloud is taking longer than usual. Try again in a few minutes.', 'statute-seo' )
        }
        // The run spent credits, or a failed one may have been refunded; show the balance as it is now.
        if (status === 'completed' || status === 'failed') refreshCloudContext(true)
    }, { flush: 'sync' })

    /**
     * Send the request; a queued job is polled until its result arrives.
     *
     * A response or error that arrives after reset() or a newer run() is
     * ignored, so another post never shows this post's result or error.
     *
     * @param {number} postId    Post ID.
     * @param {Object} overrides Draft overrides sent with the request.
     * @returns {Promise<Object|null>} The cached or queued response; null when a stale request failed.
     * @throws {Error} When the request fails.
     */
    async function run(postId, overrides = {}) {
        job.stop()
        state.error = ''
        const mine = ++current
        let result
        try {
            result = await request(postId, overrides)
        } catch (err) {
            if (mine !== current) return null
            throw err
        }
        if (mine !== current) return result
        if (result && result.cached) {
            state.data = result.data || null
        } else if (result && result.job_id) {
            job.start(postId, result.job_id, result.hash)
        }
        return result
    }

    /**
     * Pick up the tool's latest job for the post: poll it while it runs, or show its result.
     *
     * Ignored when run() or reset() happened meanwhile. A failed lookup
     * leaves the panel as it is; the user can still run the tool.
     *
     * @param {number} postId Post ID.
     * @returns {Promise<void>}
     */
    async function resume(postId) {
        const mine = ++current
        let latest
        try {
            latest = await fetchContentAiStatus(path, postId, '', '')
        } catch (err) {
            return
        }
        if (mine !== current || !latest) return
        if (latest.status === 'queued' && latest.job_id) {
            job.start(postId, latest.job_id, latest.hash)
        } else if (latest.status === 'completed') {
            state.data = latest.data || null
        }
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
        current++
        job.stop()
        state.data = null
        state.error = ''
    }

    return { state, run, resume, fail, reset }
}
