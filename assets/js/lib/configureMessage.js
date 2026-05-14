import { message } from 'ant-design-vue'

/**
 * Configure ant-design-vue toast positioning so messages clear the WP admin bar.
 *
 * The WP admin bar is 32px tall on desktop (≥783px) and 46px tall on mobile
 * (≤782px), and can be hidden entirely by user preference or on the front end.
 * We read the actual rendered height of `#wpadminbar`, then offset toasts by
 * that plus a small breathing room. When the bar isn't present we fall back to
 * ant-design-vue's default 24px.
 *
 * Call this once per Vue admin entry, before mounting.
 *
 * @since 1.0.0 Added so success/error messages stop being clipped by the
 *              admin bar (e.g. "Recommended cleanups enabled — review and
 *              click Save changes.").
 *
 * @returns {void}
 */
export function configureMessage() {
    const adminBar = document.getElementById('wpadminbar')
    const barHeight = adminBar ? adminBar.offsetHeight : 0
    const offset = barHeight > 0 ? barHeight + 16 : 24
    message.config({ top: `${offset}px` })
}
