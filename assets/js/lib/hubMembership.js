import { __ } from '@wordpress/i18n'
import api from '@/js/api'

/**
 * SEO Hub membership helpers.
 *
 * Thin wrappers over the /cloud/hub REST endpoints so the Connections page
 * (and any other consumer) shares one error-handling shape. Telemetry only
 * flows up (site → hub); config sync down is a Pro capability and is not
 * represented here.
 *
 * @since 1.0.0
 */

/**
 * Fetch the current Hub membership status.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{cloud_connected: boolean, enabled: boolean, registered: boolean, site_id: string, last_heartbeat_at: number}>}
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

/**
 * Opt this site into read-only Hub membership (register + first heartbeat).
 *
 * @since 1.0.0
 *
 * @returns {Promise<object>} The updated Hub status.
 * @throws {Error} When enabling fails (e.g. no cloud account).
 */
export async function enableHubMembership() {
    try {
        const { data } = await api.post('/cloud/hub/enable', {})
        return data
    } catch (e) {
        throw new Error(e?.response?.data?.message || __( 'Could not join the SEO Hub.', 'statute-seo' ))
    }
}

/**
 * Opt this site out of Hub membership and forget all Hub state.
 *
 * @since 1.0.0
 *
 * @returns {Promise<object>} The updated Hub status.
 * @throws {Error} When disabling fails.
 */
export async function disableHubMembership() {
    try {
        const { data } = await api.post('/cloud/hub/disable', {})
        return data
    } catch (e) {
        throw new Error(e?.response?.data?.message || __( 'Could not leave the SEO Hub.', 'statute-seo' ))
    }
}
