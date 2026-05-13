/**
 * Statute SEO - Internationalization composable for Vue.
 *
 * Provides WordPress i18n functions for Vue components.
 */
/**
 * WordPress i18n reference.
 */
const wpI18n = typeof window !== 'undefined' && window.wp?.i18n;

/**
 * Translate a string.
 *
 * @param {string} text   Text to translate
 * @param {string} domain Text domain (default: statute-seo)
 * @return {string} Translated text
 */
export function __( text, domain = 'statute-seo' ) {
	if ( wpI18n ) {
		return wpI18n.__( text, domain );
	}
	return text;
}

/**
 * Translate with context.
 *
 * @param {string} text    Text to translate
 * @param {string} context Context for translation
 * @param {string} domain  Text domain
 * @return {string} Translated text
 */
export function _x( text, context, domain = 'statute-seo' ) {
	if ( wpI18n ) {
		return wpI18n._x( text, context, domain );
	}
	return text;
}

/**
 * Translate plural form.
 *
 * @param {string} single Singular form
 * @param {string} plural Plural form
 * @param {number} number Number to determine form
 * @param {string} domain Text domain
 * @return {string} Translated text
 */
export function _n( single, plural, number, domain = 'statute-seo' ) {
	if ( wpI18n ) {
		return wpI18n._n( single, plural, number, domain );
	}
	return number === 1 ? single : plural;
}

/**
 * Translate plural form with context.
 *
 * @param {string} single  Singular form
 * @param {string} plural  Plural form
 * @param {number} number  Number to determine form
 * @param {string} context Context for translation
 * @param {string} domain  Text domain
 * @return {string} Translated text
 */
export function _nx( single, plural, number, context, domain = 'statute-seo' ) {
	if ( wpI18n ) {
		return wpI18n._nx( single, plural, number, context, domain );
	}
	return number === 1 ? single : plural;
}

/**
 * Format a string with placeholders.
 *
 * @param {string} format Format string with %s, %d, etc.
 * @param {...*}  args   Arguments to insert
 * @return {string} Formatted string
 */
export function sprintf( format, ...args ) {
	if ( wpI18n?.sprintf ) {
		return wpI18n.sprintf( format, ...args );
	}

	// Simple fallback implementation
	return format.replace( /%([sdf])/g, ( match, type ) => {
		const arg = args.shift();
		switch ( type ) {
			case 's':
				return String( arg ?? '' );
			case 'd':
			case 'f':
				return String( Number( arg ) ?? 0 );
			default:
				return match;
		}
	} );
}

/**
 * Vue composable for i18n functions.
 *
 * @return {Object} i18n functions
 */
export function useI18n() {
	return {
		__,
		_x,
		_n,
		_nx,
		sprintf,
	};
}

export default useI18n;
