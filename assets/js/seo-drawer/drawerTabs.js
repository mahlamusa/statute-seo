/**
 * Statute SEO - The tabs of the SEO drawer.
 *
 * Posts get every tab. Terms get General, Social and Advanced. Users get
 * General and Advanced only: author archives have no stored Open Graph or X
 * values, so a Social tab there would offer fields that are never saved. The
 * Write and Chat tabs show only when the Content AI writer module is on and
 * the user may use it.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { OBJECT_TYPES } from './constants'

/**
 * The drawer tabs to show for an object.
 *
 * @since 1.0.0
 *
 * @param {string}  type     Object type: 'post', 'term' or 'user'.
 * @param {boolean} canWrite The writer module is on and the user may write.
 * @returns {{id: string, label: string, icon: string}[]} Tabs, in order.
 */
export function drawerTabs(type, canWrite) {
    const isPost = type === OBJECT_TYPES.POST
    return [
        { id: 'general', label: __( 'General', 'statute-seo' ), icon: 'settings' },
        type !== OBJECT_TYPES.USER && { id: 'social', label: __( 'Social', 'statute-seo' ), icon: 'image' },
        { id: 'advanced', label: __( 'Advanced', 'statute-seo' ), icon: 'code' },
        isPost && { id: 'schema', label: __( 'Schema', 'statute-seo' ), icon: 'code' },
        isPost && { id: 'links', label: __( 'Links', 'statute-seo' ), icon: 'arrow-right' },
        isPost && { id: 'ai', label: __( 'AI', 'statute-seo' ), icon: 'wand' },
        isPost && canWrite && { id: 'write', label: __( 'Write', 'statute-seo' ), icon: 'wand' },
        isPost && canWrite && { id: 'chat', label: __( 'Chat', 'statute-seo' ), icon: 'spark' },
    ].filter(Boolean)
}
