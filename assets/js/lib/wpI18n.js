/**
 * Build-time stand-in for `@wordpress/i18n`.
 *
 * vite.config.js aliases `@wordpress/i18n` to this file so the bundles call
 * the `wp-i18n` script WordPress already loads for every handle, instead of
 * shipping a private copy. Only the global instance receives the locale data
 * that `wp_set_script_translations()` and `wp.i18n.setLocaleData()` provide.
 *
 * Each function reads `window.wp.i18n` when called, not when imported.
 *
 * @since 1.0.0
 */

/**
 * The global WordPress i18n API.
 *
 * @since 1.0.0
 *
 * @returns {object} `window.wp.i18n`.
 */
const i18n = () => window.wp.i18n

export const __ = (...args) => i18n().__(...args)
export const _n = (...args) => i18n()._n(...args)
export const _x = (...args) => i18n()._x(...args)
export const _nx = (...args) => i18n()._nx(...args)
export const sprintf = (...args) => i18n().sprintf(...args)
export const isRTL = () => i18n().isRTL()
