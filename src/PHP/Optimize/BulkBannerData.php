<?php
/**
 * Page data of the bulk progress banner.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\BulkMeta\BulkMetaSuggestions;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the data the bulk progress banner of the Posts list and of the
 * Licensio Knowledge Base Articles app is localised with, so both screens
 * start it the same way.
 *
 * @since 1.0.0
 */
final class BulkBannerData {

    /**
     * Banner data for the current user.
     *
     * `bulkActive` lets the banner poll the progress only when a run is
     * recorded, so idle page loads send no extra request. `reviewWaiting`
     * offers the review list when titles and descriptions suggestions wait on
     * posts the user may edit; it is only checked for users who may open the
     * review list.
     *
     * @since 1.0.0
     *
     * @return array{restUrl: string, nonce: string, bulkActive: bool, reviewWaiting: bool} Banner data.
     */
    public static function for_current_user(): array {
        $can_review = current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );

        return array(
            'restUrl'       => rest_url( 'statute-seo/v1/' ),
            'nonce'         => wp_create_nonce( 'wp_rest' ),
            'bulkActive'    => BulkProgress::recorded( get_current_user_id() ),
            'reviewWaiting' => $can_review && ( new BulkMetaSuggestions() )->has_pending(),
        );
    }
}
