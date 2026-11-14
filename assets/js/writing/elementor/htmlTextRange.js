/**
 * Statute SEO - Replace a stretch of text inside an HTML string.
 *
 * An Elementor widget keeps its content as an HTML setting, while the author
 * selects rendered text in the preview or in the panel's editor. A selection
 * is described as its text and the number of non-whitespace characters
 * before it; whitespace is ignored on both sides because the rendered page
 * and the stored HTML space things differently (line breaks, `wpautop`).
 * {@see replaceTextRange} finds that text in the HTML and swaps it, keeping
 * the markup valid and the text around the selection:
 *
 * - inside one paragraph, a paragraph of output goes in without its `<p>`,
 *   and several paragraphs split the paragraph around them;
 * - inside a list item, a quote or a table cell, several paragraphs become lines;
 * - across blocks, the selected part of those blocks is replaced and the
 *   rest of the first and the last block is kept; across list items, the
 *   output becomes one list item. A selection across table cells is refused.
 *
 * Inline tags (bold, links) that start or end inside the selection are
 * closed before the new text and opened again after it.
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

// Blocks whose children must be list items.
const LISTS = new Set(['ul', 'ol'])

// Blocks whose children must be table parts or definition terms: a selection across them is refused.
const STRICT_PARENTS = new Set(['dl', 'table', 'tbody', 'tfoot', 'thead', 'tr'])

// Content without text that a kept part of a block must not lose.
const MEDIA = /<(audio|embed|hr|iframe|img|input|object|picture|svg|video)\b/i

const VOID_TAGS = new Set(['area', 'br', 'col', 'embed', 'hr', 'img', 'input', 'source', 'track', 'wbr'])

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
 * Named entities beyond the common few are decoded by the browser when
 * there is one, so `&hellip;` matches the `…` the author selected.
 *
 * @since 1.0.0
 *
 * @param {string} body The entity without `&` and `;`.
 * @returns {string} The character, or the entity unchanged when it is unknown.
 */
function decodeEntity(body) {
    if (body[0] === '#') {
        const code = body[1] === 'x' || body[1] === 'X' ? parseInt(body.slice(2), 16) : parseInt(body.slice(1), 10)
        return Number.isFinite(code) && code > 0 && code <= 0x10ffff ? String.fromCodePoint(code) : `&${body};`
    }
    const known = NAMED_ENTITIES[body.toLowerCase()]
    if (known) return known
    if (typeof document !== 'undefined' && typeof document.createElement === 'function') {
        const area = document.createElement('textarea')
        area.innerHTML = `&${body};`
        return area.value
    }
    return `&${body};`
}

/**
 * The visible characters of an HTML string and its blocks.
 *
 * @since 1.0.0
 *
 * @param {string} html HTML.
 * @returns {{chars: Array<{ch: string, start: number, end: number}>, blocks: Array<{name: string, start: number, openEnd: number, closeStart: number, end: number, parent: Object|null}>}}
 *     Each non-whitespace character with the span of the HTML it came from,
 *     and each block with the span of its opening tag, its content and its parent block.
 */
export function mapHtmlText(html) {
    const chars = []
    const blocks = []
    const stack = []

    const pushText = (from, to) => {
        let index = from
        const add = (value, start, end) => {
            for (const unit of value.split('')) {
                if (!WHITESPACE.test(unit)) chars.push({ ch: unit, start, end })
            }
        }
        for (const match of html.slice(from, to).matchAll(ENTITY)) {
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
            const at = stack.map((block) => block.name).lastIndexOf(name)
            if (at === -1) continue
            // Blocks left open inside it end where it ends.
            for (const block of stack.splice(at)) {
                block.closeStart = match.index
                block.end = last
            }
        } else if (!match[0].endsWith('/>')) {
            const block = { name, start: match.index, openEnd: last, closeStart: html.length, end: html.length, parent: stack[stack.length - 1] || null }
            blocks.push(block)
            stack.push(block)
        }
    }
    pushText(last, html.length)

    return { chars, blocks }
}

/**
 * The tags a cut leaves unbalanced.
 *
 * A selection can start or end inside bold text, a link or a block. The cut
 * part then holds a closing tag whose opening tag stays before it, or an
 * opening tag whose closing tag stays after it.
 *
 * @since 1.0.0
 *
 * @param {string} fragment The HTML being cut out.
 * @returns {{closers: string, openers: string, open: string[]}} The closing tags whose opening tag is before the
 *     fragment, the opening tags whose closing tag is after it, and the names of those still open at its end.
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
    return { closers: closers.join(''), openers: open.map((tag) => tag.tag).join(''), open: open.map((tag) => tag.name) }
}

/**
 * Whether a part of a block holds anything worth keeping: text or media.
 *
 * @since 1.0.0
 *
 * @param {string} html Part of a block.
 * @returns {boolean} True when it has text, an image or another embed.
 */
function hasContent(html) {
    return countVisible(String(html).replace(/<[^>]*>/g, '')) > 0 || MEDIA.test(html)
}

/**
 * Closing tags for open tags, innermost first.
 *
 * @since 1.0.0
 *
 * @param {string[]} names Names of the open tags, outermost first.
 * @returns {string} Closing tags.
 */
function closeTags(names) {
    return [...names].reverse().map((name) => `</${name}>`).join('')
}

/**
 * Index of the occurrence of a key closest to where it is expected.
 *
 * @since 1.0.0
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
 * The innermost block holding a position.
 *
 * @since 1.0.0
 *
 * @param {Object[]} blocks Blocks from {@see mapHtmlText}.
 * @param {number}   at     Position in the HTML.
 * @returns {Object|null} Block, or null for text outside every block.
 */
function blockAt(blocks, at) {
    let found = null
    for (const block of blocks) {
        if (at >= block.openEnd && at < block.closeStart) found = block
    }
    return found
}

/**
 * The chain of blocks from the outermost down to a block.
 *
 * @since 1.0.0
 *
 * @param {Object|null} block Block.
 * @returns {Object[]} Ancestors and the block, outermost first.
 */
function lineage(block) {
    const chain = []
    for (let current = block; current; current = current.parent) chain.unshift(current)
    return chain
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
 * @throws {Error} When the selected text is not in the HTML, or crosses table cells.
 */
export function replaceTextRange(html, { text, offset }, replacement, clean) {
    const source = String(html)
    const key = String(text).replace(/[\s ]+/g, '')
    const { chars, blocks } = mapHtmlText(source)
    const index = key === '' ? -1 : closestIndex(chars.map((c) => c.ch).join(''), key, Math.max(0, Number(offset) || 0))
    if (index === -1) throw new Error('The selected text is not in the widget any more.')

    const start = chars[index].start
    const end = chars[index + key.length - 1].end
    const first = blockAt(blocks, start)
    const last = blockAt(blocks, end - 1)
    const inline = unwrapSingleParagraph(replacement)
    const crosses = first !== last || HAS_BLOCK_TAG.test(source.slice(start, end))

    // Inside one block: splice, closing and reopening the inline tags the cut leaves open.
    if (!crosses && (!first || !HAS_BLOCK_TAG.test(inline) || !SPLITTABLE.has(first.name))) {
        const { closers, openers } = danglingTags(source.slice(start, end))
        const piece = first && HAS_BLOCK_TAG.test(inline) ? blocksToLines(inline) : inline
        return source.slice(0, start) + closers + clean(piece) + openers + source.slice(end)
    }

    // New blocks inside a paragraph, or a selection across blocks: cut from the
    // start of the outer block holding the start to the end of the one holding
    // the end, both children of the closest block holding both, and put back
    // the parts of them outside the selection.
    let head = first
    let tail = first
    let parent = first ? first.parent : null
    if (crosses) {
        const startChain = lineage(first)
        const endChain = lineage(last)
        let depth = 0
        while (depth < startChain.length && startChain[depth] === endChain[depth]) depth++
        parent = depth > 0 ? startChain[depth - 1] : null
        head = startChain[depth] || null
        tail = endChain[depth] || null
    }

    if (parent && STRICT_PARENTS.has(parent.name)) throw new Error('Select text inside one table cell.')

    const cutStart = head ? head.start : start
    const cutEnd = tail ? tail.end : end

    let before = ''
    if (head && hasContent(source.slice(head.openEnd, start))) {
        before = source.slice(head.start, start) + closeTags(danglingTags(source.slice(head.start, start)).open)
    } else if (!head) {
        before = danglingTags(source.slice(start, cutEnd)).closers
    }

    let after = ''
    if (tail && hasContent(source.slice(end, tail.closeStart))) {
        after = danglingTags(source.slice(tail.start, end)).openers + source.slice(end, tail.end)
    } else if (!tail) {
        after = danglingTags(source.slice(cutStart, end)).openers
    }

    const middle = parent && LISTS.has(parent.name)
        ? `<li>${clean(blocksToLines(inline))}</li>`
        // Text without blocks between blocks gets a paragraph of its own.
        : clean(HAS_BLOCK_TAG.test(replacement) ? replacement : `<p>${replacement}</p>`)

    return source.slice(0, cutStart) + before + middle + after + source.slice(cutEnd)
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
