/**
 * Statute SEO - Credit estimate for a writing run.
 *
 * Writing is billed by words generated, per quality tier, reserved before the
 * run and settled on the words Statute Cloud actually sent. This estimate
 * reads the `pricing.writing` block of the cloud context
 * (`tiers.<tier>.words_per_credit`, `input_words_per_credit`,
 * `minimum_credits`). The estimate is shown before a run; the credits charged
 * come from Statute Cloud's `done` event, never from here.
 *
 * @since 1.0.0
 */
import { __, _n, sprintf } from '@wordpress/i18n'

const ASIAN_CHARACTER = /[\u0e00-\u0e7f\u3040-\u30ff\u3400-\u4dbf\u4e00-\u9fff]/gu

/**
 * Count the words in a text the way Statute Cloud does.
 *
 * Whitespace-separated tokens, except Chinese, Japanese and Thai
 * characters, which count as half a word each.
 *
 * @since 1.0.0
 *
 * @param {string} text Text.
 * @returns {number} Word count, rounded up.
 */
export function countWords(text) {
    if (typeof text !== 'string' || text.trim() === '') return 0
    const asian = (text.match(ASIAN_CHARACTER) || []).length
    const rest = text.replace(ASIAN_CHARACTER, ' ').trim()
    const tokens = rest === '' ? 0 : rest.split(/\s+/u).length
    return tokens + Math.ceil(asian / 2)
}

/**
 * The credits a run may cost.
 *
 * The most is `ceil(maxWords / words_per_credit + inputWords / input_words_per_credit)`,
 * the way Statute Cloud prices a run; the least is the minimum charge per run.
 *
 * @since 1.0.0
 *
 * @param {Object|null} writing  The `pricing.writing` block, or null when Statute Cloud does not report it.
 * @param {Object}      run
 * @param {string}      run.tier       `standard` or `premium`.
 * @param {number}      run.maxWords   Most words the run may generate.
 * @param {number}      [run.inputWords] Words sent as input.
 * @returns {{min: number, max: number}|null} Credit range, or null when the price is unknown.
 */
export function estimateCredits(writing, { tier, maxWords, inputWords = 0 }) {
    const prices = writing && writing.tiers && writing.tiers[tier]
    if (!prices || !(prices.words_per_credit > 0) || !(prices.input_words_per_credit > 0)) return null

    const minimum = Math.max(1, prices.minimum_credits || 1)
    const needed = Math.ceil(maxWords / prices.words_per_credit + inputWords / prices.input_words_per_credit)
    return { min: minimum, max: Math.max(minimum, needed) }
}

/**
 * The estimate for a run from the cloud context.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @param {Object} run     As for {@see estimateCredits}.
 * @returns {{min: number, max: number}|null} Credit range, or null when unknown.
 */
export function estimateFromContext(context, run) {
    return estimateCredits(context && context.pricing ? context.pricing.writing : null, run)
}

/**
 * A credit range as short text, such as "1 to 3 credits".
 *
 * @since 1.0.0
 *
 * @param {{min: number, max: number}|null} range Credit range, or null when unknown.
 * @returns {string} Translated text, empty when the range is unknown.
 */
export function creditRangeLabel(range) {
    if (!range) return ''
    if (range.min === range.max) {
        /* translators: %d: credits */
        return sprintf( _n( '%d credit', '%d credits', range.max, 'statute-seo' ), range.max )
    }
    /* translators: 1: fewest credits, 2: most credits */
    return sprintf( _n( '%1$d to %2$d credits', '%1$d to %2$d credits', range.max, 'statute-seo' ), range.min, range.max )
}

/**
 * A credit range as an approximate cost, such as "About 1 to 3 credits" or "About 2 credits".
 *
 * @since 1.0.0
 *
 * @param {{min: number, max: number}|null} range Credit range, or null when unknown.
 * @returns {string} Translated text, empty when the range is unknown.
 */
export function aboutCreditsLabel(range) {
    /* translators: %s: credits, such as "1 to 3 credits" */
    return range ? sprintf( __( 'About %s', 'statute-seo' ), creditRangeLabel( range ) ) : ''
}

/**
 * A credit range as the estimated cost of a run, such as "Estimated cost: 1 to 3 credits".
 *
 * @since 1.0.0
 *
 * @param {{min: number, max: number}|null} range Credit range, or null when unknown.
 * @returns {string} Translated text, empty when the range is unknown.
 */
export function estimatedCostLabel(range) {
    /* translators: %s: credits, such as "1 to 3 credits" */
    return range ? sprintf( __( 'Estimated cost: %s', 'statute-seo' ), creditRangeLabel( range ) ) : ''
}
