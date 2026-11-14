/**
 * Statute SEO - Open and close the article wizard.
 *
 * The wizard modal lives in the SEO drawer's app, which loads on every edit
 * screen, so the drawer's styles and its Connect and credits dialogs apply.
 * The drawer Write tab and the edit screen opened from **Add new with AI**
 * open it through here.
 *
 * @since 1.0.0
 */
import { reactive } from 'vue'
import { editedPost, takeWizardFlag } from './articleDraft'

const launcher = reactive({ open: false, post: null })

/**
 * The launcher state the modal renders from.
 *
 * @since 1.0.0
 *
 * @returns {{open: boolean, post: Object|null}} Reactive state.
 */
export function useArticleWizardLauncher() {
    return launcher
}

/**
 * Open the wizard on the post being edited.
 *
 * @since 1.0.0
 *
 * @returns {boolean} True when it opened; false without an editor on the page.
 */
export function openArticleWizard() {
    const post = editedPost()
    if (!post || !post.postId) return false
    launcher.post = post
    launcher.open = true
    return true
}

/**
 * Close the wizard.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
export function closeArticleWizard() {
    launcher.open = false
    launcher.post = null
}

/**
 * Open the wizard when the edit screen was opened for it, once the editor knows its post.
 *
 * The block editor sets up its post after the page loads, so this waits for
 * it, for up to 20 seconds.
 *
 * @since 1.0.0
 *
 * @param {Object} [options]
 * @param {function} [options.open]  Opens the wizard; returns true when it did.
 * @param {function} [options.taken] Whether the page was opened for the wizard.
 * @param {function} [options.wait]  Waits for milliseconds.
 * @returns {Promise<boolean>} True when the wizard opened.
 */
export async function openWizardWhenRequested({ open = openArticleWizard, taken = takeWizardFlag, wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms)) } = {}) {
    if (!taken()) return false
    for (let waited = 0; waited <= 20000; waited += 250) {
        if (open()) return true
        await wait(250)
    }
    return false
}
