/**
 * Statute SEO - String lookup for the universal drawer.
 *
 * Reads from `window.statuteSeoDrawer.i18n` (populated by PHP via
 * {@link Admin::enqueue_drawer}). Falls back to the source string when
 * a translation isn't provided.
 *
 * @since 1.0.0
 */
export function t(text) {
    const dict = (typeof window !== 'undefined' && window.statuteSeoDrawer && window.statuteSeoDrawer.i18n) || {}
    return dict[text] || text
}
