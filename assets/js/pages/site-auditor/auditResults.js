/**
 * Statute SEO - Whether the Site Auditor has results to show, and its state pill.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'

/**
 * Whether a completed audit stored results.
 *
 * The results endpoint answers with an empty object until the first audit
 * completes, which must not read as a clean site with a perfect score.
 *
 * @since 1.0.0
 *
 * @param {Object|null} results Body of the site-audit/results endpoint.
 * @returns {boolean} True when an audit has completed.
 */
export function hasAuditResults(results) {
    return Boolean(results && results.completed_at)
}

/**
 * Tone and label of the Site Auditor state pill.
 *
 * A finished audit reports the complete state, which must not read as idle.
 *
 * @since 1.0.0
 *
 * @param {string} state Audit state from the site-audit/status endpoint.
 * @returns {{tone: string, label: string}} Pill tone and translated label; idle for an unknown state.
 */
export function auditStatePill(state) {
    const pills = {
        idle:      { tone: 'neutral', label: __( 'Idle', 'statute-seo' ) },
        running:   { tone: 'accent', label: __( 'Running', 'statute-seo' ) },
        complete:  { tone: 'green', label: __( 'Complete', 'statute-seo' ) },
        cancelled: { tone: 'gold', label: __( 'Cancelled', 'statute-seo' ) },
        failed:    { tone: 'red', label: __( 'Failed', 'statute-seo' ) },
    }
    return pills[state] || pills.idle
}
