/**
 * Statute SEO - Data and labels for the Dashboard AI card.
 *
 * @since 1.0.0
 */
import { __, _n, sprintf } from '@wordpress/i18n'
import api from '@/js/api'
import { postCost } from '@/js/seo-drawer/optimize/useOptimizeScope'

/**
 * Highest score that counts as low, the same cut as the Dashboard content health count (under 40).
 *
 * @since 1.0.0
 *
 * @type {number}
 */
export const LOW_SCORE_MAX = 39

/**
 * Most low-score posts one Optimize run sends: one page of the posts endpoint, newest first.
 *
 * @since 1.0.0
 *
 * @type {number}
 */
export const LOW_SCORE_RUN_SIZE = 50

/**
 * Published posts with a low SEO score, from the first page of the posts endpoint.
 *
 * @since 1.0.0
 *
 * @returns {Promise<number[]>} Post IDs, at most {@link LOW_SCORE_RUN_SIZE}, newest first.
 * @throws {Error} When the request fails.
 */
export async function fetchLowScorePostIds() {
    const { data } = await api.get('/posts', { params: { score_max: LOW_SCORE_MAX } })
    return Array.isArray(data && data.posts) ? data.posts.map((post) => post.id) : []
}

/**
 * Per-post price of an action, for example "1 credit a post".
 *
 * @since 1.0.0
 *
 * @param {number|null} cost Credits one post costs, or null when the cloud does not report it.
 * @returns {string} Label, or empty when the cost is unknown.
 */
export function perPostLabel(cost) {
    if (typeof cost !== 'number') return ''
    /* translators: %d: credits one post costs */
    return sprintf( _n( '%d credit a post', '%d credits a post', cost, 'statute-seo' ), cost )
}

/**
 * Per-post price range of an AI optimize, for example "1 to 6 credits a post".
 *
 * @since 1.0.0
 *
 * @param {{base: number, per_metric: number, max: number}|null} pricing Optimize pricing from the cloud context.
 * @returns {string} Label, or empty when the cloud does not report the pricing.
 */
export function optimizePriceLabel(pricing) {
    if (!pricing || typeof pricing.max !== 'number') return ''
    const min = postCost(pricing, 1)
    if (min >= pricing.max) return perPostLabel(pricing.max)
    /* translators: 1: fewest credits one post costs, 2: most credits one post costs */
    return sprintf( _n( '%1$d to %2$d credit a post', '%1$d to %2$d credits a post', pricing.max, 'statute-seo' ), min, pricing.max )
}

/**
 * Description of the Optimize low-score posts action, for example "70 posts score under 40. The 50 newest are optimized per run.".
 *
 * @since 1.0.0
 *
 * @param {number} count Published posts scoring under 40.
 * @param {{base: number, per_metric: number, max: number}|null} pricing Optimize pricing from the cloud context.
 * @returns {string} Label, with the run size when one run cannot take every post and the price when the cloud reports it.
 */
export function lowScoreLabel(count, pricing) {
    /* translators: %d: number of posts with an SEO score under 40 */
    const parts = [sprintf( _n( '%d post scores under 40.', '%d posts score under 40.', count, 'statute-seo' ), count )]
    if (count > LOW_SCORE_RUN_SIZE) {
        /* translators: %d: most posts one optimize run sends */
        parts.push(sprintf( __( 'The %d newest are optimized per run.', 'statute-seo' ), LOW_SCORE_RUN_SIZE ))
    }
    const price = optimizePriceLabel(pricing)
    if (price) parts.push(`${price}.`)
    return parts.join(' ')
}
