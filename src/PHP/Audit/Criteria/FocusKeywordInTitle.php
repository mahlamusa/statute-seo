<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether the focus keyword appears in the SEO title.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class FocusKeywordInTitle extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'focus_keyword_in_title';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'basic_seo';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 10;
    }

    /**
     * Evaluate whether the focus keyword appears in the SEO title.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( '' === $ctx->focus ) {
            return $this->info( __( 'Set a Focus Keyword for this content.', 'statute-seo' ) );
        }

        $title_lower = mb_strtolower( $ctx->seo_title );
        if ( str_contains( $title_lower, $ctx->focus_lower ) ) {
            return $this->pass( __( 'Focus Keyword appears in the SEO title.', 'statute-seo' ) );
        }

        return $this->fail( __( 'Add Focus Keyword to the SEO title.', 'statute-seo' ) );
    }
}
