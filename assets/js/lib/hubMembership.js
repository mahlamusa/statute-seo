import { __ } from '@wordpress/i18n'
import api from '@/js/api'

/**
 * SEO Hub membership helpers.
 *
 * Connecting to the Statute SEO Hub is a single action (the cloud OAuth
 * connect), after which the site is a read-only Hub member automatically —
 * there is no separate join/leave step. This helper just reads the resulting
 * membership status for display. Telemetry flows up only; config sync down is
 * a Pro capability and is not represented here.
 *
 * @since 1.0.0
 */

/**
 * Fetch the current Hub membership status.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{cloud_connected: boolean, registered: boolean, site_id: string, last_heartbeat_at: number}>}
 * @throws {Error} When the request fails.
 */
export async function fetchHubStatus() {
    try {
        const { data } = await api.get('/cloud/hub')
        return data
    } catch (e) {
        throw new Error(e?.response?.data?.message || __( 'Could not load SEO Hub status.', 'statute-seo' ))
    }
}
