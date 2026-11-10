/**
 * Statute SEO - Register the content brief tool for the AI page.
 *
 * Adds the panel component to the `content-brief` tool PHP registers, so the
 * AI page opens it in place. Skipped when PHP left the tool out for this
 * user. Loaded by `cloud/tools/index.js`.
 *
 * @since 1.0.0
 */
import { defineAsyncComponent, markRaw } from 'vue'
import { __ } from '@wordpress/i18n'
import { registerAiTool } from '../aiTools'
import { CONTENT_BRIEF_ACTION, CONTENT_BRIEF_TOOL, contentBriefAvailable } from '../contentBrief'

if (contentBriefAvailable()) {
    registerAiTool({
        id: CONTENT_BRIEF_TOOL,
        label: __( 'Content brief', 'statute-seo' ),
        action: CONTENT_BRIEF_ACTION,
        icon: 'log',
        component: markRaw(defineAsyncComponent(() => import('@/js/components/content-brief/ContentBriefPanel.vue'))),
    })
}
