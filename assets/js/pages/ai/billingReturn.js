/**
 * Statute SEO - Refresh the credit balance when the user comes back from billing.
 *
 * The AI page opens Top up, Subscribe and Upgrade in a new tab. Once armed,
 * the watcher calls back the next time the page becomes visible or gets
 * focus again, so the balance updates without a reload.
 *
 * @since 1.0.0
 */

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
