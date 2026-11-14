/**
 * Statute SEO - Turn AI output into HTML for an editor.
 *
 * The streamed output is text. Plain text becomes paragraphs (a blank line
 * starts a paragraph, a single line break becomes `<br>`), and a paragraph
 * whose every line starts with `-`, `*`, `•` or a number (`1.` or `1)`)
 * becomes a bulleted or numbered list, so list output such as pros and cons
 * goes into the editor as a real list. Output that already is block HTML is
 * passed on untouched. Either way the caller
 * sanitizes the result before it goes into an editor.
 *
 * @since 1.0.0
 */

const BLOCK_HTML = /^\s*<(p|h[1-6]|ul|ol|blockquote|table|pre|figure|div)[\s>]/i
const BULLET = /^\s*[-*•]\s+(.*)$/u
const NUMBERED = /^\s*\d+[.)]\s+(.*)$/u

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
        .map(paragraphToHtml)
        .join('\n')
}

/**
 * Turn one paragraph of text into HTML: a list when every line is a list item, else a paragraph.
 *
 * @since 1.0.0
 *
 * @param {string} paragraph Paragraph text.
 * @returns {string} HTML.
 */
function paragraphToHtml(paragraph) {
    const lines = paragraph.trim().split('\n').filter((line) => line.trim() !== '')
    for (const [pattern, tag] of [[BULLET, 'ul'], [NUMBERED, 'ol']]) {
        if (lines.every((line) => pattern.test(line))) {
            const items = lines.map((line) => `<li>${escapeHtml(line.match(pattern)[1].trim())}</li>`).join('')
            return `<${tag}>${items}</${tag}>`
        }
    }
    return `<p>${escapeHtml(paragraph.trim()).replace(/\n/g, '<br>')}</p>`
}
