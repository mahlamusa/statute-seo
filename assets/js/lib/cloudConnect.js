import { __ } from '@wordpress/i18n'
import api from '@/js/api'

/**
 * Initiate the Statute Cloud OAuth flow and redirect the browser to the
 * authorization URL the server returns. Throws if the server responds without
 * an authorize_url so callers can surface an error.
 *
 * The OAuth callback returns to the given Statute SEO admin page; the server
 * only accepts slugs starting with `statute-seo` and falls back to the
 * Dashboard otherwise.
 *
 * Example:
 *   try {
 *     busy.value = true
 *     await startCloudOAuth('statute-seo-settings')
 *   } catch (e) {
 *     error.value = e.message
 *     busy.value = false
 *   }
 *
 * @since 1.0.0
 *
 * @param {string} returnPage Admin page slug the OAuth callback returns to.
 * @returns {Promise<{ authorize_url: string }>} Server response on success.
 * @throws {Error} When the server response lacks `authorize_url`, or when the
 *                 REST call itself fails (the error message is forwarded from
 *                 the server when available).
 */
export async function startCloudOAuth(returnPage) {
    let data
    try {
        const response = await api.post('/cloud/connect', { return_page: returnPage })
        data = response && response.data
    } catch (e) {
        const msg = e && e.response && e.response.data && e.response.data.message
        throw new Error(msg || __( 'Could not start the Statute Cloud connection.', 'statute-seo' ))
    }

    if (data && data.authorize_url) {
        window.location.href = data.authorize_url
        return data
    }

    throw new Error( __( 'Could not start the Statute Cloud connection.', 'statute-seo' ) )
}
