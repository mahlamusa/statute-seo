/**
 * Statute SEO - FAQ generator entry in the AI tools registry.
 *
 * The FAQ generator works on one post from the AI tab of the SEO drawer, so
 * on the AI page its card links to the Posts list, where the user opens a
 * post. Registers itself on import.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { registerAiTool } from '../aiTools'
import { cloudConfig } from '../cloudContext'

/**
 * Posts list URL of this site.
 *
 * @since 1.0.0
 *
 * @returns {string} Absolute URL, or empty when the admin URL is not localized.
 */
export function postsListUrl() {
    const admin = cloudConfig().adminUrl
    return typeof admin === 'string' && admin ? admin.replace(/\/?$/, '/') + 'edit.php' : ''
}

registerAiTool({
    id: 'faq',
    label: __( 'FAQ generator', 'statute-seo' ),
    description: __( 'Generate questions and answers from a post, review them and insert them as a FAQ block with FAQPage schema. Open a post and use the AI tab of the SEO panel.', 'statute-seo' ),
    action: 'faq',
    icon: 'bolt',
    url: postsListUrl(),
})
