/**
 * Statute SEO - Shared state for the bulk titles and descriptions dialog.
 *
 * One dialog lives in the drawer app. The Posts list bulk action opens it to
 * generate for the selected posts; the progress banner opens it to review
 * the suggestions.
 *
 * @since 1.0.0
 */
import { reactive } from 'vue'

const state = reactive({
    view: '',
    postIds: [],
})

/**
 * Open the dialog to generate titles and descriptions for posts.
 *
 * @since 1.0.0
 *
 * @param {Array<number|string>} postIds Selected posts.
 * @returns {void}
 */
export function openBulkMetaGenerate(postIds) {
    state.postIds = postIds.map((id) => parseInt(id, 10)).filter(Boolean)
    state.view = 'generate'
}

/**
 * Open the dialog on the review list.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
export function openBulkMetaReview() {
    state.view = 'review'
}

/**
 * Close the dialog.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
export function closeBulkMetaDialog() {
    state.view = ''
    state.postIds = []
}

/**
 * Reactive dialog state.
 *
 * @since 1.0.0
 *
 * @returns {{view: string, postIds: number[]}} `view` is '', 'generate' or 'review'.
 */
export function useBulkMetaDialog() {
    return state
}
