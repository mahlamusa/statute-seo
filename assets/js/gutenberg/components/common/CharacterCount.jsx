/**
 * SEO Maestro - Character Count component.
 *
 * Displays character count with color-coded feedback.
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * CharacterCount component.
 *
 * @param {Object} props           - Component props
 * @param {string} props.value     - Current value
 * @param {number} [props.min=0]   - Minimum characters
 * @param {number} [props.max=60]  - Maximum recommended characters
 * @param {number} [props.warnMax] - Warning threshold (max + 10)
 * @param {string} [props.label]   - Optional label suffix
 */
function CharacterCount( {
	value,
	min = 0,
	max = 60,
	warnMax,
	label,
} ) {
	// Ensure value is a string and handle edge cases
	const safeValue = typeof value === 'string' ? value : '';
	const length = safeValue.length;

	// Ensure numeric parameters are valid
	const safeMin = Math.max( 0, parseInt( min, 10 ) || 0 );
	const safeMax = Math.max( safeMin, parseInt( max, 10 ) || 60 );
	const threshold = warnMax ? Math.max( safeMax, parseInt( warnMax, 10 ) ) : safeMax + 10;

	// Determine color class
	let colorClass;
	if ( length >= safeMin && length <= safeMax ) {
		colorClass = 'seo-maestro-char-count--good';
	} else if ( length > safeMax && length <= threshold ) {
		colorClass = 'seo-maestro-char-count--warn';
	} else {
		colorClass = 'seo-maestro-char-count--over';
	}

	// Build display text with proper formatting
	const displayText = label
		? `${ length }/${ safeMax } ${ label }`
		: sprintf(
			/* translators: %1$d: current character count, %2$d: maximum characters */
			__( '%1$d/%2$d characters', 'seo-maestro' ),
			length,
			safeMax
		);

	return (
		<div
			className={ `seo-maestro-char-count ${ colorClass }` }
			aria-label={ sprintf(
				/* translators: %1$d: current character count, %2$d: maximum characters */
				__( 'Character count: %1$d of %2$d', 'seo-maestro' ),
				length,
				safeMax
			) }
		>
			{ displayText }
		</div>
	);
}

export default CharacterCount;
