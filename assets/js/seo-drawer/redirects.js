/**
 * Statute SEO - helpers for the drawer Advanced tab Redirects card.
 *
 * @since 1.0.0
 */

/**
 * Turn what the user typed as an old URL into the path a redirect stores.
 *
 * Accepts a full URL or a path; adds the leading slash a redirect source
 * must start with. Drops any query string or fragment, because redirects
 * match on the request path only. Returns an empty string for empty input.
 *
 * @since 1.0.0
 *
 * @param {string} input Old URL or path.
 * @returns {string} Path starting with a slash.
 */
export function toRedirectPath(input) {
    const value = (input || '').trim()
    if (value === '') {
        return ''
    }
    if (/^https?:\/\//i.test(value)) {
        try {
            return new URL(value).pathname
        } catch {
            return ''
        }
    }
    const path = value.split(/[?#]/)[0]
    return path.startsWith('/') ? path : `/${path}`
}

/**
 * Whether two redirect paths are the same request path.
 *
 * Follows how redirects are matched on the front end: case-insensitive, with
 * or without a trailing slash.
 *
 * @since 1.0.0
 *
 * @param {string} a First path.
 * @param {string} b Second path.
 * @returns {boolean} True when both paths match the same requests.
 */
export function isSameRedirectPath(a, b) {
    const normalize = (path) => (path || '').toLowerCase().replace(/\/+$/, '')
    return normalize(a) === normalize(b)
}

/**
 * Text to search redirects for, to find those that point to a page.
 *
 * The page path and query without a trailing slash, so targets stored with
 * or without the slash, as a path or a full URL, all contain it. The home
 * page gives an empty string, which lists every redirect.
 *
 * @since 1.0.0
 *
 * @param {string} url Permalink of the page.
 * @returns {string} Search text.
 */
export function redirectSearchText(url) {
    try {
        const parsed = new URL(url)
        return parsed.pathname.replace(/\/+$/, '') + parsed.search
    } catch {
        return ''
    }
}

/**
 * Origin, path without a trailing slash, and query of a URL, for comparing
 * redirect targets. The query keeps a plain permalink such as /?p=12 apart
 * from the home page. A relative URL is resolved against the base URL.
 *
 * @since 1.0.0
 *
 * @param {string} url  Absolute URL or path.
 * @param {string} base URL that relative paths are resolved against.
 * @returns {string} Comparable URL, or an empty string when it cannot be parsed.
 */
function comparableUrl(url, base) {
    try {
        const parsed = new URL(url, base)
        return parsed.origin + parsed.pathname.replace(/\/+$/, '') + parsed.search
    } catch {
        return ''
    }
}

/**
 * Redirects whose target is the given page.
 *
 * Targets are stored either as full URLs or as site paths, so both forms of
 * the page URL match.
 *
 * @since 1.0.0
 *
 * @param {Array<Object>} rows Redirect rows from the redirections REST route.
 * @param {string}        url  Permalink of the page open in the drawer.
 * @returns {Array<Object>} Matching rows.
 */
export function redirectsTo(rows, url) {
    const target = url ? comparableUrl(url, url) : ''
    if (target === '') {
        return []
    }
    return (rows || []).filter((row) => row && row.target_url && comparableUrl(row.target_url, url) === target)
}
