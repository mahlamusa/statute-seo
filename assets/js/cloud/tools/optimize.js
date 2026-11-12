/**
 * Statute SEO - Register the bulk optimize entry point for the AI page.
 *
 * Self-registering: the AI tools loader imports every file in this folder.
 * Optimizing runs from the Posts list bulk actions and the editor SEO
 * panel, so the card links to the Posts list and shows the optimize price
 * per post. Listed only for users who may run the optimizer AI actions.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { canRunOptimizerTools, registerAiTool } from '../aiTools'
import { postsListUrl } from '../cloudContext'
import { OPTIMIZE_ACTION } from '@/js/pages/ai/aiCatalog'

if (canRunOptimizerTools()) {
    registerAiTool({
        id: 'optimize',
        label: __( 'Optimize posts', 'statute-seo' ),
        description: __( 'Fixes the SEO checks your posts fail. Select posts in the Posts list, then choose Optimize SEO in Bulk actions.', 'statute-seo' ),
        action: OPTIMIZE_ACTION,
        icon: 'wand',
        url: postsListUrl(),
    })
}
