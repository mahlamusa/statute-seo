<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether the post slug is within the recommended 60-character limit.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class UrlLength extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'url_length';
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
     * Evaluate whether the slug is ≤60 characters.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        $length = mb_strlen( $ctx->slug );

        if ( $length <= 60 ) {
            return $this->pass(
                sprintf(
                    /* translators: %d is the URL length in characters */
                    __( 'URL is %d characters long. Kudos!', 'statute-seo' ),
                    $length
                )
            );
        }

        return $this->warning(
            sprintf(
                /* translators: %d is the URL length in characters */
                __( 'URL is %d characters long. Consider shortening.', 'statute-seo' ),
                $length
            )
        );
    }
}
