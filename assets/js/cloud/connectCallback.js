/**
 * Statute SEO - Result of the Statute Cloud connect flow.
 *
 * The OAuth callback returns to the Statute SEO page the user connected
 * from with `cloud_connected` or `cloud_error` in the query string. Used by
 * the AI page and the Dashboard AI card to show the result once.
 *
 * @since 1.0.0
 */
import { __, sprintf } from '@wordpress/i18n'

/**
 * Read the connect result from the URL, then drop it so a reload does not repeat it.
 *
 * The error text comes from the URL, so callers show it as plain text and
 * never as HTML.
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
        /* translators: %s: reason Statute Cloud gave for not connecting */
        error: reason ? sprintf( __( 'Statute Cloud did not connect: %s', 'statute-seo' ), reason ) : '',
    }
}
