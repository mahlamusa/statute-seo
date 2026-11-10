/**
 * Statute SEO - Register the keyword research tool for the AI page.
 *
 * Adds the panel component to the `keyword-research` tool PHP registers, so
 * the AI page opens it in place. Import this module from the bundle that
 * renders the AI tools.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { registerAiTool } from '../aiTools'
import KeywordResearchPanel from '@/js/components/keyword-research/KeywordResearchPanel.vue'

registerAiTool({
    id: 'keyword-research',
    label: __( 'Keyword research', 'statute-seo' ),
    action: 'keyword_research',
    icon: 'search',
    component: KeywordResearchPanel,
})
