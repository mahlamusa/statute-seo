<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;
use StatuteSeo\Meta\RobotsDirectives;

defined( 'ABSPATH' ) || exit;

/**
 * Checks that the post is not set to noindex.
 *
 * Reads the post-level _statute_seo_robots directives list. Does not perform
 * an HTTP request — the robots setting is already in wp_options / post meta.
 *
 * @since 1.0.0
 */
final class RobotsNotNoindex extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'robots_not_noindex';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'technical';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 9;
    }

    /**
     * Evaluate whether the post is set to noindex.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( RobotsDirectives::has( get_post_meta( $post->ID, RobotsDirectives::META_KEY, true ), 'noindex' ) ) {
            return $this->fail( __( 'This post is set to noindex and will not be indexed by search engines.', 'statute-seo' ) );
        }

        return $this->pass( __( 'This post is set to index, follow.', 'statute-seo' ) );
    }
}
