/**
 * Statute SEO - Register the bulk titles and descriptions tool for the AI page.
 *
 * Self-registering: adds the panel component to the `bulk-meta` tool PHP
 * registers (BulkMetaTool), so the AI page opens it in place. Loaded by the
 * bundle that renders the AI tools. Only extends the tool when PHP listed it,
 * since PHP leaves it out for users without the optimizer capability.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { BULK_META_TOOL_ID, getAiTools, registerAiTool } from '../aiTools'
import BulkMetaTool from '@/js/components/bulk-meta/BulkMetaTool.vue'

if (getAiTools().some((tool) => tool.id === BULK_META_TOOL_ID)) {
    registerAiTool({
        id: BULK_META_TOOL_ID,
        label: __( 'Bulk titles and descriptions', 'statute-seo' ),
        action: 'generate_meta',
        icon: 'wand',
        component: BulkMetaTool,
    })
}
