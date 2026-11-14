/**
 * Statute SEO - Turn AI output into HTML for an editor.
 *
 * The streamed output is text. Plain text becomes paragraphs (a blank line
 * starts a paragraph, a single line break becomes `<br>`), and a paragraph
 * whose every line starts with `-`, `*`, `•` or a number (`1.` or `1)`)
 * becomes a bulleted or numbered list, so list output such as pros and cons
 * goes into the editor as a real list. A line starting with `#` becomes a
 * heading, and common inline Markdown (`**bold**`, `*italic*`, `` `code` ``
 * and `[text](https://…)` links) becomes the matching tags; inline HTML tags
 * in the text are kept. Output that already is block HTML is passed on
 * untouched. Either way the caller sanitizes the result before it goes into
 * an editor or the page.
 *
 * @since 1.0.0
 */

const BLOCK_HTML = /^\s*<(p|h[1-6]|ul|ol|blockquote|table|pre|figure|div)[\s>]/i
const BULLET = /^\s*[-*•]\s+(.*)$/u
const NUMBERED = /^\s*\d+[.)]\s+(.*)$/u
const HEADING = /^\s*(#{1,6})\s+(.*?)\s*#*\s*$/u
const INLINE_HTML = /<(strong|b|em|i|code|a|span|u|s|mark|sub|sup)\b[^>]*>[^<]*(?:<(?!\/\1>)[^<]*)*<\/\1>/i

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
    const heading = lines[0].match(HEADING)
    if (heading) {
        const tag = heading[1].length <= 2 ? 'h2' : 'h3'
        const rest = lines.slice(1).join('\n')
        return `<${tag}>${inlineToHtml(heading[2])}</${tag}>` + (rest === '' ? '' : '\n' + paragraphToHtml(rest))
    }
    for (const [pattern, tag] of [[BULLET, 'ul'], [NUMBERED, 'ol']]) {
        if (lines.every((line) => pattern.test(line))) {
            const items = lines.map((line) => `<li>${inlineToHtml(line.match(pattern)[1].trim())}</li>`).join('')
            return `<${tag}>${items}</${tag}>`
        }
    }
    return `<p>${inlineToHtml(paragraph.trim()).replace(/\n/g, '<br>')}</p>`
}

/**
 * Turn one run of text into inline HTML.
 *
 * Text that already holds a closed inline HTML tag (for example
 * `<strong>…</strong>`) keeps its tags (the caller sanitizes); other text,
 * including a stray unclosed tag, is escaped. Then common inline Markdown becomes tags.
 *
 * @since 1.0.0
 *
 * @param {string} text Text.
 * @returns {string} Inline HTML.
 */
export function inlineToHtml(text) {
    const html = INLINE_HTML.test(text) ? text : escapeHtml(text)
    return html
        .replace(/`([^`\n]+)`/g, '<code>$1</code>')
        .replace(/\*\*(?=\S)([^*\n]*?\S)\*\*/g, '<strong>$1</strong>')
        .replace(/(^|[^\w])__(?=\S)([^_\n]*?\S)__(?=[^\w]|$)/g, '$1<strong>$2</strong>')
        .replace(/(^|[^*\w])\*(?=\S)([^*\n]*?\S)\*(?=[^*\w]|$)/g, '$1<em>$2</em>')
        .replace(/(^|[^\w])_(?=\S)([^_\n]*?\S)_(?=[^\w]|$)/g, '$1<em>$2</em>')
        .replace(/\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2">$1</a>')
}
