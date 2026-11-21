/**
 * Statute SEO - Window events between the drawer app and the bulk progress banner.
 *
 * The drawer app (dialogs) and the banner (lib/bulkBanner.js) are separate
 * bundles, so they talk through window events. Plain constants with no
 * imports, so every bundle can share them.
 *
 * @since 1.0.0
 */

/**
 * Window event sent once a bulk optimize or titles and descriptions run is queued; the banner starts polling.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const BULK_STARTED_EVENT = 'statute-seo:bulk-started'

/**
 * Window event the drawer app answers by opening the review list of the titles and descriptions suggestions.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const BULK_META_REVIEW_EVENT = 'statute-seo:bulk-meta-review'
