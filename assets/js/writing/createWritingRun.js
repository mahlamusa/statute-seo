/**
 * Statute SEO - The state machine of one writing run.
 *
 * Framework-free, so the Vue wrapper (`useWritingRun`), the block editor and
 * the classic editor all drive the same code. `start()` asks the plugin for a
 * ticket, streams the text straight from Statute Cloud, and saves the run to
 * the history when the stream ends.
 *
 * Statuses: `idle`, `preparing` (asking for the ticket), `streaming`, `done`,
 * `stopped` (the user stopped it), `interrupted` (the stream broke after some
 * text: the partial text is kept and Statute Cloud settles on the words it
 * sent), `failed` (nothing was written), `background` (a background job is
 * running; the result arrives in the history).
 *
 * Failures before any text offer `canRunInBackground`; the one exception is a
 * connect, credits or plan problem, which opens the matching dialog instead.
 * A connection that fails before any text is retried once with a new ticket.
 * After text arrived nothing is retried and no background run is offered (it
 * would start the whole request again and charge again): the partial text
 * stays and `tryAgain()` starts the run again.
 *
 * @since 1.0.0
 */
import { StreamError } from './streamClient'

const MAX_ATTEMPTS = 2
const POLL_INTERVAL_MS = 3000
const POLL_LIMIT_MS = 10 * 60 * 1000

/**
 * The state of a run that has not started.
 *
 * @since 1.0.0
 *
 * @returns {Object} Fresh state.
 */
export function initialRunState() {
    return {
        status: 'idle',
        text: '',
        sections: [],
        sources: [],
        runId: '',
        tier: '',
        words: 0,
        credits: 0,
        balance: null,
        stopped: null,
        reply: null,
        reservedCredits: 0,
        error: null,
        canRunInBackground: false,
        historyId: 0,
        saveError: '',
    }
}

/**
 * Create a run controller.
 *
 * @since 1.0.0
 *
 * @param {Object}   deps
 * @param {Object}   [deps.state]  State object to fill; pass a Vue `reactive()` for a reactive run.
 * @param {Object}   deps.api      `requestTicket`, `completeRun`, `startJob` and `pollJob`, as in `writingApi.js`.
 * @param {function} deps.readStream `readStream()` of `streamClient.js`.
 * @param {function} [deps.handleError] Opens the Connect or credits dialog for an error; returns true when it did.
 * @param {function} [deps.afterRun] Called when a run ends, for example to refresh the credit balance.
 * @param {function} [deps.sleep] Waits for milliseconds, replaceable for tests.
 * @returns {{state: Object, start: function, stop: function, tryAgain: function, runInBackground: function}} Controller.
 */
export function createWritingRun({ state = initialRunState(), api, readStream, handleError = () => false, afterRun = () => {}, sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms)) }) {
    let request = null
    let controller = null
    let generation = 0

    /**
     * Reset the state for a new run.
     *
     * @returns {void}
     */
    function reset() {
        Object.assign(state, initialRunState())
    }

    /**
     * Record an error and decide whether the user may run in the background.
     *
     * The background run is offered only when nothing was written yet.
     *
     * @param {Object} error Error with `code`, `message` and optionally `payload`.
     * @param {boolean} background Whether a background run is worth offering for this error.
     * @returns {void}
     */
    function fail(error, background) {
        const dialog = handleError(error)
        const payload = (error && error.payload) || {}
        state.error = { code: error.code || payload.code || 'error', message: error.message || payload.message || '', refunded: Boolean(error.refunded) }
        state.canRunInBackground = background && !dialog && state.text === ''
        state.status = state.text === '' ? 'failed' : 'interrupted'
    }

    /**
     * Apply a stream event to the state.
     *
     * @param {Object} event Normalized event.
     * @returns {void}
     */
    function apply(event) {
        switch (event.type) {
            case 'meta':
                state.runId = event.runId
                state.tier = event.tier
                break
            case 'sources':
                state.sources = event.sources
                break
            case 'section':
                state.sections.push({ id: event.id, index: event.index, title: event.title, start: state.text.length })
                break
            case 'delta':
                state.text += event.text
                break
            case 'usage':
                state.words = event.words
                state.credits = event.credits
                break
            case 'done':
                state.words = event.words
                state.credits = event.credits
                state.balance = event.balance
                state.stopped = event.stopped
                state.reply = event.reply
                state.status = 'done'
                break
            default:
                state.words = event.words
                state.credits = event.credits
                state.error = { code: event.code, message: event.message, refunded: event.refunded }
        }
    }

    /**
     * Save the run to the history.
     *
     * @param {string} status `done`, `stopped` or `failed`.
     * @returns {Promise<void>}
     */
    async function save(status) {
        if (state.text === '' && state.runId === '') return
        try {
            const saved = await api.completeRun({
                cloud_run_id: state.runId,
                kind: request.kind || 'tool',
                tool: request.tool || '',
                post_id: request.post_id || 0,
                voice_id: request.voice_id || '',
                language: request.language || 'auto',
                tier: state.tier || request.tier || 'standard',
                input: request.input,
                output: state.text,
                sources: state.sources,
                words: state.words,
                credits: state.credits,
                status,
            })
            state.historyId = saved && saved.id ? saved.id : 0
        } catch (error) {
            state.saveError = (error && error.message) || ''
        }
    }

    /**
     * Run one attempt: ticket, then stream.
     *
     * @param {number} attempt Attempt number, from 1.
     * @param {number} mine    Generation of the run this attempt belongs to.
     * @returns {Promise<void>}
     */
    async function attempt(attemptNumber, mine) {
        state.status = 'preparing'
        controller = new AbortController()
        let ticket
        try {
            ticket = await api.requestTicket(request)
        } catch (error) {
            if (mine !== generation) return
            fail(error, true)
            return
        }
        if (mine !== generation) return

        state.status = 'streaming'
        state.reservedCredits = ticket.reserved_credits || 0
        state.runId = ticket.run_id || ''
        const signal = controller.signal
        try {
            await readStream({ streamUrl: ticket.stream_url, ticket: ticket.ticket, signal, onEvent: (event) => { if (mine === generation) apply(event) } })
        } catch (error) {
            if (mine !== generation) return
            if (error && error.name === 'AbortError') {
                state.status = 'stopped'
                return
            }
            // A connection that failed before any text gets one more try with a new ticket.
            if (state.text === '' && error instanceof StreamError && error.network && attemptNumber < MAX_ATTEMPTS) {
                // The new stream sends its own meta and sources; the old ones would show a stage it has not reached.
                state.tier = ''
                state.sources = []
                return attempt(attemptNumber + 1, mine)
            }
            fail(error, !(error instanceof StreamError) || error.status === 0 || error.status >= 500)
            return
        }
        if (mine !== generation) return
        if (state.error) fail(state.error, true)
    }

    /**
     * Settle a run that ended: save it and tell the page.
     *
     * @returns {Promise<void>}
     */
    async function settle() {
        const status = state.status === 'done' ? 'done' : state.status === 'failed' ? 'failed' : 'stopped'
        await save(status)
        afterRun()
    }

    return {
        state,

        /**
         * Start a run.
         *
         * @param {Object} run `action`, `tool`, `tier`, `language`, `max_words`, `post_id`, `voice_id` and `input`, plus `kind` for the history.
         * @returns {Promise<void>} Resolves when the run has ended and been saved.
         */
        async start(run) {
            request = run
            if (controller) controller.abort()
            generation += 1
            const mine = generation
            reset()
            await attempt(1, mine)
            if (mine === generation && state.status !== 'idle') await settle()
        },

        /**
         * Stop the run. The text written so far is kept.
         *
         * @returns {void}
         */
        stop() {
            if (state.status === 'preparing') {
                // The ticket is on its way: forget it, so no stream starts for a run the user stopped.
                generation += 1
                state.status = 'stopped'
            }
            if (controller) controller.abort()
            if (state.status === 'background') {
                generation += 1
                state.status = 'stopped'
            }
        },

        /**
         * Run the same request again.
         *
         * @returns {Promise<void>}
         */
        tryAgain() {
            return request ? this.start(request) : Promise.resolve()
        },

        /**
         * Run the request as a background job and wait for its result.
         *
         * The result is saved to the history by the webhook; this polls for it
         * and puts its text in the state.
         *
         * @returns {Promise<void>} Resolves when the job finished, failed, or the wait ran out.
         */
        async runInBackground() {
            if (!request) return
            if (controller) controller.abort()
            generation += 1
            const mine = generation
            const previous = state.text
            reset()
            state.text = previous
            state.status = 'background'
            let receipt
            try {
                receipt = await api.startJob(request)
            } catch (error) {
                if (mine === generation) fail(error, false)
                return
            }
            for (let waited = 0; waited < POLL_LIMIT_MS; waited += POLL_INTERVAL_MS) {
                await sleep(POLL_INTERVAL_MS)
                if (mine !== generation) return
                let result
                try {
                    result = await api.pollJob(receipt.job_id)
                } catch (error) {
                    continue
                }
                if (result.status === 'done' && result.run) {
                    state.text = result.run.output
                    state.words = result.run.words
                    state.credits = result.run.credits
                    state.sources = result.run.sources || []
                    state.historyId = result.run.id
                    state.status = 'done'
                    afterRun()
                    return
                }
                if (result.status === 'failed' || result.status === 'unknown') {
                    state.error = { code: 'job_failed', message: '', refunded: true }
                    state.status = 'failed'
                    afterRun()
                    return
                }
            }
            state.error = { code: 'job_timeout', message: '', refunded: false }
            state.status = 'failed'
        },
    }
}
