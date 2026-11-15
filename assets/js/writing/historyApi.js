/**
 * Statute SEO - Content AI history: REST client and display helpers.
 *
 * Reads `statute-seo/v1/write/history` for the AI page History tab and the
 * drawer's post history. A user gets their own runs; an administrator gets
 * everyone's and can filter by user.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { cloudRequest } from '@/js/cloud/cloudContext'

/**
 * The filters the list route accepts.
 *
 * @since 1.0.0
 *
 * @type {string[]}
 */
export const FILTER_KEYS = ['user_id', 'post_id', 'kind', 'tool', 'from', 'to', 'search']

/**
 * The query for a page of runs: the page and every filter that is set.
 *
 * @since 1.0.0
 *
 * @param {Object} filters Filter values by key; empty strings, zero and null are left out.
 * @param {number} page    Page number, from 1.
 * @returns {Object} Query parameters.
 */
export function historyQuery(filters, page = 1) {
    const query = { page: Math.max(1, Number(page) || 1) }
    for (const key of FILTER_KEYS) {
        const value = filters ? filters[key] : undefined
        if (value === undefined || value === null || value === '' || value === 0) continue
        query[key] = typeof value === 'string' ? value.trim() : value
        if (query[key] === '') delete query[key]
    }
    return query
}

/**
 * A page of runs, newest first.
 *
 * @since 1.0.0
 *
 * @param {Object} filters Filters (see {@see FILTER_KEYS}).
 * @param {number} page    Page number, from 1.
 * @returns {Promise<{items: Object[], total: number, page: number, per_page: number, pages: number}>} The page.
 */
export function listHistory(filters, page = 1) {
    return cloudRequest('write/history', { query: historyQuery(filters, page) })
}

/**
 * One run with its full output, input and sources.
 *
 * @since 1.0.0
 *
 * @param {number} id Run ID.
 * @returns {Promise<Object>} The run.
 */
export function getRun(id) {
    return cloudRequest(`write/history/${encodeURIComponent(id)}`)
}

/**
 * The filter options: `{ can_view_all, kinds, tools, users }`.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{can_view_all: boolean, kinds: string[], tools: string[], users: Array<{id: number, name: string}>}>} Options.
 */
export function historyFilters() {
    return cloudRequest('write/history/filters')
}

/**
 * The name of a kind of run.
 *
 * @since 1.0.0
 *
 * @param {string} kind Kind from the history.
 * @returns {string} Translated name.
 */
export function kindLabel(kind) {
    const labels = {
        command: __( 'Inline command', 'statute-seo' ),
        tool: __( 'Writing tool', 'statute-seo' ),
        custom: __( 'Custom template', 'statute-seo' ),
        article: __( 'Article', 'statute-seo' ),
        chat: __( 'Chat', 'statute-seo' ),
        image: __( 'Image', 'statute-seo' ),
        voice: __( 'Voice profile', 'statute-seo' ),
    }
    return labels[kind] || String(kind || '')
}

/**
 * The name of a status.
 *
 * @since 1.0.0
 *
 * @param {string} status `done`, `stopped` or `failed`.
 * @returns {string} Translated name.
 */
export function statusLabel(status) {
    const labels = {
        done: __( 'Done', 'statute-seo' ),
        stopped: __( 'Stopped', 'statute-seo' ),
        failed: __( 'Failed', 'statute-seo' ),
    }
    return labels[status] || String(status || '')
}

/**
 * Words of tool slugs written in capitals or with inner capitals.
 *
 * @since 1.0.0
 */
const SPECIAL_WORDS = {
    ai: 'AI',
    aida: 'AIDA',
    bab: 'BAB',
    cta: 'CTA',
    fab: 'FAB',
    faq: 'FAQ',
    linkedin: 'LinkedIn',
    pas: 'PAS',
    seo: 'SEO',
    url: 'URL',
    youtube: 'YouTube',
}

/**
 * The name of a tool: an article wizard step by its name, other slugs as
 * words, so `product_description` becomes `Product description` and
 * `faq_answers` becomes `FAQ answers`.
 *
 * @since 1.0.0
 *
 * @param {string} tool Tool slug.
 * @returns {string} Readable name, or an empty string.
 */
export function toolLabel(tool) {
    const steps = {
        'article-research': __( 'Article research', 'statute-seo' ),
        'article-titles': __( 'Article titles', 'statute-seo' ),
        'article-outline': __( 'Article outline', 'statute-seo' ),
        'article-section': __( 'Article section', 'statute-seo' ),
        'article-seo': __( 'Article SEO', 'statute-seo' ),
        'article-faq': __( 'Article FAQ', 'statute-seo' ),
    }
    const own = (map, key) => Object.prototype.hasOwnProperty.call(map, key)
    if (own(steps, tool)) return steps[tool]
    const words = String(tool || '').split(/[_-]+/).filter(Boolean).map((word) => (own(SPECIAL_WORDS, word) ? SPECIAL_WORDS[word] : word)).join(' ')
    return words === '' ? '' : words.charAt(0).toUpperCase() + words.slice(1)
}

/**
 * The plain text of a run's HTML output, for the clipboard.
 *
 * Block ends become line breaks so paragraphs and list items stay apart.
 *
 * @since 1.0.0
 *
 * @param {string} html Output HTML.
 * @returns {string} Text.
 */
export function outputText(html) {
    const marked = String(html || '')
        .replace(/<br\s*\/?>/gi, '\n')
        .replace(/<\/(p|h[1-6]|li|blockquote|pre|tr|div)>/gi, '\n\n')
    const text = typeof DOMParser === 'undefined'
        ? marked.replace(/<[^>]*>/g, '')
        : new DOMParser().parseFromString(marked, 'text/html').body.textContent || ''
    return text.replace(/\n{3,}/g, '\n\n').trim()
}

export default { listHistory, getRun, historyFilters }
