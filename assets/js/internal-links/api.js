/**
 * Statute SEO - REST calls and helpers for internal link suggestions.
 *
 * Used by the internal link suggestions panel in the editor drawer Links tab
 * and by the internal link suggestions tool on the AI page. Requests reject
 * with the error `cloudRequest()` throws, so `handleCloudError()` can open
 * the Connect or credits dialog.
 *
 * @since 1.0.0
 */
import { cloudRequest } from '@/js/cloud/cloudContext'

const BASE = 'ai/internal-links'

/**
 * Ask for suggestions; returns cached ones or the hash of the queued job.
 *
 * @since 1.0.0
 *
 * @param {number}  postId Post ID.
 * @param {boolean} force  Ask again even when suggestions for this content are cached.
 * @returns {Promise<{status: string, hash: string, suggestions: Object[]}>} Status.
 */
export function requestSuggestions(postId, force = false) {
    return cloudRequest(BASE, { method: 'POST', body: JSON.stringify({ post_id: postId, force }) })
}

/**
 * Status of a queued job, or the latest stored suggestions when no hash is given.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @param {string} hash   Hash of the queued job; empty for the latest suggestions.
 * @returns {Promise<{status: string, hash: string, suggestions: Object[], inserted: Object[], message?: string}>} Status, with the inserted links that can still be undone.
 */
export function fetchSuggestions(postId, hash = '') {
    const query = new URLSearchParams({ post_id: String(postId) })
    if (hash) query.set('hash', hash)
    return cloudRequest(BASE, { query })
}

/**
 * Add one approved suggestion to the post.
 *
 * @since 1.0.0
 *
 * @param {number} postId       Post ID.
 * @param {number} targetPostId Target of the suggestion.
 * @returns {Promise<{inserted: boolean, url: string, anchor_text: string}>} Inserted link.
 */
export function insertSuggestion(postId, targetPostId) {
    return cloudRequest(`${BASE}/insert`, { method: 'POST', body: JSON.stringify({ post_id: postId, target_post_id: targetPostId }) })
}

/**
 * Remove one inserted link from the post again, keeping its anchor text.
 *
 * @since 1.0.0
 *
 * @param {number} postId       Post ID.
 * @param {number} targetPostId Target of the inserted link.
 * @returns {Promise<{undone: boolean}>} Result.
 */
export function undoInsertedLink(postId, targetPostId) {
    return cloudRequest(`${BASE}/undo`, { method: 'POST', body: JSON.stringify({ post_id: postId, target_post_id: targetPostId }) })
}

/**
 * Drop one suggestion without changing the post.
 *
 * @since 1.0.0
 *
 * @param {number} postId       Post ID.
 * @param {number} targetPostId Target of the suggestion.
 * @returns {Promise<{dismissed: boolean}>} Result.
 */
export function dismissSuggestion(postId, targetPostId) {
    return cloudRequest(`${BASE}/dismiss`, { method: 'POST', body: JSON.stringify({ post_id: postId, target_post_id: targetPostId }) })
}

/**
 * Whether an error means Statute Cloud does not offer internal link suggestions yet.
 *
 * @since 1.0.0
 *
 * @param {*} error Error thrown by a request.
 * @returns {boolean} True for the `not_available` error.
 */
export function isNotAvailable(error) {
    return Boolean(error && error.payload && error.payload.code === 'not_available')
}

/**
 * Confidence as a whole percentage.
 *
 * @since 1.0.0
 *
 * @param {*} confidence Confidence between 0 and 1.
 * @returns {number|null} 0-100, or null when unknown.
 */
export function confidencePercent(confidence) {
    if (typeof confidence !== 'number' || Number.isNaN(confidence)) return null
    return Math.round(Math.max(0, Math.min(1, confidence)) * 100)
}

/**
 * List without the suggestion that points at a target.
 *
 * @since 1.0.0
 *
 * @param {Object[]} suggestions  Suggestions.
 * @param {number}   targetPostId Target to drop.
 * @returns {Object[]} Remaining suggestions.
 */
export function withoutTarget(suggestions, targetPostId) {
    return (suggestions || []).filter((suggestion) => suggestion.target_post_id !== targetPostId)
}

/**
 * Named HTML entities that WordPress puts in rendered titles and trimmed excerpts.
 *
 * @since 1.0.0
 *
 * @type {Object<string, string>}
 */
const NAMED_ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: '\u00a0', hellip: '\u2026' }

/**
 * Plain text of a rendered WordPress title, such as a `wp/v2/search` result.
 *
 * Decodes numeric entities (for example the curly quotes and dashes that
 * WordPress adds to titles) and the common named ones in a single pass, so
 * the title reads correctly when shown as text.
 *
 * @since 1.0.0
 *
 * @param {*} text Title with HTML entities.
 * @returns {string} Decoded title.
 */
export function decodeEntities(text) {
    return String(text ?? '').replace(/&(#x[0-9a-f]+|#\d+|[a-z]+);/gi, (match, code) => {
        if (code[0] !== '#') return NAMED_ENTITIES[code.toLowerCase()] ?? match
        const point = code[1] === 'x' || code[1] === 'X' ? parseInt(code.slice(2), 16) : parseInt(code.slice(1), 10)
        return point > 0 && point <= 0x10ffff ? String.fromCodePoint(point) : match
    })
}
