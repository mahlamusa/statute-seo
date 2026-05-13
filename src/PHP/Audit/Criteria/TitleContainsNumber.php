<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether the SEO title contains a number.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class TitleContainsNumber extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'title_contains_number';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'title_readability';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 2;
    }

    /**
     * Evaluate whether the title contains at least one number.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( preg_match( '/[0-9]+/', $ctx->seo_title ) ) {
            return $this->pass( __( 'Your SEO title contains a number.', 'statute-seo' ) );
        }

        return $this->fail( __( "Your SEO title doesn't contain a number.", 'statute-seo' ) );
    }
}
