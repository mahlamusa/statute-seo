/**
 * Statute SEO - Text for the Migrations confirm dialog.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'

/**
 * Describe what the "Migrate post and term data" option brings across.
 *
 * Only some importers bring redirects or the 404 log, so the text follows
 * the data keys the importer lists instead of promising them for every source.
 *
 * @since 1.0.0
 *
 * @param {string[]} importKeys Data keys from the importer, such as `redirects` or `404_logs`.
 * @returns {string} Translated description.
 */
export function dataImportDescription(importKeys) {
    const keys = Array.isArray(importKeys) ? importKeys : []
    const redirects = keys.includes('redirects')
    const logs404 = keys.includes('404_logs')

    if (redirects && logs404) {
        return __( 'Imports the SEO data stored on each post, term and author, plus the redirects and the 404 log this plugin keeps.', 'statute-seo' )
    }
    if (redirects) {
        return __( 'Imports the SEO data stored on each post, term and author, plus the redirects this plugin keeps.', 'statute-seo' )
    }
    if (logs404) {
        return __( 'Imports the SEO data stored on each post, term and author, plus the 404 log this plugin keeps.', 'statute-seo' )
    }
    return __( 'Imports the SEO data stored on each post, term and author.', 'statute-seo' )
}
