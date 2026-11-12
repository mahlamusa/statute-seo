/**
 * Statute SEO - Bulk image alt text tool on the AI page.
 *
 * PHP registers the tool (label, cost key and the upload_files capability)
 * through the `statute_seo_ai_tools` filter. This adds where it opens: the
 * Media Library list filtered to images without alt text, where the
 * "Generate alt text with AI" bulk action runs. The link forces the list
 * view: the grid view of the Media Library has no bulk actions and offers no
 * hook to add one. Users who may not see the
 * tool get no card, since the PHP definition is missing for them. Loaded by
 * `cloud/tools/index.js`.
 *
 * @since 1.0.0
 */
import { getAiTools, registerAiTool } from '../aiTools'
import { cloudConfig } from '../cloudContext'

/**
 * Tool id, matching ImageAltTool::ID in PHP.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const BULK_ALT_TEXT_TOOL = 'bulk-alt-text'

/**
 * Media Library list URL showing the images without alt text.
 *
 * @since 1.0.0
 *
 * @param {string} adminUrl Absolute wp-admin URL.
 * @returns {string} URL, or an empty string without an admin URL.
 */
export function missingAltUrl(adminUrl) {
    if (!adminUrl) return ''
    return adminUrl.replace(/\/?$/, '/') + 'upload.php?mode=list&post_mime_type=image&statute_seo_alt=missing'
}

/**
 * Add the Media Library link to the PHP-registered tool.
 *
 * @since 1.0.0
 *
 * @param {Object} config Localized config with `adminUrl`.
 * @returns {boolean} True when the tool was found and linked.
 */
export function registerBulkAltTextTool(config = cloudConfig()) {
    const tool = getAiTools().find((existing) => existing.id === BULK_ALT_TEXT_TOOL)
    const url = missingAltUrl(config && config.adminUrl)
    if (!tool || !url) return false
    return registerAiTool({ ...tool, url })
}

registerBulkAltTextTool()
