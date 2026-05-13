<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether the post content contains rich media (images or video).
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class RichMedia extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'rich_media';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'content_readability';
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
     * Evaluate whether the content contains an image, video, or embed.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        $has_media = (bool) (
            preg_match( '/<img/i', $ctx->content_html )
            || preg_match( '/<video/i', $ctx->content_html )
            || preg_match( '/wp:embed/i', $ctx->content_html )
        );

        if ( $has_media ) {
            return $this->pass( __( 'You are using rich media like images or videos.', 'statute-seo' ) );
        }

        return $this->fail( __( 'You are not using rich media like images or videos.', 'statute-seo' ) );
    }
}
