/**
 * Statute SEO - Poll an async Statute Cloud job until it finishes.
 *
 * Generalises the optimize status polling of the editor drawer AI tab so the
 * result shows up on its own and nobody clicks twice. Used by the Content AI
 * page, the editor drawer AI tab, keyword research, internal link
 * suggestions, the cloud audit, bulk titles and descriptions, bulk alt text,
 * the FAQ generator and the content brief.
 *
 * Example:
 *   const job = useJobResult({ fetchStatus: () => fetchOptimizeStatus(postId) })
 *   job.start()
 *   // job.status: 'idle' | 'polling' | 'completed' | 'failed' | 'timeout'
 *
 * Polling stops by itself when the calling component unmounts. It also
 * stops with status 'failed' after three status fetches in a row fail, or at
 * once when a fetch fails with HTTP 403 or 404, since the job cannot be read.
 * fetchStatus reports the HTTP status of a failure as `status` on the thrown
 * error (as `cloudRequest()` does) or as `response.status` (axios).
 *
 * @since 1.0.0
 */
import { getCurrentScope, onScopeDispose, ref } from 'vue'
import { __ } from '@wordpress/i18n'

/**
 * Status fetches in a row that may fail before polling gives up.
 *
 * @since 1.0.0
 */
const MAX_FETCH_ERRORS = 3

/**
 * HTTP statuses that mean the job cannot be read, so polling stops at once.
 *
 * @since 1.0.0
 */
const FATAL_STATUSES = [403, 404]

/**
 * HTTP status of a failed status fetch.
 *
 * @since 1.0.0
 *
 * @param {*} err Error thrown by fetchStatus.
 * @returns {number} HTTP status, or 0 when the error does not carry one.
 */
function errorStatus(err) {
    if (!err || typeof err !== 'object') return 0
    if (typeof err.status === 'number') return err.status
    if (err.response && typeof err.response.status === 'number') return err.response.status
    return 0
}

/**
 * Create a job poller.
 *
 * @since 1.0.0
 *
 * @param {Object}   options
 * @param {Function} options.fetchStatus   Returns a Promise of the job status object; receives the start() arguments. Rejects with an error carrying the HTTP `status` (or axios `response.status`) on a failed request.
 * @param {number}   [options.intervalMs]  Delay between polls.
 * @param {number}   [options.maxAttempts] Polls before giving up with status 'timeout'.
 * @param {Function} [options.isDone]      Whether a status object means the job completed.
 * @param {Function} [options.isFailed]    Whether a status object means the job failed.
 * @returns {{status: import('vue').Ref<string>, result: import('vue').Ref<Object|null>, error: import('vue').Ref<string>, polling: import('vue').Ref<boolean>, start: Function, stop: Function}}
 */
export function useJobResult({
    fetchStatus,
    intervalMs = 5000,
    maxAttempts = 120,
    isDone = (job) => Boolean(job) && job.status === 'completed',
    isFailed = (job) => Boolean(job) && job.status === 'failed',
}) {
    const status = ref('idle')
    const result = ref(null)
    const error = ref('')
    const polling = ref(false)

    let timer = null
    let run = 0

    /**
     * Stop polling; a running job keeps going on the server.
     *
     * @returns {void}
     */
    function stop() {
        run++
        if (timer) {
            window.clearTimeout(timer)
            timer = null
        }
        if (polling.value) {
            status.value = 'idle'
        }
        polling.value = false
    }

    /**
     * Finish with a final status.
     *
     * @param {string} final Final status.
     * @returns {void}
     */
    function finish(final) {
        stop()
        status.value = final
    }

    /**
     * Schedule the next poll.
     *
     * @param {number} current  Run this poll belongs to.
     * @param {number} attempts Polls so far.
     * @param {Array}  args     Arguments for fetchStatus.
     * @param {number} failures Status fetches in a row that failed.
     * @returns {void}
     */
    function schedule(current, attempts, args, failures) {
        timer = window.setTimeout(async () => {
            let job = null
            let failed = false
            let fetchError = null
            try {
                job = await fetchStatus(...args)
            } catch (err) {
                failed = true
                fetchError = err
            }
            if (current !== run) return

            if (failed) {
                if (FATAL_STATUSES.includes(errorStatus(fetchError)) || failures + 1 >= MAX_FETCH_ERRORS) {
                    error.value = __( 'Could not check the job status. Reload the page to see the result.', 'statute-seo' )
                    finish('failed')
                    return
                }
                if (attempts + 1 >= maxAttempts) {
                    finish('timeout')
                    return
                }
                schedule(current, attempts + 1, args, failures + 1)
                return
            }

            if (isDone(job)) {
                result.value = job
                finish('completed')
                return
            }
            if (isFailed(job)) {
                result.value = job
                error.value = (job && job.message) || ''
                finish('failed')
                return
            }
            if (attempts + 1 >= maxAttempts) {
                finish('timeout')
                return
            }
            schedule(current, attempts + 1, args, 0)
        }, intervalMs)
    }

    /**
     * Start (or restart) polling.
     *
     * @param {...*} args Passed to fetchStatus on every poll.
     * @returns {void}
     */
    function start(...args) {
        stop()
        result.value = null
        error.value = ''
        status.value = 'polling'
        polling.value = true
        schedule(run, 0, args, 0)
    }

    if (getCurrentScope()) {
        onScopeDispose(stop)
    }

    return { status, result, error, polling, start, stop }
}
