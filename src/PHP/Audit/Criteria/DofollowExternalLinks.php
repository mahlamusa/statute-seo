<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether the post has at least one dofollow external link.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class DofollowExternalLinks extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'dofollow_external_links';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'additional';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 3;
    }

    /**
     * Evaluate whether the post has at least one dofollow external link.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        $dofollow_count = 0;

        if ( preg_match_all( '/<a[^>]+href=["\']https?:\/\/[^"\']+["\'][^>]*>/i', $ctx->content_html, $matches ) ) {
            foreach ( $matches[0] as $tag ) {
                if ( stripos( $tag, 'nofollow' ) === false ) {
                    ++$dofollow_count;
                }
            }
        }

        if ( $dofollow_count > 0 ) {
            return $this->pass( __( 'You have DoFollow links pointing to external resources.', 'statute-seo' ) );
        }

        return $this->fail( __( 'Add DoFollow links pointing to external resources.', 'statute-seo' ) );
    }
}
