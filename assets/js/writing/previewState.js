/**
 * Statute SEO - Streaming preview helpers.
 *
 * The preview popover announces streamed text to screen readers one sentence
 * at a time (`aria-live="polite"`), not one token at a time, which would be
 * unusable. {@see createSentenceAnnouncer} tells the popover which sentences
 * have just been completed. {@see applyPreviewAction} is what the Replace and
 * Insert below buttons do: turn the output into HTML, sanitize it and hand it
 * to the editor adapter.
 *
 * @since 1.0.0
 */
import { outputToHtml } from './outputHtml'
import { sanitizeHtml } from './sanitizeHtml'

// A sentence ends at a full stop, ! or ? followed by whitespace, at the CJK full stop, ! or ? (no space follows them), or at a blank line.
const SENTENCE_END = /(?:[.!?]+["'”’)\]]*\s+)|(?:[。！？]+["'”’)\]]*\s*)|\n{2,}/gu

/**
 * Index just past the last completed sentence of a text.
 *
 * @param {string} text Text so far.
 * @returns {number} Index.
 */
function completedLength(text) {
    let end = 0
    for (const match of text.matchAll(SENTENCE_END)) end = match.index + match[0].length
    return end
}

/**
 * Cut a text of completed sentences into sentences.
 *
 * @param {string} segment Text that ends at a sentence end.
 * @returns {string[]} Sentences, trimmed.
 */
function splitSentences(segment) {
    const sentences = []
    let start = 0
    for (const match of segment.matchAll(SENTENCE_END)) {
        const end = match.index + match[0].length
        sentences.push(segment.slice(start, end).trim())
        start = end
    }
    return sentences.filter(Boolean)
}

/**
 * Create an announcer.
 *
 * @since 1.0.0
 *
 * @returns {{next: function(string): string[], rest: function(string): string}} `next(text)` returns the sentences completed since the last call; `rest(text)` returns the unfinished sentence left at the end of the stream.
 */
export function createSentenceAnnouncer() {
    let announced = 0

    return {
        next(text) {
            const end = completedLength(text)
            if (end <= announced) return []
            const sentences = splitSentences(text.slice(announced, end))
            announced = end
            return sentences
        },
        rest(text) {
            const rest = text.slice(announced).trim()
            announced = text.length
            return rest
        },
    }
}

/**
 * Do what a preview button asks.
 *
 * @since 1.0.0
 *
 * @param {string}   action  `replace` or `insert`.
 * @param {Object}   options
 * @param {Object}   options.adapter  An editor adapter.
 * @param {string}   options.text     The output.
 * @param {function} [options.sanitize] HTML sanitizer, replaceable for tests.
 * @returns {boolean} True when the editor changed; false when there was nothing to put in.
 * @throws {Error} When the HTML cannot be sanitized or the adapter fails.
 */
export function applyPreviewAction(action, { adapter, text, sanitize = sanitizeHtml }) {
    const html = outputToHtml(text)
    if (!adapter || html === '') return false

    const safe = sanitize(html)
    if (action === 'replace') adapter.replaceSelection(safe)
    else adapter.insertBelow(safe)
    return true
}
