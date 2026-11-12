/**
 * Statute SEO - Shared state for the optimize scope modal.
 *
 * One modal instance lives in the drawer app, and one on the Site Auditor
 * page. The AI tab (single post), the Posts-list bulk action, the Dashboard AI
 * card and the Site Auditor post rows open it with the posts to optimize and a
 * confirm callback that receives the chosen scope groups.
 *
 * @since 1.0.0
 */
import { reactive } from 'vue'

const state = reactive({
    open: false,
    postIds: [],
    bulk: false,
    onConfirm: null,
})

/**
 * Open the scope modal.
 *
 * @since 1.0.0
 *
 * @param {Object}   options
 * @param {number[]} options.postIds   Posts to optimize.
 * @param {Function} options.onConfirm Called with the chosen group keys and `{ featuredImage, postIds, notAudited }`
 *                                     (the previewed posts and the count left out for lack of an audit); may return a Promise.
 * @param {boolean}  [options.bulk]    Bulk run: the preview reads stored audits only and never audits inline.
 * @returns {void}
 */
export function openOptimizeScope({ postIds, onConfirm, bulk = false }) {
    state.postIds = postIds.map((id) => parseInt(id, 10)).filter(Boolean)
    state.bulk = bulk
    state.onConfirm = onConfirm
    state.open = true
}

/**
 * Close the scope modal.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
export function closeOptimizeScope() {
    state.open = false
    state.onConfirm = null
}

/**
 * Reactive modal state.
 *
 * @since 1.0.0
 *
 * @returns {{open: boolean, postIds: number[], bulk: boolean, onConfirm: Function|null}}
 */
export function useOptimizeScope() {
    return state
}

/**
 * Credits one post costs for a number of selected failing checks.
 *
 * Mirrors Statute Cloud: min(max, base + per_metric × checks), at least 1;
 * a post with no selected failing check is skipped and costs nothing.
 *
 * @since 1.0.0
 *
 * @param {{base: number, per_metric: number, max: number}} pricing Pricing from /v1/account.
 * @param {number} checks Selected failing checks for the post.
 * @returns {number} Credits.
 */
export function postCost(pricing, checks) {
    if (!pricing || checks <= 0) {
        return 0
    }
    return Math.max(1, Math.min(pricing.max, pricing.base + pricing.per_metric * checks))
}
