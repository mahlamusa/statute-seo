/**
 * Statute SEO - level pill for AI readability findings.
 *
 * Statute Cloud rates each readability finding as info, warning or critical.
 * This turns that level into the label and colour of the pill shown next to
 * the finding in the drawer AI tab.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'

/**
 * Pill tone and label for a readability finding level.
 *
 * Any level other than warning or critical shows as Info, matching how
 * Statute Cloud treats an unknown level.
 *
 * @since 1.0.0
 *
 * @param {string} severity Finding level from Statute Cloud: info, warning or critical.
 * @returns {{tone: string, label: string}} Pill tone and translated label.
 */
export function readabilitySeverity(severity) {
    if (severity === 'critical') {
        return { tone: 'red', label: __( 'Critical', 'statute-seo' ) }
    }
    if (severity === 'warning') {
        return { tone: 'gold', label: __( 'Warning', 'statute-seo' ) }
    }
    return { tone: 'neutral', label: __( 'Info', 'statute-seo' ) }
}
