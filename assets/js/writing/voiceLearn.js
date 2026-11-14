/**
 * Statute SEO - Learn from my posts: the post picker client and the learning run.
 *
 * Learning is a writing run with the `voice.learn` action. The plugin route
 * `statute-seo/v1/voice-learn` reads the picked posts' text on the server
 * and returns the stream ticket, so the browser sends only post IDs. The
 * draft streams like any other run and is saved to the history through
 * `/write/complete`. There is no background fallback: the draft is only
 * useful in the open form.
 *
 * @since 1.0.0
 */
import { cloudRequest } from '@/js/cloud/cloudContext'
import { createWritingRun, initialRunState } from './createWritingRun'
import { completeRun, pollJob } from './writingApi'

// Answer of the plugin route when Statute Cloud does not offer voice learning yet.
export const LEARN_UNAVAILABLE = 'voice_learn_unavailable'

/**
 * Published posts the picker offers.
 *
 * @since 1.0.0
 *
 * @param {string} search Words to search for; empty for the most recent posts.
 * @returns {Promise<{posts: Array<{id: number, title: string, type: string, date: string}>, min: number, max: number}>} Posts and how many to pick.
 */
export function listLearnPosts(search = '') {
    return cloudRequest('voice-learn/posts', { query: search ? { search } : {} })
}

/**
 * Ask for a `voice.learn` stream ticket.
 *
 * @since 1.0.0
 *
 * @param {Object} run Learning run from {@see learnRun}.
 * @returns {Promise<Object>} Ticket, as `requestTicket()` in `writingApi.js` returns it.
 */
export function requestLearnTicket(run) {
    return cloudRequest('voice-learn', { method: 'POST', body: JSON.stringify({ post_ids: run.input.post_ids }) })
}

/**
 * The run for the picked posts.
 *
 * @since 1.0.0
 *
 * @param {number[]} postIds Picked post IDs.
 * @returns {Object} Run for `createWritingRun().start()`; its input is what the history keeps.
 */
export function learnRun(postIds) {
    return { action: 'voice.learn', kind: 'voice', tier: 'standard', input: { post_ids: postIds } }
}

/**
 * Whether a run failed because Statute Cloud does not offer voice learning yet.
 *
 * @since 1.0.0
 *
 * @param {Object|null} error The run state's `error`.
 * @returns {boolean} True for the not available answer.
 */
export function isLearnUnavailable(error) {
    return Boolean(error && error.code === LEARN_UNAVAILABLE)
}

/**
 * Create a learning run.
 *
 * @since 1.0.0
 *
 * @param {Object}   deps
 * @param {Object}   [deps.state]       State object to fill; pass a Vue `reactive()` for a reactive run.
 * @param {function} deps.readStream    `readStream()` of `streamClient.js`.
 * @param {function} [deps.handleError] Opens the Connect or credits dialog for an error; returns true when it did.
 * @param {function} [deps.afterRun]    Called when a run ends.
 * @param {Object}   [deps.api]         Replacement `requestTicket` and `completeRun`, for tests.
 * @returns {Object} Controller, as `createWritingRun()` returns it.
 */
export function createVoiceLearn({ state = initialRunState(), readStream, handleError, afterRun, api = {} }) {
    return createWritingRun({
        state,
        readStream,
        handleError,
        afterRun,
        api: {
            requestTicket: requestLearnTicket,
            completeRun,
            startJob: () => Promise.reject(new Error('Learning has no background run.')),
            pollJob,
            ...api,
        },
    })
}
