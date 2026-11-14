/**
 * Statute SEO - Whether the Site Auditor has results to show.
 *
 * @since 1.0.0
 */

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
