/**
 * Statute SEO - Turn the Dashboard's settled requests into its state.
 *
 * The Dashboard loads its stats, content health and score history, which
 * need the Dashboard capability, and the lowest scoring posts, which need
 * the Optimizer capability. A role given only the Dashboard capability
 * cannot load the posts, so that request failing hides the posts table
 * instead of turning the whole page into its error state. Used by the
 * Dashboard page.
 *
 * @since 1.0.0
 */

/**
 * Query of the "Pages, by score" table: the 10 lowest scoring posts.
 *
 * `score_min: 0` keeps the posts that have a score. The posts endpoint
 * sorts by score without dropping unaudited posts, which would otherwise
 * come first and show a misleading score of 0.
 *
 * @since 1.0.0
 *
 * @type {{orderby: string, order: string, per_page: number, score_min: number}}
 */
export const PAGES_TABLE_QUERY = Object.freeze({ orderby: 'score', order: 'asc', per_page: 10, score_min: 0 })

/**
 * Content health shown before anything has loaded.
 *
 * @since 1.0.0
 *
 * @returns {Object} Empty content health.
 */
export function emptyContentHealth() {
    return {
        total: 0,
        optimized: 0,
        missingMeta: 0,
        lowScore: 0,
        noFocusKeyword: 0,
        percentages: { optimized: 0, missingMeta: 0, lowScore: 0, noFocusKeyword: 0 },
        issuesByType: {},
    }
}

/**
 * Build the Dashboard state from its settled requests.
 *
 * @since 1.0.0
 *
 * @param {Array<PromiseSettledResult>} results Settled stats, content health, posts and score history requests, in that order.
 * @returns {{error: boolean, stats: Object, contentHealth: Object, posts: Array|null, history: Array}} State; `error` when a Dashboard request failed, `posts` null when the posts could not be loaded.
 */
export function dashboardState(results) {
    const [stats, health, posts, history] = results
    const error = [stats, health, history].some((result) => result.status !== 'fulfilled')
    const h = health.status === 'fulfilled' ? (health.value.data || {}) : {}
    const empty = emptyContentHealth()

    return {
        error,
        stats: stats.status === 'fulfilled' ? (stats.value.data.stats || {}) : {},
        contentHealth: {
            total: h.total || 0,
            optimized: h.optimized || 0,
            missingMeta: h.missingMeta || 0,
            lowScore: h.lowScore || 0,
            noFocusKeyword: h.noFocusKeyword || 0,
            percentages: h.percentages || empty.percentages,
            issuesByType: h.issuesByType || {},
        },
        posts: posts.status === 'fulfilled' ? (posts.value.data.posts || []) : null,
        history: history.status === 'fulfilled' && Array.isArray(history.value.data?.series) ? history.value.data.series : [],
    }
}
