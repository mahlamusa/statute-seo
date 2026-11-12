/**
 * Statute SEO - Register the keyword research tool for the AI page.
 *
 * Adds the panel component to the `keyword-research` tool PHP registers, so
 * the AI page opens it in place. Skipped when PHP left the tool out for this
 * user. Loaded by `cloud/tools/index.js`.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { registerAiTool } from '../aiTools'
import { KEYWORD_RESEARCH_TOOL, keywordResearchAvailable } from '../keywordResearch'
import KeywordResearchPanel from '@/js/components/keyword-research/KeywordResearchPanel.vue'

if (keywordResearchAvailable()) {
    registerAiTool({
        id: KEYWORD_RESEARCH_TOOL,
        label: __( 'Keyword research', 'statute-seo' ),
        action: 'keyword_research',
        icon: 'search',
        component: KeywordResearchPanel,
    })
}
