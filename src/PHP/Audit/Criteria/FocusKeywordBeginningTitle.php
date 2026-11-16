<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

defined( 'ABSPATH' ) || exit;

/**
 * Checks whether the focus keyword starts within the first 20 characters of the title.
 *
 * @since 1.0.0
 */
final class FocusKeywordBeginningTitle extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'focus_keyword_beginning_title';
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
        return 6;
    }

    /**
     * Evaluate whether the focus keyword appears near the beginning of the title.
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
            return $this->info( __( 'Set a Focus Keyword.', 'statute-seo' ) );
        }

        // The keyword must start near the beginning; it may run past the first
        // 20 characters, since long-tail keywords are often longer than that.
        $position = mb_strpos( mb_strtolower( $ctx->seo_title ), $ctx->focus_lower );
        if ( false !== $position && $position < 20 ) {
            return $this->pass( __( 'Focus Keyword near the beginning of SEO title.', 'statute-seo' ) );
        }

        return $this->fail( __( 'Use the Focus Keyword near the beginning of SEO title.', 'statute-seo' ) );
    }
}
