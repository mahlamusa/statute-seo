/**
 * SEO Maestro - String lookup for the universal drawer.
 *
 * Reads from `window.seoMaestroDrawer.i18n` (populated by PHP via
 * {@link Admin::enqueue_drawer}). Falls back to the source string when
 * a translation isn't provided.
 *
 * @since 1.0.0
 */
export function t(text) {
    const dict = (typeof window !== 'undefined' && window.seoMaestroDrawer && window.seoMaestroDrawer.i18n) || {}
    return dict[text] || text
}
