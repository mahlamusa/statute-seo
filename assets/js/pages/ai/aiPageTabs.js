/**
 * Statute SEO - The tabs of the AI page.
 *
 * Overview is always there. Voices (users who manage AI templates) and
 * History (users who may write with Content AI) show the profiles and runs
 * stored on this site, so they show whether or not the site is connected to
 * Statute Cloud. Write and Templates only work with Statute Cloud, so they
 * need a connected site.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'

/**
 * The tabs to show.
 *
 * @since 1.0.0
 *
 * @param {Object}  access                 What the user may do and the connection state.
 * @param {boolean} access.canWrite        The writer module is on and the user may write.
 * @param {boolean} access.canManageVoices The user manages AI templates.
 * @param {boolean} access.writerOn        The Content AI writer module is on.
 * @param {boolean} access.connected       The site is connected to Statute Cloud.
 * @returns {{key: string, label: string}[]} Tabs, in order.
 */
export function aiPageTabs({ canWrite, canManageVoices, writerOn, connected }) {
    return [
        { key: 'overview', label: __( 'Overview', 'statute-seo' ) },
        connected && canWrite && { key: 'write', label: __( 'Write', 'statute-seo' ) },
        canManageVoices && { key: 'voices', label: __( 'Voices', 'statute-seo' ) },
        canWrite && { key: 'history', label: __( 'History', 'statute-seo' ) },
        connected && writerOn && canManageVoices && { key: 'templates', label: __( 'Templates', 'statute-seo' ) },
    ].filter(Boolean)
}
