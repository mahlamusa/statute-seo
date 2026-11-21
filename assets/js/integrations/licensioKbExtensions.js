/**
 * Statute SEO - Licensio Knowledge Base extension registration.
 *
 * Registers the Statute SEO handlers on each KB app screen: the SEO column
 * cells and the SEO bulk actions of the Articles app. The other definitions
 * stay empty until their row actions ship.
 *
 * @since 1.0.0
 */
import { SCREEN_TYPES } from './drawerBridge'
import { articleColumns } from './articleColumns'
import { articleBulkActions } from './articleBulkActions'

/**
 * The KB app screens Statute SEO extends.
 *
 * @since 1.0.0
 */
export const SCREENS = Object.freeze(Object.keys(SCREEN_TYPES))

/**
 * Register Statute SEO on every KB app screen.
 *
 * @since 1.0.0
 *
 * @param {Object|undefined} registry `window.licensioKb.extensions`, missing when KB has no extension API.
 * @returns {boolean} Whether the registry was there.
 */
export function registerExtensions(registry) {
    if (!registry || typeof registry.register !== 'function') return false

    for (const screen of SCREENS) {
        const articles = 'articles' === screen
        registry.register(screen, {
            columns: articles ? articleColumns() : {},
            bulkActions: articles ? articleBulkActions() : {},
            rowActions: {},
        })
    }

    return true
}
