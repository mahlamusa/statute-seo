/**
 * Shared 0-100 score to band classifier for the JS score chips.
 *
 * Mirrors `StatuteSeo\Utils\ScoreBands` in PHP so the block editor chip, the
 * Vue ScoreChip and the drawer header give a score the same label and colour
 * as the list table chip. tests/js/scoreBands.test.js reads the PHP class and
 * fails when the two drift apart.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'

/**
 * Stable band key for a score, the same keys `ScoreBands::band_key()` returns.
 *
 * @since 1.0.0
 *
 * @param {number|null|undefined} score 0-100 score, or null when no metric is available.
 *
 * @returns {string} One of: no-data, excellent, good, needs-work, poor, critical.
 */
export function scoreBandKey(score) {
    if (score === null || score === undefined) return 'no-data'
    if (score >= 90) return 'excellent'
    if (score >= 70) return 'good'
    if (score >= 50) return 'needs-work'
    if (score >= 30) return 'poor'
    return 'critical'
}

/**
 * Classify a score into its band metadata, as `ScoreBands::classify()` does.
 *
 * Labels are translated on every call so they use the locale data WordPress
 * loads into `wp.i18n`.
 *
 * @since 1.0.0
 *
 * @param {number|null|undefined} score 0-100 score, or null when no metric is available.
 *
 * @returns {{band: string, label: string, tone: string, soft: string}} Band metadata.
 */
export function scoreBand(score) {
    const band = scoreBandKey(score)
    switch (band) {
        case 'excellent':
            return { band, label: __('Excellent', 'statute-seo'), tone: 'var(--green, #1f8a5b)', soft: 'color-mix(in oklab, var(--green, #1f8a5b) 10%, transparent)' }
        case 'good':
            return { band, label: __('Good', 'statute-seo'), tone: 'var(--green, #1f8a5b)', soft: 'color-mix(in oklab, var(--green, #1f8a5b) 8%, transparent)' }
        case 'needs-work':
            return { band, label: __('Needs work', 'statute-seo'), tone: 'var(--gold, #c89020)', soft: 'color-mix(in oklab, var(--gold, #c89020) 12%, transparent)' }
        case 'poor':
            return { band, label: __('Poor', 'statute-seo'), tone: '#d97a2b', soft: 'color-mix(in oklab, #d97a2b 12%, transparent)' }
        case 'critical':
            return { band, label: __('Critical', 'statute-seo'), tone: 'var(--red, #c83a3a)', soft: 'color-mix(in oklab, var(--red, #c83a3a) 12%, transparent)' }
        default:
            return { band, label: __('No data', 'statute-seo'), tone: 'var(--ink-3, #7d8290)', soft: 'var(--surface-2, #f0f0f1)' }
    }
}
