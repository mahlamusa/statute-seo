/**
 * Statute SEO - Result of the Statute Cloud connect flow.
 *
 * The OAuth callback returns to the Statute SEO page the user connected
 * from with `cloud_connected`, or `cloud_error` with an error code, in the
 * query string. Used by the AI page, the Dashboard AI card, the Search
 * Console page and the Site Auditor to show the result once.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'

/**
 * Sentence for the error code the OAuth callback returned with.
 *
 * The codes are the ones the plugin's token exchange reports. Any other
 * value gets the general sentence and is never shown, so a crafted link
 * cannot make the page show text of its choosing.
 *
 * @since 1.0.0
 *
 * @param {string} code Error code from the `cloud_error` query argument.
 * @returns {string} Translated sentence.
 */
export function connectErrorMessage(code) {
    switch (code) {
        case 'invalid_state':
            return __( 'Statute Cloud did not connect: the connection request expired or was already used. Connect again.', 'statute-seo' )
        case 'token_request_failed':
            return __( 'Statute Cloud did not connect: this site could not reach Statute Cloud to finish connecting. Try again in a few minutes.', 'statute-seo' )
        case 'token_exchange_failed':
            return __( 'Statute Cloud did not connect: Statute Cloud did not accept the connection. Connect again.', 'statute-seo' )
        case 'return_not_verified':
            return __( 'Statute Cloud did not connect: this site could not confirm that you started the connection, or it was started too long ago. Connect again.', 'statute-seo' )
        default:
            return __( 'Statute Cloud did not connect. Connect again.', 'statute-seo' )
    }
}

/**
 * Read the connect result from the URL, then drop it so a reload does not repeat it.
 *
 * @since 1.0.0
 *
 * @param {Window} win Browser window.
 * @returns {{connected: boolean, error: string}|null} The result, or null when the page did not come back from connecting.
 */
export function takeConnectCallback(win = window) {
    const params = new URLSearchParams(win.location.search)
    if (!params.has('cloud_connected') && !params.has('cloud_error')) return null

    const reason = params.get('cloud_error') || ''
    params.delete('cloud_connected')
    params.delete('cloud_error')
    const query = params.toString()
    win.history.replaceState(null, '', win.location.pathname + (query ? '?' + query : '') + win.location.hash)

    return {
        connected: !reason,
        error: reason ? connectErrorMessage(reason) : '',
    }
}
