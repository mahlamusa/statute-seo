/**
 * Statute SEO - Refresh the credit balance when the user comes back from billing.
 *
 * Top up, Subscribe and Upgrade open billing in a new tab, from the credits
 * dialog (Content AI page, editor drawer, Site Auditor and every AI tool) and
 * from the AI page credit meter. Once armed, the watcher calls back the next
 * time the page becomes visible or gets focus again, so the balance updates
 * and the AI buttons unblock without a reload.
 *
 * @since 1.0.0
 */
import { refreshCloudContext } from './cloudContext'

let shared = null

/**
 * Watch for the page coming back into view after a billing link was opened.
 *
 * @since 1.0.0
 *
 * @param {Function}    onReturn Called once per armed visit, when the user is back.
 * @param {EventTarget} doc      Document to read `visibilityState` from.
 * @param {EventTarget} win      Window that receives focus.
 * @returns {{arm: Function, stop: Function}} `arm()` after opening a billing link; `stop()` on unmount.
 */
export function watchBillingReturn(onReturn, doc, win) {
    let armed = false

    /**
     * Call back when armed and the page is visible again.
     *
     * @since 1.0.0
     *
     * @returns {void}
     */
    function check() {
        if (!armed || doc.visibilityState === 'hidden') return
        armed = false
        onReturn()
    }

    doc.addEventListener('visibilitychange', check)
    win.addEventListener('focus', check)

    return {
        arm() {
            armed = true
        },
        stop() {
            armed = false
            doc.removeEventListener('visibilitychange', check)
            win.removeEventListener('focus', check)
        },
    }
}

/**
 * Refresh the cloud context the next time the user comes back to this page.
 *
 * Call it when a billing link is opened. One watcher is shared by the whole
 * page, and the refresh uses the server allowance kept for billing returns.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
export function armBillingReturn() {
    if (!shared) shared = watchBillingReturn(() => refreshCloudContext(true, true), document, window)
    shared.arm()
}
