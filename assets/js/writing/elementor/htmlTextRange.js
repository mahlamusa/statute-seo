/**
 * Statute SEO - Replace a stretch of text inside an HTML string.
 *
 * An Elementor widget keeps its content as an HTML setting, while the author
 * selects rendered text in the preview or in the panel's editor. A selection
 * is described as its text and the number of non-whitespace characters
 * before it; whitespace is ignored on both sides because the rendered page
 * and the stored HTML space things differently (line breaks, `wpautop`).
 * {@see replaceTextRange} finds that text in the HTML and swaps it, keeping
 * the markup valid: a paragraph of output replacing words inside a paragraph
 * goes in without its own `<p>`, several paragraphs split the paragraph
 * around them (other blocks, such as a list item, get them as lines), and a
 * selection across blocks replaces those whole blocks.
 *
 * @since 1.0.0
 */
import { unwrapSingleParagraph } from '../classicEditorAdapter'

// A `>` inside a quoted attribute value does not end the tag.
const TAG = /<!--[\s\S]*?-->|<\/?([a-zA-Z][a-zA-Z0-9]*)\b(?:[^>"']|"[^"]*"|'[^']*')*>/g

const ENTITY = /&(#x[0-9a-f]+|#[0-9]+|[a-z][a-z0-9]*);/gi

const NAMED_ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' ' }

const BLOCK_NAMES = [
    'address', 'blockquote', 'dd', 'div', 'dl', 'dt', 'figcaption', 'figure', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
    'li', 'ol', 'p', 'pre', 'section', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'ul',
]

const BLOCK_TAGS = new Set(BLOCK_NAMES)

const BLOCK_ALTERNATION = BLOCK_NAMES.join('|')

// Blocks that hold only inline content, so they can be split around new blocks.
const SPLITTABLE = new Set(['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'])

const WHITESPACE = /[\s ]/

const HAS_BLOCK_TAG = new RegExp(`<\\/?(${BLOCK_ALTERNATION})\\b`, 'i')

const BLOCK_CLOSE = new RegExp(`<\\/(${BLOCK_ALTERNATION})>\\s*`, 'gi')

const BLOCK_OPEN = new RegExp(`<(${BLOCK_ALTERNATION})\\b[^>]*>\\s*`, 'gi')

/**
 * Number of non-whitespace characters in a text.
 *
 * @since 1.0.0
 *
 * @param {string} text Text.
 * @returns {number} Count, in UTF-16 code units like `String.length`.
 */
export function countVisible(text) {
    return String(text).replace(/[\s ]+/g, '').length
}

/**
 * Decode one HTML entity.
 *
 * @param {string} body The entity without `&` and `;`.
 * @returns {string} The character, or the entity unchanged when it is unknown.
 */
function decodeEntity(body) {
    if (body[0] === '#') {
        const code = body[1] === 'x' || body[1] === 'X' ? parseInt(body.slice(2), 16) : parseInt(body.slice(1), 10)
        return Number.isFinite(code) && code > 0 && code <= 0x10ffff ? String.fromCodePoint(code) : `&${body};`
    }
    return NAMED_ENTITIES[body.toLowerCase()] || `&${body};`
}

/**
 * The visible characters of an HTML string and the top-level blocks.
 *
 * @since 1.0.0
 *
 * @param {string} html HTML.
 * @returns {{chars: Array<{ch: string, start: number, end: number}>, blocks: Array<{name: string, start: number, openEnd: number, end: number}>}}
 *     Each non-whitespace character with the span of the HTML it came from, and each top-level block with the end of its opening tag.
 */
export function mapHtmlText(html) {
    const chars = []
    const blocks = []
    let depth = 0
    let open = null

    const pushText = (from, to) => {
        let index = from
        const text = html.slice(from, to)
        const add = (value, start, end) => {
            for (const unit of value.split('')) {
                if (!WHITESPACE.test(unit)) chars.push({ ch: unit, start, end })
            }
        }
        for (const match of text.matchAll(ENTITY)) {
            const at = from + match.index
            for (let i = index; i < at; i++) add(html[i], i, i + 1)
            add(decodeEntity(match[1]), at, at + match[0].length)
            index = at + match[0].length
        }
        for (let i = index; i < to; i++) add(html[i], i, i + 1)
    }

    let last = 0
    for (const match of html.matchAll(TAG)) {
        pushText(last, match.index)
        last = match.index + match[0].length
        const name = (match[1] || '').toLowerCase()
        if (!BLOCK_TAGS.has(name)) continue
        if (match[0][1] === '/') {
            depth = Math.max(0, depth - 1)
            if (depth === 0 && open) {
                blocks.push({ ...open, end: last })
                open = null
            }
        } else if (!match[0].endsWith('/>')) {
            if (depth === 0) open = { name, start: match.index, openEnd: last }
            depth++
        }
    }
    pushText(last, html.length)

    return { chars, blocks }
}

const VOID_TAGS = new Set(['area', 'br', 'col', 'embed', 'hr', 'img', 'input', 'source', 'track', 'wbr'])

/**
 * The inline tags a cut leaves unbalanced.
 *
 * A selection can start or end inside bold text or a link. The cut part
 * then holds a closing tag whose opening tag stays before it, or an opening
 * tag whose closing tag stays after it. Closing the first kind before the
 * new text and opening the second kind again after it keeps the rest of the
 * markup as it was.
 *
 * @since 1.0.0
 *
 * @param {string} fragment The HTML being cut out.
 * @returns {{closers: string, openers: string}} Closing tags to put before the new text and opening tags to put after it.
 */
export function danglingTags(fragment) {
    const closers = []
    const open = []
    for (const match of String(fragment).matchAll(TAG)) {
        const name = (match[1] || '').toLowerCase()
        if (!name || VOID_TAGS.has(name) || match[0].endsWith('/>')) continue
        if (match[0][1] === '/') {
            const at = open.map((tag) => tag.name).lastIndexOf(name)
            if (at === -1) closers.push(match[0])
            else open.splice(at)
        } else {
            open.push({ name, tag: match[0] })
        }
    }
    return { closers: closers.join(''), openers: open.map((tag) => tag.tag).join('') }
}

/**
 * Index of the occurrence of a key closest to where it is expected.
 *
 * @param {string} haystack Text to search.
 * @param {string} key      Text to find.
 * @param {number} expected Index where the key should start.
 * @returns {number} Index, or -1 when the key is not there.
 */
function closestIndex(haystack, key, expected) {
    if (haystack.startsWith(key, expected)) return expected
    const after = haystack.indexOf(key, expected)
    const before = haystack.lastIndexOf(key, Math.max(0, expected))
    if (after === -1) return before
    if (before === -1) return after
    return after - expected <= expected - before ? after : before
}

/**
 * Replace a selected stretch of text in an HTML string.
 *
 * @since 1.0.0
 *
 * @param {string} html        The stored HTML.
 * @param {Object} selection
 * @param {string} selection.text   The selected text, as the browser gives it.
 * @param {number} selection.offset Non-whitespace characters before the selection.
 * @param {string} replacement HTML to put in its place.
 * @param {function(string): string} clean Sanitizes the fragment that goes in, after it was reshaped
 *     (unwrapped or turned into lines), since reshaping sanitized HTML with patterns can change its meaning.
 * @returns {string} The new HTML.
 * @throws {Error} When the selected text is not in the HTML.
 */
export function replaceTextRange(html, { text, offset }, replacement, clean) {
    const source = String(html)
    const key = String(text).replace(/[\s ]+/g, '')
    const { chars, blocks } = mapHtmlText(source)
    const index = key === '' ? -1 : closestIndex(chars.map((c) => c.ch).join(''), key, Math.max(0, Number(offset) || 0))
    if (index === -1) throw new Error('The selected text is not in the widget any more.')

    let start = chars[index].start
    let end = chars[index + key.length - 1].end
    const inside = (at) => blocks.find((block) => at >= block.openEnd && at < block.end) || null
    const first = inside(start)
    const last = inside(end - 1)

    // Across blocks: the blocks the selection touches are replaced whole.
    if (HAS_BLOCK_TAG.test(source.slice(start, end))) {
        if (first) start = first.start
        if (last) end = last.end
        return source.slice(0, start) + clean(replacement) + source.slice(end)
    }

    const { closers, openers } = danglingTags(source.slice(start, end))
    const inline = unwrapSingleParagraph(replacement)
    if (!first || !HAS_BLOCK_TAG.test(inline)) {
        return source.slice(0, start) + closers + clean(inline) + openers + source.slice(end)
    }

    // New blocks inside a paragraph or heading: close it before them and open it again after.
    if (SPLITTABLE.has(first.name)) {
        const openTag = source.slice(first.start, first.openEnd)
        const closeTag = `</${first.name}>`
        const before = source.slice(first.openEnd, start)
        const after = source.slice(end, first.end - closeTag.length)
        return source.slice(0, first.start)
            + (countVisible(before.replace(/<[^>]*>/g, '')) > 0 ? openTag + before + closers + closeTag : '')
            + clean(replacement)
            + (countVisible(after.replace(/<[^>]*>/g, '')) > 0 ? openTag + openers + after + closeTag : '')
            + source.slice(first.end)
    }

    // Inside a list item, a quote or a table cell the blocks become lines.
    return source.slice(0, start) + closers + clean(blocksToLines(inline)) + openers + source.slice(end)
}

/**
 * Turn block HTML into inline HTML, one line per block.
 *
 * @since 1.0.0
 *
 * @param {string} html HTML.
 * @returns {string} The HTML with block tags removed and a `<br>` between blocks.
 */
export function blocksToLines(html) {
    return String(html)
        .replace(BLOCK_CLOSE, '<br>')
        .replace(BLOCK_OPEN, '')
        .replace(/(<br>)+$/, '')
}
