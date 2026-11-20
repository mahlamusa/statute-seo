/**
 * Statute SEO - Licensio Knowledge Base extension registration.
 *
 * Registers the Statute SEO handlers on each KB app screen. The definitions
 * are empty until the columns, bulk actions and row actions ship.
 *
 * @since 1.0.0
 */
import { SCREEN_TYPES } from './drawerBridge'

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
        registry.register(screen, { columns: {}, bulkActions: {}, rowActions: {} })
    }

    return true
}
