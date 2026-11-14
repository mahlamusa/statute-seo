/**
 * Statute SEO - What a chat turn sends to Statute Cloud, and what a reply may be used for.
 *
 * The chat action's input is `{ message, title, content, current_section,
 * focus_keyword, failing_checks, site_name, site_tagline, messages }`, with
 * the limits in {@see CHAT_LIMITS}. Statute Cloud trims the post itself, so
 * the whole post is sent, but the plugin's ticket route refuses an input
 * larger than 200,000 bytes of JSON: when a turn would be larger,
 * the post content is cut first, then the current section, then the oldest
 * messages.
 *
 * @since 1.0.0
 */
import { htmlToText } from './editorAdapter'
import { outputToHtml } from './outputHtml'
import { sanitizeHtml } from './sanitizeHtml'

/**
 * Statute Cloud's limits for the chat input, in characters unless named otherwise.
 *
 * @since 1.0.0
 */
export const CHAT_LIMITS = {
    message: 4000,
    title: 300,
    content: 200000,
    currentSection: 100000,
    focusKeyword: 200,
    failingChecks: 30,
    failingCheck: 200,
    siteName: 200,
    siteTagline: 300,
    messages: 20,
    messageContent: 10000,
}

/**
 * Largest input the plugin's ticket route accepts, in bytes of JSON, less room for the request around it.
 *
 * @since 1.0.0
 */
export const INPUT_BUDGET_BYTES = 195000

/**
 * Words a chat reply may run to; Statute Cloud's chat default.
 *
 * @since 1.0.0
 */
export const CHAT_MAX_WORDS = 600

// A simple check of what the user asked for, so a reply to "Suggest headings I'm missing" never offers to become the SEO title.
const TITLE_INTENT = /\b(?:seo\s+)?(?:title|headline)s?\b/i
const DESCRIPTION_INTENT = /\b(?:meta\s*)?descriptions?\b|\bsnippets?\b/i

/**
 * Cut a string to a number of characters.
 *
 * @since 1.0.0
 *
 * @param {*}      value Value.
 * @param {number} max   Most characters.
 * @returns {string} Trimmed text, at most `max` characters (whole code points).
 */
export function clip(value, max) {
    const text = typeof value === 'string' ? value.trim() : ''
    const chars = Array.from(text)
    return chars.length > max ? chars.slice(0, max).join('') : text
}

/**
 * The failing SEO checks of the post, as Statute Cloud takes them.
 *
 * @since 1.0.0
 *
 * @param {Array<{status: string, label?: string, message?: string}>} items The drawer's checklist items that did not pass.
 * @returns {string[]} Up to 30 distinct labels of the checks that failed or warn.
 */
export function failingChecks(items) {
    const labels = []
    for (const item of Array.isArray(items) ? items : []) {
        if (!item || (item.status !== 'fail' && item.status !== 'warning')) continue
        const label = clip(item.label || item.message || '', CHAT_LIMITS.failingCheck)
        if (label !== '' && !labels.includes(label)) labels.push(label)
        if (labels.length === CHAT_LIMITS.failingChecks) break
    }
    return labels
}

/**
 * Earlier messages of the conversation, as Statute Cloud takes them.
 *
 * @since 1.0.0
 *
 * @param {Array<{role: string, content: string}>} messages Messages, oldest first.
 * @returns {Array<{role: string, content: string}>} The last 20, each only `role` and `content`, cut to 10,000 characters.
 */
export function historyForCloud(messages) {
    return (Array.isArray(messages) ? messages : [])
        .filter((message) => message && (message.role === 'user' || message.role === 'assistant'))
        .map((message) => ({ role: message.role, content: clip(message.content, CHAT_LIMITS.messageContent) }))
        .filter((message) => message.content !== '')
        .slice(-CHAT_LIMITS.messages)
}

/**
 * Size of a value as JSON, in bytes, counted the way the ticket route counts.
 *
 * PHP's `wp_json_encode()` escapes every character outside ASCII as `\uXXXX`
 * (six bytes per UTF-16 unit) and every `/` as `\/`, so a post in Cyrillic
 * or Japanese is three to six times larger there than in UTF-8.
 *
 * @since 1.0.0
 *
 * @param {*} value Value.
 * @returns {number} Bytes.
 */
export function jsonBytes(value) {
    const json = JSON.stringify(value)
    let size = json.length
    for (let i = 0; i < json.length; i++) {
        const code = json.charCodeAt(i)
        if (code > 0x7f) size += 5
        else if (code === 0x2f) size += 1
    }
    return size
}

/**
 * Build the input of a chat turn.
 *
 * Empty optional fields are left out.
 *
 * @since 1.0.0
 *
 * @param {Object}   context
 * @param {string}   context.message        What the user asked.
 * @param {string}   [context.title]        Post title.
 * @param {string}   [context.content]      Post content as plain text.
 * @param {string}   [context.currentSection] The selected text or the text around the cursor.
 * @param {string}   [context.focusKeyword] Focus keyword.
 * @param {string[]} [context.failingChecks] Failing SEO checks, from {@see failingChecks}.
 * @param {string}   [context.siteName]     Site name.
 * @param {string}   [context.siteTagline]  Site tagline.
 * @param {Array}    [context.history]      Earlier messages, oldest first.
 * @param {number}   [budget]               Largest input, in bytes of JSON.
 * @returns {Object} The chat input.
 */
export function buildChatInput(context, budget = INPUT_BUDGET_BYTES) {
    const input = { message: clip(context.message, CHAT_LIMITS.message) }
    const optional = {
        title: clip(context.title, CHAT_LIMITS.title),
        content: clip(context.content, CHAT_LIMITS.content),
        current_section: clip(context.currentSection, CHAT_LIMITS.currentSection),
        focus_keyword: clip(context.focusKeyword, CHAT_LIMITS.focusKeyword),
        site_name: clip(context.siteName, CHAT_LIMITS.siteName),
        site_tagline: clip(context.siteTagline, CHAT_LIMITS.siteTagline),
    }
    for (const [key, value] of Object.entries(optional)) {
        if (value !== '') input[key] = value
    }
    const checks = (Array.isArray(context.failingChecks) ? context.failingChecks : [])
        .map((check) => clip(check, CHAT_LIMITS.failingCheck))
        .filter(Boolean)
        .slice(0, CHAT_LIMITS.failingChecks)
    if (checks.length > 0) input.failing_checks = checks
    const history = historyForCloud(context.history)
    if (history.length > 0) input.messages = history

    // Over the budget: cut the post, then the current section, then drop the oldest messages.
    for (const key of ['content', 'current_section']) {
        let over = jsonBytes(input) - budget
        while (over > 0 && input[key]) {
            const chars = Array.from(input[key])
            const fieldBytes = jsonBytes(input[key])
            // Keep the share of characters that fits, one fewer so every pass makes progress.
            const keep = Math.max(0, Math.floor((chars.length * (fieldBytes - over)) / fieldBytes) - 1)
            if (keep === 0) delete input[key]
            else input[key] = chars.slice(0, keep).join('')
            over = jsonBytes(input) - budget
        }
    }
    while (input.messages && jsonBytes(input) > budget) {
        input.messages.shift()
        if (input.messages.length === 0) delete input.messages
    }

    return input
}

/**
 * Which fields a reply may fill.
 *
 * Use as SEO title and Use as meta description show only when Statute Cloud
 * said the reply fits the field and the user asked for that kind of text.
 *
 * @since 1.0.0
 *
 * @param {{fitsSeoTitle: boolean, fitsMetaDescription: boolean}|null} reply Flags from the done event, or null.
 * @param {string} message The user's message the reply answers.
 * @returns {{seoTitle: boolean, metaDescription: boolean}} Fields the reply may fill.
 */
export function replyTargets(reply, message) {
    const text = String(message || '')
    return {
        seoTitle: Boolean(reply && reply.fitsSeoTitle) && TITLE_INTENT.test(text),
        metaDescription: Boolean(reply && reply.fitsMetaDescription) && DESCRIPTION_INTENT.test(text),
    }
}

/**
 * A reply as a single line for an SEO field.
 *
 * @since 1.0.0
 *
 * @param {string} reply Reply text.
 * @returns {string} Plain text on one line, without the quotes a model may wrap it in.
 */
export function replyAsField(reply) {
    return htmlToText(String(reply || ''))
        .replace(/\s+/g, ' ')
        .trim()
        .replace(/^["“'‘]+|["”'’]+$/g, '')
        .trim()
}

/**
 * The safe HTML to show for a chat reply.
 *
 * Replies come back as HTML or as plain text with line breaks and list
 * markers; both are turned into HTML and then cleaned with the same allow
 * list the editors use, so nothing the reply contains can run.
 *
 * @since 1.0.0
 *
 * @param {string}   reply    Reply text.
 * @param {Function} sanitize Sanitizer, replaceable in tests.
 * @returns {string} Sanitized HTML, or an empty string when there is no reply.
 */
export function replyHtml(reply, sanitize = sanitizeHtml) {
    const html = outputToHtml(reply)
    return html === '' ? '' : sanitize(html)
}
