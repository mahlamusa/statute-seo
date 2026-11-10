<?php
/**
 * Optimize scope preview.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\Audit\AuditEngine;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Counts, per post and scope group, the failing checks an optimize would send.
 *
 * Drives the optimize scope modal. Reads each post's stored audit and only
 * runs a fresh audit for posts that have none, so opening the modal stays
 * fast for a full page of posts.
 *
 * @since 1.0.0
 */
class OptimizePreview {

    /**
     * Maximum posts previewed at once (the bulk optimize batch cap).
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_POSTS = 50;

    /**
     * Failing AI-fixable check counts per group for each post.
     *
     * @since 1.0.0
     *
     * @param int[] $post_ids Post IDs.
     *
     * @return array<int, array<string, int>> Counts keyed by post ID, then group key.
     */
    public function counts( array $post_ids ): array {
        $selector = new FailingMetricsSelector();
        $language = OptimizeRequestBuilder::site_language();
        $counts   = array();

        foreach ( array_slice( array_unique( array_map( 'intval', $post_ids ) ), 0, self::MAX_POSTS ) as $post_id ) {
            if ( $post_id < 1 || ! get_post( $post_id ) instanceof WP_Post ) {
                continue;
            }
            $counts[ $post_id ] = $selector->count_by_group( $this->audit( $post_id ), $language );
        }
        return $counts;
    }

    /**
     * Stored audit of a post, or a fresh one when none is stored.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, mixed> Audit result.
     */
    private function audit( int $post_id ): array {
        $stored = get_post_meta( $post_id, '_statute_seo_audit_data', true );
        if ( is_string( $stored ) && '' !== $stored ) {
            $decoded = json_decode( $stored, true );
            if ( is_array( $decoded ) && isset( $decoded['criteria'] ) ) {
                return $decoded;
            }
        }
        return ( new AuditEngine() )->run_quick_audit( $post_id );
    }
}
