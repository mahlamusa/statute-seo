/**
 * Statute SEO - Register the social image generator for the AI page.
 *
 * Self-registers on import; the AI tools loader imports every file in this
 * folder. The AI page tool card opens the site-wide social image settings
 * (template, colours, logo) in place; images are generated per post from the
 * Social tab of the SEO panel. PHP lists the same tool id through the
 * `statute_seo_ai_tools` filter, so the card and its cost show even before
 * this module is loaded. Skipped when PHP left the tool out for this user.
 * The settings form loads when the card is opened.
 *
 * @since 1.0.0
 */
import { defineAsyncComponent, markRaw } from 'vue'
import { __ } from '@wordpress/i18n'
import { getAiTools, registerAiTool } from '@/js/cloud/aiTools'

/**
 * Tool ID, shared with the PHP registration.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const OG_IMAGE_TOOL_ID = 'og-image'

if (getAiTools().some((tool) => tool.id === OG_IMAGE_TOOL_ID)) {
    registerAiTool({
        id: OG_IMAGE_TOOL_ID,
        label: __( 'Social image', 'statute-seo' ),
        action: 'og_image',
        icon: 'image',
        component: markRaw(defineAsyncComponent(() => import('@/js/og-image/OgImageDefaultsTool.vue'))),
    })
}
