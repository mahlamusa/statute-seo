/**
 * Statute SEO - Register the internal link suggestions tool for the AI page.
 *
 * Self-registers on import; the AI tools loader imports every file in this
 * folder, so the AI page tool card opens the suggestions tool in place. PHP
 * lists the same tool id through the `statute_seo_ai_tools` filter, so the
 * card and its cost show even before this module is loaded. Skipped when PHP
 * left the tool out for this user. The tool's code loads when the card is
 * opened.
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
export const INTERNAL_LINKS_TOOL_ID = 'internal-links'

if (getAiTools().some((tool) => tool.id === INTERNAL_LINKS_TOOL_ID)) {
    registerAiTool({
        id: INTERNAL_LINKS_TOOL_ID,
        label: __( 'Internal link suggestions', 'statute-seo' ),
        action: 'internal_links',
        icon: 'link',
        component: markRaw(defineAsyncComponent(() => import('@/js/internal-links/InternalLinksTool.vue'))),
    })
}
