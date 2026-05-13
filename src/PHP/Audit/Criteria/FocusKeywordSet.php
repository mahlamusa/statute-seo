<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether a focus keyword has been set for the post.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class FocusKeywordSet extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'focus_keyword_set';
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
        return 5;
    }

    /**
     * Evaluate whether the focus keyword is set.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( '' !== $ctx->focus ) {
            return $this->pass( __( 'Focus Keyword is set.', 'statute-seo' ) );
        }

        return $this->fail( __( 'Set a Focus Keyword for this content.', 'statute-seo' ) );
    }
}
