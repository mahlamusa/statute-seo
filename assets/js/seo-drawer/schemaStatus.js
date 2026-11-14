/**
 * Statute SEO - JSON-LD check result for the drawer Schema tab.
 *
 * The page audit fetches the published page and checks its JSON-LD blocks
 * (the schema_jsonld_valid criterion). This turns that result into the pill
 * shown next to the JSON-LD preview.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'

/**
 * Pill for the JSON-LD check, or null when there is no result to show.
 *
 * Returns null when the page has not been audited or could not be fetched
 * (the criterion reports info), so the drawer never claims a result it does
 * not have.
 *
 * @since 1.0.0
 *
 * @param {Object} criteria Audit criteria keyed by section, as held in the drawer store.
 * @returns {{tone: string, icon: string, label: string, message: string}|null} Pill data.
 */
export function jsonLdStatus(criteria) {
    const list = Object.values(criteria || {}).flat()
    const result = list.find((item) => item && item.id === 'schema_jsonld_valid')
    if (!result) {
        return null
    }
    const message = result.message || ''
    if (result.status === 'pass') {
        return { tone: 'green', icon: 'check', label: __( 'Valid', 'statute-seo' ), message }
    }
    if (result.status === 'warning') {
        return { tone: 'red', icon: 'x', label: __( 'Invalid', 'statute-seo' ), message }
    }
    if (result.status === 'fail') {
        return { tone: 'gold', icon: 'x', label: __( 'Not found', 'statute-seo' ), message }
    }
    return null
}
