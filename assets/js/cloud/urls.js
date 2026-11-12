/**
 * Statute SEO - URL helpers shared by the cloud features.
 *
 * Used by the cloud connect flow, the AI page (tool grid and credit meter),
 * the cloud audit tool and panel, the content brief panel and the rank
 * tracking panel. withQuery() is used by every admin script that sends a
 * query string to a plugin or WordPress REST route.
 *
 * @since 1.0.0
 */

/**
 * A link the plugin may open, or empty when it is not an http(s) URL.
 *
 * Billing, tool and result links come from filterable PHP data, scripts and
 * Statute Cloud, so anything else (for example a `javascript:` URL) is dropped.
 *
 * @since 1.0.0
 *
 * @param {*} url Candidate URL.
 * @returns {string} The URL, or an empty string.
 */
export function httpUrl(url) {
    return typeof url === 'string' && /^https?:\/\//i.test(url) ? url : ''
}

/**
 * A REST URL with query parameters appended.
 *
 * rest_url() returns a `?rest_route=` URL on sites with plain permalinks, so
 * the parameters join with `&` when the URL already has a query string.
 *
 * @since 1.0.0
 *
 * @param {string}                 url    REST URL, with or without a query string.
 * @param {Object|URLSearchParams} params Query parameters.
 * @returns {string} The URL with the parameters, or the URL unchanged when there are none.
 */
export function withQuery(url, params) {
    const query = new URLSearchParams(params).toString()
    if (!query) return url
    return url + (url.includes('?') ? '&' : '?') + query
}
