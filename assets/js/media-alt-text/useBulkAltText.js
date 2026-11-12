/**
 * Statute SEO - Shared state for the Media Library alt text confirm dialog.
 *
 * One dialog lives in the Media Library app; the bulk action trigger opens it
 * with the selected images and a confirm callback.
 *
 * @since 1.0.0
 */
import { reactive } from 'vue'

/**
 * Value of the Media Library bulk action (MediaBulkActions::ACTION).
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const BULK_ALT_TEXT_ACTION = 'statute_seo_bulk_alt_text'

/**
 * Request field set when posts should get the alt text too (MediaBulkActions::UPDATE_CONTENT_FIELD).
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const ALT_UPDATE_CONTENT_FIELD = 'statute_seo_alt_update_content'

/**
 * Most images one run sends (ImageAltService::MAX_PER_RUN).
 *
 * @since 1.0.0
 *
 * @type {number}
 */
export const MAX_PER_RUN = 50

const state = reactive({
    open: false,
    count: 0,
    onConfirm: null,
})

/**
 * Open the confirm dialog.
 *
 * @since 1.0.0
 *
 * @param {Object}   options
 * @param {number}   options.count     Selected images.
 * @param {Function} options.onConfirm Called with `{ updateContent }`.
 * @returns {void}
 */
export function openBulkAltText({ count, onConfirm }) {
    state.count = count
    state.onConfirm = onConfirm
    state.open = true
}

/**
 * Close the confirm dialog.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
export function closeBulkAltText() {
    state.open = false
    state.onConfirm = null
}

/**
 * Reactive dialog state.
 *
 * @since 1.0.0
 *
 * @returns {{open: boolean, count: number, onConfirm: Function|null}}
 */
export function useBulkAltText() {
    return state
}

/**
 * Most credits a run can cost.
 *
 * Images that already have alt text, or are not supported, are skipped and
 * cost nothing, so the real cost can be lower.
 *
 * @since 1.0.0
 *
 * @param {number}      count Selected images.
 * @param {number|null} cost  Credits per image, or null when unknown.
 * @returns {number|null} Credits, or null when the price is unknown.
 */
export function maxRunCost(count, cost) {
    if (cost === null || typeof cost !== 'number') return null
    return Math.min(count, MAX_PER_RUN) * cost
}
