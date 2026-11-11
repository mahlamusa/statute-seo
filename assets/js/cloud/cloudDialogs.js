/**
 * Statute SEO - Shared state for the Connect and credits dialogs.
 *
 * One ConnectDialog and one CreditsDialog are mounted per app; any AI button
 * opens them through these helpers, like the optimize scope modal. Used by
 * the Content AI page, the editor drawer AI tab, the Posts list bulk actions
 * and every AI tool.
 *
 * @since 1.0.0
 */
import { reactive } from 'vue'
import { siteMovedError } from './cloudContext'

const state = reactive({
    dialog: '',
    error: null,
})

/**
 * Open the Connect dialog.
 *
 * @since 1.0.0
 *
 * @param {Object|null} error Normalized cloud error that caused it, if any.
 * @returns {void}
 */
export function openConnectDialog(error = null) {
    state.error = error
    state.dialog = 'connect'
}

/**
 * Open the Connect dialog when the site cannot send AI actions to Statute Cloud.
 *
 * That is when the site is not connected, or when its address changed since
 * it connected; the dialog then explains the change before reconnecting.
 *
 * @since 1.0.0
 *
 * @param {Object} cloud Cloud context.
 * @returns {boolean} True when the Connect dialog opened and the action must not run.
 */
export function openConnectWhenNeeded(cloud) {
    if (!cloud.connected) {
        openConnectDialog()
        return true
    }
    if (cloud.site_moved) {
        openConnectDialog(siteMovedError())
        return true
    }
    return false
}

/**
 * Open the credits dialog (Top up, Subscribe or Upgrade).
 *
 * @since 1.0.0
 *
 * @param {Object|null} error Normalized cloud error that caused it, if any.
 * @returns {void}
 */
export function openCreditsDialog(error = null) {
    state.error = error
    state.dialog = 'credits'
}

/**
 * Close whichever dialog is open.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
export function closeCloudDialog() {
    state.dialog = ''
    state.error = null
}

/**
 * Reactive dialog state.
 *
 * @since 1.0.0
 *
 * @returns {{dialog: string, error: Object|null}} `dialog` is '', 'connect' or 'credits'.
 */
export function useCloudDialogs() {
    return state
}
