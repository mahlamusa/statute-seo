<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether the post links out to external resources.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class ExternalLinks extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'external_links';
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
        return 4;
    }

    /**
     * Evaluate whether the post has at least one external link.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        $count = preg_match_all( '/<a[^>]+href=["\']https?:\/\/[^"\']+["\'][^>]*>/i', $ctx->content_html );

        if ( $count > 0 ) {
            return $this->pass( __( 'You link out to external resources.', 'statute-seo' ) );
        }

        return $this->fail( __( 'Link out to external resources.', 'statute-seo' ) );
    }
}
