import { __ } from '@wordpress/i18n'
import api from '@/js/api'

/**
 * Initiate the Statute Cloud OAuth flow and redirect the browser to the
 * authorization URL the server returns. Throws if the server responds without
 * an authorize_url so callers can surface an error.
 *
 * The server accepts either `return_url` (absolute admin URL with optional
 * hash) or `return_page` (admin page slug); callers pass whichever fits
 * their context — the helper is agnostic about the payload shape.
 *
 * Example:
 *   try {
 *     busy.value = true
 *     await startCloudOAuth({ return_url: `${adminUrl}admin.php?page=...` })
 *   } catch (e) {
 *     error.value = e.message
 *     busy.value = false
 *   }
 *
 * @since 1.0.0 Extracted from Modules.vue / Settings.vue / DoneStep.vue —
 *              identical OAuth-init code in three places.
 *
 * @param {Object} payload Body forwarded to POST /cloud/connect verbatim.
 * @returns {Promise<{ authorize_url: string }>} Server response on success.
 * @throws {Error} When the server response lacks `authorize_url`, or when the
 *                 REST call itself fails (the error message is forwarded from
 *                 the server when available).
 */
export async function startCloudOAuth(payload = {}) {
    let data
    try {
        const response = await api.post('/cloud/connect', payload)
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
