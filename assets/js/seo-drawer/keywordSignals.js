/**
 * Statute SEO - focus keyword signals for the drawer General tab.
 *
 * Matches the server audit: the keyword counts as present when the text
 * contains it, ignoring case.
 *
 * @since 1.0.0
 */

/**
 * Turn post content HTML into plain text with single spaces.
 *
 * @since 1.0.0
 *
 * @param {string} html Post content.
 * @returns {string} Plain text.
 */
export function htmlToText(html) {
    return (html || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim()
}

/**
 * Whether a text contains a keyword, ignoring case.
 *
 * @since 1.0.0
 *
 * @param {string} text    Text to search.
 * @param {string} keyword Focus keyword.
 * @returns {boolean} True when the keyword appears in the text.
 */
export function containsKeyword(text, keyword) {
    const needle = (keyword || '').trim().toLowerCase()
    return needle !== '' && (text || '').toLowerCase().includes(needle)
}
