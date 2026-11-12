/**
 * Statute SEO - Which Site Auditor findings offer Optimize with AI.
 *
 * Their post rows open the optimize scope modal for that post.
 *
 * @since 1.0.0
 */

/**
 * Finding types whose rows are posts; author and term findings list users and terms.
 *
 * @since 1.0.0
 *
 * @type {string[]}
 */
export const POST_FINDING_TYPES = Object.freeze([
    'duplicate_titles',
    'missing_meta_description',
    'missing_focus_keywords',
    'thin_content',
    'missing_alt_text',
    'orphaned_content',
])

/**
 * Whether the rows of a finding are posts AI can optimize.
 *
 * @since 1.0.0
 *
 * @param {Object} issue Site Auditor finding.
 * @returns {boolean} True for post findings.
 */
export function isPostFinding(issue) {
    return Boolean(issue) && POST_FINDING_TYPES.includes(issue.type)
}
