/**
 * Statute SEO - Read the Search Console errors the plugin REST routes send back.
 *
 * Statute Cloud keeps the Search Console property per site. When it has no
 * property for this site, or no Google connection, the plugin clears its own
 * copy and answers with `gsc_property_required` or `gsc_not_connected`, so the
 * page has to reload its status to show the property picker or the connect
 * button. A property choice Statute Cloud refuses gets its own message, and the
 * picker defaults to the first property Statute Cloud says covers this site.
 * Used by the Search Console page only.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'

/**
 * Codes after which the Search Console status changed on the server.
 *
 * @since 1.0.0
 *
 * @type {string[]}
 */
const STATUS_CHANGED_CODES = ['gsc_property_required', 'gsc_not_connected']

/**
 * Read the error code from a failed REST call.
 *
 * @since 1.0.0
 *
 * @param {Object} error Axios error.
 * @returns {string} The code, or an empty string.
 */
function errorCode(error) {
    const code = error?.response?.data?.code
    return typeof code === 'string' ? code : ''
}

/**
 * Whether a failed dashboard call means the page must reload its status.
 *
 * @since 1.0.0
 *
 * @param {Object} error Axios error.
 * @returns {boolean} True when the server cleared the property or the connection.
 */
export function needsStatusReload(error) {
    return STATUS_CHANGED_CODES.includes(errorCode(error))
}

/**
 * Message to show when choosing a property failed.
 *
 * @since 1.0.0
 *
 * @param {Object} error Axios error.
 * @returns {string} Translated message.
 */
export function selectPropertyErrorMessage(error) {
    const code = errorCode(error)
    if (code === 'property_not_for_site') {
        return __( 'This property does not cover this site’s address.', 'statute-seo' )
    }
    if (code === 'property_not_owned') {
        return __( 'Statute Cloud cannot use that property for this site. Check that your Google account has access to it.', 'statute-seo' )
    }
    return error?.response?.data?.message || __( 'Could not select that property.', 'statute-seo' )
}

/**
 * Whether Statute Cloud flagged a property as not covering this site.
 *
 * A property without the flag is not marked, so an older stored list stays choosable.
 *
 * @since 1.0.0
 *
 * @param {Object} property Property from the status (`siteUrl`, `permissionLevel`, `coversSite`).
 * @returns {boolean} True when the property does not cover this site.
 */
export function isNotCovering(property) {
    return property?.coversSite === false
}

/**
 * The property the picker selects first: the first one that covers this site.
 *
 * @since 1.0.0
 *
 * @param {Object[]} properties Properties from the status.
 * @returns {string|null} Its siteUrl, or null when none is flagged as covering.
 */
export function defaultProperty(properties) {
    const covering = (Array.isArray(properties) ? properties : []).find((p) => p?.coversSite === true)
    return covering ? covering.siteUrl : null
}
