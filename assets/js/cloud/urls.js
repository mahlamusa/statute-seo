/**
 * Statute SEO - URL helpers shared by the cloud features.
 *
 * Used by the cloud connect flow, the AI page (tool grid and credit meter),
 * the cloud audit tool and panel, the content brief panel and the rank
 * tracking panel.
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
