/**
 * Statute SEO - Turn AI output into HTML for an editor.
 *
 * The streamed output is text. Plain text becomes paragraphs (a blank line
 * starts a paragraph, a single line break becomes `<br>`); output that
 * already is block HTML is passed on untouched. Either way the caller
 * sanitizes the result before it goes into an editor.
 *
 * @since 1.0.0
 */

const BLOCK_HTML = /^\s*<(p|h[1-6]|ul|ol|blockquote|table|pre|figure|div)[\s>]/i

/**
 * Escape text for HTML.
 *
 * @since 1.0.0
 *
 * @param {string} text Text.
 * @returns {string} Escaped text.
 */
export function escapeHtml(text) {
    return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')
}

/**
 * Turn output into HTML.
 *
 * @since 1.0.0
 *
 * @param {string} output Streamed output.
 * @returns {string} HTML, or an empty string when there is no text.
 */
export function outputToHtml(output) {
    const text = String(output || '').trim()
    if (text === '') return ''
    if (BLOCK_HTML.test(text)) return text

    return text
        .split(/\n{2,}/)
        .map((paragraph) => `<p>${escapeHtml(paragraph.trim()).replace(/\n/g, '<br>')}</p>`)
        .join('\n')
}
