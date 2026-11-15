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
import { refreshCloudContext, siteMovedError, useCloudContext } from './cloudContext'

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
 * Whether the cloud context lets the site send AI actions.
 *
 * @since 1.0.0
 *
 * @param {Object} cloud Cloud context.
 * @returns {boolean} True when connected, reachable and at the address it connected from.
 */
function cloudUsable(cloud) {
    return Boolean(cloud.connected) && !cloud.unreachable && !cloud.site_moved
}

/**
 * Open the Connect dialog when the site cannot send AI actions to Statute Cloud.
 *
 * That is when the site is not connected, when Statute Cloud is unreachable,
 * or when its address changed since it connected; the dialog then explains
 * the change before reconnecting. The page keeps the context it last loaded,
 * so when that context says Statute Cloud is unreachable it is fetched again
 * first: after a short outage the action runs instead of staying blocked
 * until the page reloads.
 *
 * @since 1.0.0
 *
 * @returns {Promise<boolean>} True when the Connect dialog opened and the action must not run.
 */
export async function openConnectWhenNeeded() {
    const cloud = useCloudContext()
    if (cloud.unreachable) await refreshCloudContext(true)
    if (!cloud.connected || cloud.unreachable) {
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
 * Check Statute Cloud again from the Connect dialog shown while it was unreachable.
 *
 * Closes the dialog when the site can use Statute Cloud again. When the cloud
 * answers but the site is not connected, or its address changed since it
 * connected, the dialog stays open and shows the Connect prompt instead, with
 * the reconnect explanation for a changed address.
 *
 * @since 1.0.0
 *
 * @returns {Promise<boolean>} True when the cloud is back and the dialog closed.
 */
export async function retryCloudConnection() {
    const cloud = useCloudContext()
    await refreshCloudContext(true)
    if (cloudUsable(cloud)) {
        closeCloudDialog()
        return true
    }
    if (cloud.connected && !cloud.unreachable && cloud.site_moved) openConnectDialog(siteMovedError())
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
