/**
 * Statute SEO - Rank tracking requests and helpers.
 *
 * Talks to `statute-seo/v1/rank-tracking` (tracked keywords with their
 * positions, add, remove, focus keyword candidates, one post's keywords) and
 * holds the small rules the rank tracking panel and the editor drawer show:
 * how typed keywords are split, the change arrow, the history chart points,
 * the plan's keyword limit, the rank check price, whether Statute Cloud
 * limited or paused the daily check for lack of credits and the wording of
 * the plan gate.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { cloudConfig, cloudRequest } from './cloudContext'
import { isSubscribed } from '@/js/pages/ai/aiCatalog'

/**
 * ID of the rank tracking tool in the AI tools registry.
 *
 * @since 1.0.0
 */
export const RANK_TRACKING_TOOL = 'rank-tracking'

/**
 * History ranges offered, in days.
 *
 * @since 1.0.0
 */
export const RANK_RANGES = [30, 90]

/**
 * Deepest position Statute Cloud reports; the chart draws "not ranking" below it.
 *
 * @since 1.0.0
 */
const DEEPEST_POSITION = 100

/**
 * Every tracked keyword with its position, change and history.
 *
 * @since 1.0.0
 *
 * @param {number} days Days of history.
 * @returns {Promise<Object>} `{ keywords, count, limit, data_available, cloud_error, tracking }`.
 */
export function fetchRankTracking(days) {
    return cloudRequest(`rank-tracking?days=${encodeURIComponent(days)}`)
}

/**
 * Start tracking keywords.
 *
 * @since 1.0.0
 *
 * @param {string[]} keywords Keywords.
 * @param {number}   postId   Post they are added for, 0 for none.
 * @param {number}   days     Days of history in the returned overview.
 * @returns {Promise<Object>} The overview.
 * @throws {Error} The mapped cloud error, with the body as `payload` and the HTTP status as `status`.
 */
export function trackKeywords(keywords, postId, days) {
    return cloudRequest('rank-tracking', {
        method: 'POST',
        body: JSON.stringify({ keywords, post_id: postId || 0, days }),
    })
}

/**
 * Stop tracking a keyword.
 *
 * @since 1.0.0
 *
 * @param {string} keyword Keyword.
 * @param {number} days    Days of history in the returned overview.
 * @returns {Promise<Object>} The overview.
 * @throws {Error} The mapped cloud error, with the body as `payload` and the HTTP status as `status`.
 */
export function untrackKeyword(keyword, days) {
    return cloudRequest('rank-tracking', {
        method: 'DELETE',
        body: JSON.stringify({ keyword, days }),
    })
}

/**
 * Focus keywords of published content not tracked yet.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{candidates: Array<{keyword: string, post_id: number, post_title: string}>}>}
 */
export function fetchRankCandidates() {
    return cloudRequest('rank-tracking/candidates')
}

/**
 * A post's tracked keywords with their positions.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @param {number} days   Days of history.
 * @returns {Promise<Object>} The overview plus `untracked_focus_keywords`.
 */
export function fetchPostRankings(postId, days) {
    return cloudRequest(`rank-tracking/posts/${encodeURIComponent(postId)}?days=${encodeURIComponent(days)}`)
}

/**
 * Split typed keywords on commas and new lines, trimmed, lower case and unique.
 *
 * Statute Cloud stores keywords in lower case, so the list shows what is tracked.
 *
 * @since 1.0.0
 *
 * @param {string} text Typed keywords.
 * @returns {string[]} Keywords.
 */
export function parseKeywords(text) {
    const keywords = String(text || '')
        .split(/[,\r\n]+/)
        .map((keyword) => keyword.trim().toLowerCase())
        .filter(Boolean)
    return [...new Set(keywords)]
}

/**
 * Direction of a change in position.
 *
 * Statute Cloud reports a positive change when the keyword moved up (a
 * smaller position number).
 *
 * @since 1.0.0
 *
 * @param {number|null} delta Change since the previous check.
 * @returns {string} `up`, `down`, `same`, or '' when unknown.
 */
export function deltaDirection(delta) {
    if (typeof delta !== 'number') return ''
    if (delta > 0) return 'up'
    if (delta < 0) return 'down'
    return 'same'
}

/**
 * Chart points for a keyword's history, higher meaning a better position.
 *
 * A day without a position (not ranking) is drawn at the bottom.
 *
 * @since 1.0.0
 *
 * @param {Array<{date: string, position: number|null}>} history History, oldest first.
 * @returns {number[]} Points from 0 (not ranking) to 100 (first place).
 */
export function historyPoints(history) {
    if (!Array.isArray(history)) return []
    return history.map((point) => {
        const position = point && typeof point.position === 'number' ? point.position : null
        return position === null ? 0 : Math.max(0, DEEPEST_POSITION + 1 - position)
    })
}

/**
 * The plan's keyword limit, when Statute Cloud reported it for the current plan.
 *
 * Statute Cloud only reports the limit when keywords would go over it, and
 * a limit reported for another plan no longer applies.
 *
 * @since 1.0.0
 *
 * @param {Object}      overview Overview from the server.
 * @param {string|null} plan     Current plan from the cloud context.
 * @returns {number|null} Limit, or null when unknown.
 */
export function keywordLimit(overview, plan) {
    const limit = overview && overview.limit
    if (!limit || typeof limit.limit !== 'number' || !plan || limit.plan !== plan) return null
    return limit.limit
}

/**
 * A rank check price, when it is well formed.
 *
 * @since 1.0.0
 *
 * @param {*} price `{ credits, per_keywords }` from Statute Cloud.
 * @returns {{credits: number, per_keywords: number}|null} Price, or null when missing or malformed.
 */
function validPrice(price) {
    if (!price || typeof price.credits !== 'number' || typeof price.per_keywords !== 'number' || price.per_keywords < 1) return null
    return { credits: price.credits, per_keywords: price.per_keywords }
}

/**
 * The rank check price Statute Cloud reports on the account.
 *
 * Each daily check costs `credits` for every started batch of
 * `per_keywords` keywords. A free check (0 credits) has no price to show.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {{credits: number, per_keywords: number}|null} Price, or null when unknown or free.
 */
export function rankCheckPrice(context) {
    const price = validPrice(context && context.pricing && context.pricing.rank_check)
    return price && price.credits > 0 ? price : null
}

/**
 * The notice to show when Statute Cloud limits or pauses the daily rank check.
 *
 * Paused means the balance does not cover one batch of keywords, so
 * nothing is checked. Limited means it does not cover the daily cost, so
 * only the oldest keywords it covers, in whole batches, are checked;
 * `covered` is that number of keywords, or null when the price is unknown.
 *
 * @since 1.0.0
 *
 * @param {Object|null} tracking `tracking` from the overview.
 * @returns {{status: string, balance: number|null, covered: number|null}|null} Notice, or null when tracking is active or unknown.
 */
export function trackingNotice(tracking) {
    if (!tracking || (tracking.status !== 'paused' && tracking.status !== 'limited')) return null
    const balance = typeof tracking.credit_balance === 'number' ? tracking.credit_balance : null
    if (tracking.status === 'paused') return { status: 'paused', balance, covered: 0 }

    const price = validPrice(tracking.price)
    const covered = price && price.credits > 0 && balance !== null
        ? Math.floor(Math.max(0, balance) / price.credits) * price.per_keywords
        : null
    return { status: 'limited', balance, covered }
}

/**
 * Whether an error is Statute Cloud refusing keywords over the plan's limit.
 *
 * @since 1.0.0
 *
 * @param {*} error Error thrown by a request.
 * @returns {boolean} True for the keyword limit error.
 */
export function isKeywordLimitError(error) {
    const body = error && typeof error === 'object' ? (error.payload || error) : null
    return Boolean(body) && body.code === 'keyword_limit_reached'
}

/**
 * Whether the current user may use rank tracking.
 *
 * Reads the tools PHP localized, which leave out the tool for users without
 * the capability to manage tracked keywords.
 *
 * @since 1.0.0
 *
 * @returns {boolean} True when PHP registered the tool for this user.
 */
export function rankTrackingAvailable() {
    const cloud = cloudConfig().cloud
    const tools = cloud && Array.isArray(cloud.tools) ? cloud.tools : []
    return tools.some((tool) => tool && tool.id === RANK_TRACKING_TOOL)
}

/**
 * Wording of the notice shown when the plan does not include rank tracking.
 *
 * Matches the credits dialog the notice opens: Subscribe for the free plan
 * and pay as you go, Upgrade for a paid plan. Used by the rank tracking panel
 * and the editor drawer rankings.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {{text: string, button: string}} Notice text and its button label.
 */
export function rankPlanGateCopy(context) {
    if (isSubscribed(context)) {
        return {
            text: __( 'Your Statute Cloud plan does not include rank tracking. Upgrade your plan to see positions.', 'statute-seo' ),
            button: __( 'Upgrade plan', 'statute-seo' ),
        }
    }
    return {
        text: __( 'Your Statute Cloud plan does not include rank tracking. Subscribe to a plan that does to see positions.', 'statute-seo' ),
        button: __( 'Subscribe', 'statute-seo' ),
    }
}
