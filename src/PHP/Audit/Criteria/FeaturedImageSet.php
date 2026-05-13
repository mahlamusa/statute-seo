<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether the post has a featured image set.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class FeaturedImageSet extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'featured_image_set';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'media';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 4;
    }

    /**
     * Evaluate whether the post has a featured image.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( has_post_thumbnail( $post->ID ) ) {
            return $this->pass( __( 'A featured image is set.', 'statute-seo' ) );
        }

        // Downgrade to warning if post type doesn't support thumbnails.
        if ( ! post_type_supports( $post->post_type, 'thumbnail' ) ) {
            return $this->warning( __( 'This post type does not support featured images.', 'statute-seo' ) );
        }

        return $this->fail( __( 'No featured image is set. Set one to improve social sharing and appearance.', 'statute-seo' ) );
    }
}
