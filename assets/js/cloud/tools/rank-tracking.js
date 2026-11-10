/**
 * Statute SEO - Register the rank tracking tool for the AI page.
 *
 * Adds the panel component to the `rank-tracking` tool PHP registers, so the
 * AI page opens it in place. Skipped when PHP left the tool out for this
 * user. Loaded by `cloud/tools/index.js`.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { registerAiTool } from '../aiTools'
import { RANK_TRACKING_TOOL, rankTrackingAvailable } from '../rankTracking'
import RankTrackingPanel from '@/js/components/rank-tracking/RankTrackingPanel.vue'

if (rankTrackingAvailable()) {
    registerAiTool({
        id: RANK_TRACKING_TOOL,
        label: __( 'Rank tracking', 'statute-seo' ),
        icon: 'arrow-up',
        component: RankTrackingPanel,
    })
}
