<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether keyword density is in the optimal 0.8–1.5% range.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class KeywordDensity extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'keyword_density';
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
        return 6;
    }

    /**
     * Evaluate keyword density in content.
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

        $word_count    = $ctx->word_count;
        $keyword_count = substr_count( mb_strtolower( $ctx->content_text ), $ctx->focus_lower );
        $density       = $word_count > 0 ? ( $keyword_count / $word_count ) * 100 : 0.0;

        if ( $density >= 0.8 && $density <= 1.5 ) {
            return $this->pass(
                sprintf(
                    /* translators: %s is the keyword density percentage */
                    __( 'Keyword Density is %.2f%%. Good.', 'statute-seo' ),
                    $density
                )
            );
        }

        if ( $density > 0 ) {
            return $this->warning(
                sprintf(
                    /* translators: %s is the keyword density percentage */
                    __( 'Keyword Density is %.2f%%. Aim for around 1%%.', 'statute-seo' ),
                    $density
                )
            );
        }

        return $this->fail( __( 'Keyword Density is 0. Aim for around 1% Keyword Density.', 'statute-seo' ) );
    }
}
