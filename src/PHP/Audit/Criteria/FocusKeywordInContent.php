<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether the focus keyword appears anywhere in the post content.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class FocusKeywordInContent extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'focus_keyword_in_content';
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
        return 8;
    }

    /**
     * Evaluate whether the focus keyword appears in the post content.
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

        $content_lower = mb_strtolower( $ctx->content_text );
        if ( str_contains( $content_lower, $ctx->focus_lower ) ) {
            return $this->pass( __( 'Focus Keyword appears in the content.', 'statute-seo' ) );
        }

        return $this->fail( __( 'Use Focus Keyword in the content.', 'statute-seo' ) );
    }
}
