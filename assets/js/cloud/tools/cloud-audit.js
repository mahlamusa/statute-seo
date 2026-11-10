/**
 * Statute SEO - Register the cloud audit tool for the AI page.
 *
 * The cloud audit runs from the Site Auditor page, so the AI page card links
 * there. PHP lists the tool (with its cost key and the Site Auditor submenu
 * capability) through the `statute_seo_ai_tools` filter; the registry keeps
 * no URLs, so this file adds the link. Skipped when PHP left the tool out for
 * this user or the config has no absolute admin URL (for example in the
 * editor drawer). Loaded by `cloud/tools/index.js`.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { registerAiTool } from '../aiTools'
import { cloudConfig } from '../cloudContext'

/**
 * Tool ID, shared with the PHP registration.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const CLOUD_AUDIT_TOOL_ID = 'cloud-audit'

/**
 * Site Auditor page URL for the cloud audit card.
 *
 * @since 1.0.0
 *
 * @param {Object} config Localized script config with `adminUrl` and `cloud.tools`.
 * @returns {string} Absolute http(s) URL, or empty when PHP did not list the tool or the admin URL is not http(s).
 */
export function cloudAuditToolUrl(config) {
    const tools = config && config.cloud && Array.isArray(config.cloud.tools) ? config.cloud.tools : []
    if (!tools.some((tool) => tool && tool.id === CLOUD_AUDIT_TOOL_ID)) return ''

    const adminUrl = config.adminUrl
    if (typeof adminUrl !== 'string' || !/^https?:\/\//i.test(adminUrl)) return ''

    return adminUrl.replace(/\/?$/, '/') + 'admin.php?page=statute-seo-site-auditor'
}

const url = cloudAuditToolUrl(cloudConfig())
if (url) {
    registerAiTool({
        id: CLOUD_AUDIT_TOOL_ID,
        label: __( 'Cloud audit', 'statute-seo' ),
        action: 'cloud_audit',
        icon: 'audit',
        url,
    })
}
