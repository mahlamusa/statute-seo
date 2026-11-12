/**
 * Statute SEO - Bulk SEO titles and descriptions: REST calls and helpers.
 *
 * Shared by the Posts list bulk action dialog and the AI page tool. The
 * requests go through `cloudRequest()`, so a cloud error carries the mapped
 * body (`payload`) that `handleCloudError()` turns into the Connect or
 * credits dialog.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { actionCost, cloudRequest } from '@/js/cloud/cloudContext'

/**
 * Pricing key of title and description suggestions, charged per post.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const GENERATE_META_ACTION = 'generate_meta'

/**
 * Field keys, in display order (BulkMetaFields::keys()).
 *
 * @since 1.0.0
 *
 * @type {string[]}
 */
export const BULK_META_FIELDS = Object.freeze(['title', 'description'])

/**
 * Field keys with their labels, in display order.
 *
 * @since 1.0.0
 *
 * @returns {Array<{key: string, label: string}>}
 */
export function bulkMetaFieldOptions() {
    return [
        { key: 'title', label: __( 'SEO title', 'statute-seo' ) },
        { key: 'description', label: __( 'Meta description', 'statute-seo' ) },
    ]
}

/**
 * Selection modes (BulkMetaFields::modes()).
 *
 * @since 1.0.0
 *
 * @type {{EMPTY: string, FAILING: string}}
 */
export const BULK_META_MODES = Object.freeze({ EMPTY: 'empty', FAILING: 'failing' })

/**
 * Window event the drawer app answers by opening the review dialog.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const REVIEW_EVENT = 'statute-seo:bulk-meta-review'

/**
 * Window event that tells the Posts list progress banner a batch started.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const STARTED_EVENT = 'statute-seo:bulk-started'

/**
 * Credits a run costs: one per-post price for each post sent.
 *
 * @since 1.0.0
 *
 * @param {Object} context   Cloud context.
 * @param {number} postCount Posts the run sends.
 * @returns {number|null} Credits, or null when the cloud does not report the price.
 */
export function bulkMetaCost(context, postCount) {
    const price = actionCost(context, GENERATE_META_ACTION)
    if (price === null) return null
    return price * Math.max(0, Number(postCount) || 0)
}

/**
 * Body of a preview or queue request.
 *
 * @since 1.0.0
 *
 * @param {Object}   scope
 * @param {number[]} [scope.postIds]  Selected posts (Posts list).
 * @param {string}   [scope.postType] Post type whose posts are scanned one batch at a time (AI page).
 * @param {number}   [scope.offset]   Posts of the type, newest first, the batch skips.
 * @param {string[]} scope.fields     Field keys.
 * @param {string}   scope.mode       Selection mode.
 * @returns {Object} Request body.
 */
export function scopeBody({ postIds, postType, offset, fields, mode }) {
    const body = { fields: BULK_META_FIELDS.filter((field) => fields.includes(field)), mode }
    if (postType) {
        body.post_type = postType
        body.offset = Math.max(0, parseInt(offset, 10) || 0)
    } else {
        body.post_ids = (postIds || []).map((id) => parseInt(id, 10)).filter(Boolean)
    }
    return body
}

/**
 * Posts a run would cover and how many need each field.
 *
 * @since 1.0.0
 *
 * @param {Object} scope See scopeBody().
 * @returns {Promise<{post_ids: number[], counts: Object<string, number>, limited: boolean, max_posts: number, not_audited: number, offset?: number, next_offset?: number|null}>}
 *          The batch offset and where the next batch starts (null at the end) come back for a post type only.
 */
export function previewBulkMeta(scope) {
    return cloudRequest('bulk-meta/preview', { method: 'POST', body: JSON.stringify(scopeBody(scope)) })
}

/**
 * Queue a run for the given posts.
 *
 * @since 1.0.0
 *
 * @param {number[]} postIds Posts from the preview.
 * @param {string[]} fields  Field keys.
 * @param {string}   mode    Selection mode.
 * @returns {Promise<{batch_id: string, queued: number, skipped: number, in_progress: number, not_audited: number}>}
 */
export function queueBulkMeta(postIds, fields, mode) {
    return cloudRequest('bulk-meta', { method: 'POST', body: JSON.stringify(scopeBody({ postIds, fields, mode })) })
}

/**
 * Post types the AI page tool can pick posts from.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{items: Array<{name: string, label: string}>}>}
 */
export function fetchBulkMetaPostTypes() {
    return cloudRequest('bulk-meta/post-types')
}

/**
 * Error code of an Accept refused because the post changed after its suggestions arrived.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const SUGGESTION_STALE = 'suggestion_stale'

/**
 * One page of the posts with suggestions waiting for review.
 *
 * @since 1.0.0
 *
 * @param {number} [page=1] Page number, from 1.
 * @returns {Promise<{items: Object[], page: number, has_more: boolean}>}
 */
export function fetchSuggestions(page = 1) {
    return cloudRequest('bulk-meta/suggestions', { query: { page } })
}

/**
 * Accept a post's suggestions.
 *
 * @since 1.0.0
 *
 * @param {number}                 postId  Post ID.
 * @param {Object<string, number>} choices Option index per field; -1 or missing keeps the field unchanged.
 * @returns {Promise<{applied: Object<string, string>}>}
 */
export function acceptSuggestion(postId, choices) {
    const body = {}
    BULK_META_FIELDS.forEach((field) => {
        body[field] = Number.isInteger(choices[field]) ? choices[field] : -1
    })
    return cloudRequest(`bulk-meta/suggestions/${postId}`, { method: 'POST', body: JSON.stringify(body) })
}

/**
 * Reject a post's suggestions.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {Promise<{rejected: boolean}>}
 */
export function rejectSuggestion(postId) {
    return cloudRequest(`bulk-meta/suggestions/${postId}`, { method: 'DELETE' })
}
