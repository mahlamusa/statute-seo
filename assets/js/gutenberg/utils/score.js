/**
 * SEO Maestro - Score utility functions.
 */

/**
 * CSS class thresholds for SEO scores.
 */
export const SCORE_THRESHOLDS = {
	EXCELLENT: 90,
	GOOD: 70,
	AVERAGE: 50,
	POOR: 30,
};

/**
 * Get the CSS class name for a given SEO score.
 *
 * @param {number} score - SEO score (0-100)
 * @return {string} CSS class name
 */
export function getScoreClass( score ) {
	if ( score >= SCORE_THRESHOLDS.EXCELLENT ) {
		return 'seo-maestro-score--excellent';
	}
	if ( score >= SCORE_THRESHOLDS.GOOD ) {
		return 'seo-maestro-score--good';
	}
	if ( score >= SCORE_THRESHOLDS.AVERAGE ) {
		return 'seo-maestro-score--average';
	}
	if ( score >= SCORE_THRESHOLDS.POOR ) {
		return 'seo-maestro-score--poor';
	}
	return 'seo-maestro-score--critical';
}

/**
 * Get the CSS color variable for a given SEO score.
 *
 * @param {number} score - SEO score (0-100)
 * @return {string} CSS variable name
 */
export function getScoreColor( score ) {
	if ( score >= SCORE_THRESHOLDS.EXCELLENT ) {
		return 'var(--seo-score-excellent)';
	}
	if ( score >= SCORE_THRESHOLDS.GOOD ) {
		return 'var(--seo-score-good)';
	}
	if ( score >= SCORE_THRESHOLDS.AVERAGE ) {
		return 'var(--seo-score-average)';
	}
	if ( score >= SCORE_THRESHOLDS.POOR ) {
		return 'var(--seo-score-poor)';
	}
	return 'var(--seo-score-critical)';
}

/**
 * Count errors and warnings in criteria array.
 *
 * @param {Array} criteria - Array of criterion objects
 * @return {number} Number of fail/warning items
 */
export function getSectionErrorCount( criteria ) {
	if ( ! criteria || ! criteria.length ) {
		return 0;
	}
	return criteria.filter( ( c ) => c.status === 'fail' || c.status === 'warning' ).length;
}

/**
 * Get total error count across all sections.
 *
 * @param {Object} criteria - Criteria object with section keys
 * @return {number} Total error count
 */
export function getTotalErrorCount( criteria ) {
	if ( ! criteria ) {
		return 0;
	}
	return Object.values( criteria ).reduce( ( total, section ) => {
		return total + getSectionErrorCount( section );
	}, 0 );
}

/**
 * Check if score is passing (>= 70).
 *
 * @param {number} score - SEO score
 * @return {boolean} True if passing
 */
export function isScorePassing( score ) {
	return score >= SCORE_THRESHOLDS.GOOD;
}

/**
 * Get a human-readable score label.
 *
 * @param {number} score - SEO score
 * @return {string} Label (Excellent, Good, Average, Poor, Critical)
 */
export function getScoreLabel( score ) {
	if ( score >= SCORE_THRESHOLDS.EXCELLENT ) return 'Excellent';
	if ( score >= SCORE_THRESHOLDS.GOOD ) return 'Good';
	if ( score >= SCORE_THRESHOLDS.AVERAGE ) return 'Average';
	if ( score >= SCORE_THRESHOLDS.POOR ) return 'Poor';
	return 'Critical';
}
