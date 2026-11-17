<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;
use StatuteSeo\Utils\QueryCache;

defined( 'ABSPATH' ) || exit;

/**
 * Checks whether the post is linked from at least one other published post.
 *
 * Posts published within the last 30 days are excluded (info status) — new
 * posts often haven't been linked yet.
 *
 * @since 1.0.0
 */
final class NotOrphaned extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'not_orphaned';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'links';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 5;
    }

    /**
     * Evaluate whether the post is linked from other content.
     *
     * The count of linking posts is cached until a post or post meta changes.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        // New posts (< 30 days) are excluded from orphan scoring.
        $age_days = (int) round( ( time() - (int) strtotime( $post->post_date_gmt ) ) / DAY_IN_SECONDS );
        if ( $age_days < 30 ) {
            return $this->info( __( 'Post is less than 30 days old — orphan check excluded.', 'statute-seo' ) );
        }

        $permalink = get_permalink( $post->ID );
        if ( ! $permalink ) {
            return $this->info( __( 'Could not determine post URL.', 'statute-seo' ) );
        }

        $cache_key = QueryCache::key( 'audit_inbound_links', array( QueryCache::POSTS ), array( $post->ID, $permalink ) );
        $count     = wp_cache_get( $cache_key, QueryCache::GROUP );

        if ( false === $count ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Cached in the object cache.
            $count = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->posts}
                     WHERE post_status = 'publish'
                       AND ID != %d
                       AND post_content LIKE %s",
                    $post->ID,
                    '%' . $wpdb->esc_like( $permalink ) . '%'
                )
            );
            wp_cache_set( $cache_key, $count, QueryCache::GROUP, QueryCache::TTL );
        }
        $count = (int) $count;

        if ( $count >= 1 ) {
            return $this->pass( __( 'Post is linked from other content.', 'statute-seo' ) );
        }

        return $this->warning( __( 'No other published post links to this page. Consider adding internal links.', 'statute-seo' ) );
    }
}
