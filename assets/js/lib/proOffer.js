import { __ } from '@wordpress/i18n'
import api from '@/js/api'

/**
 * Pro provisioning offer helpers.
 *
 * Thin wrappers over the /cloud/pro REST endpoints. An offer is pushed by the
 * Hub when an agency makes Pro available; the admin installs it in one click.
 * The install itself is server-side (download from the vendor host, verify the
 * checksum, then activate) — these helpers just drive that flow.
 *
 * @since 1.0.0
 */

/**
 * Fetch the pending Pro offer status.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{offer_pending: boolean, version: string}>}
 * @throws {Error} When the request fails.
 */
export async function fetchProStatus() {
    try {
        const { data } = await api.get('/cloud/pro')
        return data
    } catch (e) {
        throw new Error(e?.response?.data?.message || __( 'Could not load the Pro offer status.', 'statute-seo' ))
    }
}

/**
 * Install Pro from the pending offer (downloads, verifies, activates).
 *
 * @since 1.0.0
 *
 * @returns {Promise<{installed: boolean, version: string}>}
 * @throws {Error} When the install fails (host/checksum/download/activation).
 */
export async function installPro() {
    try {
        const { data } = await api.post('/cloud/pro/install', {})
        return data
    } catch (e) {
        throw new Error(e?.response?.data?.message || __( 'Pro installation failed.', 'statute-seo' ))
    }
}

/**
 * Dismiss the pending Pro offer without installing.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{dismissed: boolean}>}
 * @throws {Error} When the request fails.
 */
export async function dismissProOffer() {
    try {
        const { data } = await api.post('/cloud/pro/dismiss', {})
        return data
    } catch (e) {
        throw new Error(e?.response?.data?.message || __( 'Could not dismiss the offer.', 'statute-seo' ))
    }
}
