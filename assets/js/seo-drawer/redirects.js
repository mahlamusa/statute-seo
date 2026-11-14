/**
 * Statute SEO - helpers for the drawer Advanced tab Redirects card.
 *
 * @since 1.0.0
 */

/**
 * Turn what the user typed as an old URL into the path a redirect stores.
 *
 * Accepts a full URL or a path; adds the leading slash a redirect source
 * must start with. Returns an empty string for empty input.
 *
 * @since 1.0.0
 *
 * @param {string} input Old URL or path.
 * @returns {string} Path with query string, starting with a slash.
 */
export function toRedirectPath(input) {
    const value = (input || '').trim()
    if (value === '') {
        return ''
    }
    if (/^https?:\/\//i.test(value)) {
        try {
            const url = new URL(value)
            return url.pathname + url.search
        } catch {
            return ''
        }
    }
    return value.startsWith('/') ? value : `/${value}`
}

/**
 * Origin and path of a URL without a trailing slash, for comparing redirect
 * targets. A relative URL is resolved against the base URL.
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
        return parsed.origin + parsed.pathname.replace(/\/+$/, '')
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
