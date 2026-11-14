/**
 * Statute SEO - HTML sanitizer for AI output.
 *
 * The model's output is untrusted. Before it goes into an editor it is
 * filtered with DOMPurify, to the tags and attributes post content may carry
 * (the same idea as `wp_kses_post()`, which the server also applies when a
 * run is saved).
 *
 * @since 1.0.0
 */
import DOMPurify from 'dompurify'

export const ALLOWED_TAGS = [
    'a', 'abbr', 'b', 'blockquote', 'br', 'caption', 'cite', 'code', 'dd', 'dl', 'dt', 'em', 'figcaption', 'figure',
    'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i', 'li', 'mark', 'ol', 'p', 'pre', 'q', 's', 'span', 'strong', 'sub',
    'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul',
]

export const ALLOWED_ATTR = ['href', 'title', 'rel', 'lang', 'dir', 'colspan', 'rowspan', 'scope']

/**
 * Create a sanitizer.
 *
 * @since 1.0.0
 *
 * @param {Object} [purify] DOMPurify instance, replaceable for tests.
 * @returns {function(string): string} Function that returns safe HTML.
 * @throws {Error} When called and the environment has no DOM to sanitize with; unsafe HTML is never passed through.
 */
export function createHtmlSanitizer(purify = DOMPurify) {
    return (html) => {
        if (!purify || !purify.isSupported) {
            throw new Error('HTML cannot be sanitized here.')
        }
        return purify.sanitize(String(html), { ALLOWED_TAGS, ALLOWED_ATTR, ALLOW_DATA_ATTR: false })
    }
}

export const sanitizeHtml = createHtmlSanitizer()
