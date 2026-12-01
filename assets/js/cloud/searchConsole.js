/**
 * Statute SEO - Read the Search Console errors the plugin REST routes send back.
 *
 * Statute Cloud keeps the Search Console property per site. When it has no
 * property for this site, or no Google connection, the plugin clears its own
 * copy and answers with `gsc_property_required` or `gsc_not_connected`, so the
 * page has to reload its status to show the property picker or the connect
 * button. A property choice Statute Cloud refuses gets its own message, and the
 * picker defaults to the first property Statute Cloud says covers this site.
 * It also reads the result of connecting Google and picks the coverage table
 * columns the response carries. Used by the Search Console page only.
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

/**
 * Sentence for the error code the Google Search Console connection came back with.
 *
 * The codes come from Google's consent screen, Statute Cloud and the plugin's
 * session exchange. Any other value gets the general sentence and is never
 * shown, so a crafted link cannot make the page show text of its choosing.
 *
 * @since 1.0.0
 *
 * @param {string} code Error code from the `gsc_error` query argument.
 * @returns {string} Translated sentence.
 */
export function gscConnectErrorMessage(code) {
    switch (code) {
        case 'access_denied':
            return __( 'Google Search Console did not connect: access was not allowed on the Google screen. Connect again and allow access.', 'statute-seo' )
        case 'scope_not_granted':
            return __( 'Google Search Console did not connect: permission to view your Search Console data was not given on the Google screen. Connect again and leave that permission ticked.', 'statute-seo' )
        case 'session_expired':
        case 'invalid_session':
            return __( 'Google Search Console did not connect: the connection took too long to finish or was already used. Connect again.', 'statute-seo' )
        case 'token_exchange_failed':
        case 'missing_code':
            return __( 'Google Search Console did not connect: Google did not confirm the connection. Connect again.', 'statute-seo' )
        case 'organization_inactive':
            return __( 'Google Search Console did not connect: your Statute Cloud account is not active.', 'statute-seo' )
        case 'session_account_mismatch':
            return __( 'Google Search Console did not connect: the connection was started from a different Statute Cloud account. Connect again from this site.', 'statute-seo' )
        case 'cloud_timeout':
            return __( 'Google Search Console did not connect: Google took too long to answer. Connect again.', 'statute-seo' )
        case 'cloud_unreachable':
            return __( 'Google Search Console did not connect: this site could not reach Statute Cloud to finish connecting. Try again in a few minutes.', 'statute-seo' )
        case 'return_not_verified':
            return __( 'Google Search Console did not connect: this site could not confirm that you started the connection, or it was started too long ago. Connect again from this page.', 'statute-seo' )
        default:
            return __( 'Google Search Console did not connect. Connect again.', 'statute-seo' )
    }
}

/**
 * Read the Google connection result from the URL, then drop it so a reload does not repeat it.
 *
 * @since 1.0.0
 *
 * @param {Window} win Browser window.
 * @returns {string} The error sentence, or an empty string when the connection did not fail.
 */
export function takeGscCallback(win = window) {
    const params = new URLSearchParams(win.location.search)
    if (!params.has('gsc_connected') && !params.has('gsc_error')) return ''

    const code = params.get('gsc_error')
    params.delete('gsc_connected')
    params.delete('gsc_error')
    const query = params.toString()
    win.history.replaceState(null, '', win.location.pathname + (query ? '?' + query : '') + win.location.hash)

    return code === null ? '' : gscConnectErrorMessage(code)
}

/**
 * Optional coverage table columns, in display order.
 *
 * @since 1.0.0
 *
 * @type {Array<{key: string, label: string}>}
 */
const COVERAGE_COLUMNS = [
    { key: 'error_type', label: __( 'Issue', 'statute-seo' ) },
    { key: 'reason', label: __( 'Reason', 'statute-seo' ) },
    { key: 'last_crawl', label: __( 'Last crawl', 'statute-seo' ) },
]

/**
 * Coverage table columns, besides the URL, that the error rows carry.
 *
 * Statute Cloud sends `url` and `error_type` today; a column shows only when
 * at least one row has a value for it, so no column stays empty.
 *
 * @since 1.0.0
 *
 * @param {Object[]} errors Coverage error rows.
 * @returns {Array<{key: string, label: string}>} Columns to show.
 */
export function coverageColumns(errors) {
    const rows = Array.isArray(errors) ? errors : []
    return COVERAGE_COLUMNS.filter(({ key }) => rows.some((row) => row && row[key] !== undefined && row[key] !== null && row[key] !== ''))
}

/**
 * Kind of a Search Console property.
 *
 * @since 1.0.0
 *
 * @param {string} siteUrl Property identifier, such as `sc-domain:example.com` or `https://example.com/`.
 * @returns {'domain'|'url'} `domain` for a Domain property, `url` for a URL-prefix property.
 */
export function propertyKind(siteUrl) {
    return String(siteUrl || '').startsWith('sc-domain:') ? 'domain' : 'url'
}

/**
 * Address of a property as people read it, without the `sc-domain:` prefix.
 *
 * @since 1.0.0
 *
 * @param {string} siteUrl Property identifier.
 * @returns {string} For example `example.com` or `https://example.com/`.
 */
export function propertyAddress(siteUrl) {
    return String(siteUrl || '').replace(/^sc-domain:/, '')
}

/**
 * Plain name of a Search Console permission level.
 *
 * @since 1.0.0
 *
 * @param {string} level Google's permission level, such as `siteOwner`.
 * @returns {string} Translated name; the level itself when it is unknown.
 */
export function permissionLabel(level) {
    switch (level) {
        case 'siteOwner':
            return __( 'Owner', 'statute-seo' )
        case 'siteFullUser':
            return __( 'Full user', 'statute-seo' )
        case 'siteRestrictedUser':
            return __( 'Restricted user', 'statute-seo' )
        case 'siteUnverifiedUser':
            return __( 'Not verified', 'statute-seo' )
        default:
            return String(level || '')
    }
}

/**
 * Google verification code from what the user pasted.
 *
 * Accepts the code itself or the whole `<meta name="google-site-verification" content="…">` tag.
 *
 * @since 1.0.0
 *
 * @param {string} input Pasted text.
 * @returns {string} The code, or an empty string when none is found.
 */
export function verificationCode(input) {
    const text = String(input || '').trim()
    const fromTag = text.match(/content\s*=\s*["']([^"']+)["']/i)
    const code = fromTag ? fromTag[1].trim() : text
    return /^[A-Za-z0-9_-]+$/.test(code) ? code : ''
}

/**
 * Whether Google can reach a site address to verify it.
 *
 * Local development addresses, such as `localhost`, `.local`, `.test` and
 * private IP addresses, cannot be added to Search Console.
 *
 * @since 1.0.0
 *
 * @param {string} siteUrl Site address.
 * @returns {boolean} True for a public address.
 */
export function isPublicSiteUrl(siteUrl) {
    let host
    try {
        host = new URL(siteUrl).hostname.toLowerCase()
    } catch {
        return false
    }
    if (host === 'localhost' || /\.(localhost|local|test|example|invalid)$/.test(host)) {
        return false
    }
    return !/^(127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|\[?::1\]?$)/.test(host)
}
