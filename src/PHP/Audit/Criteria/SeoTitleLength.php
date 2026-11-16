<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

defined( 'ABSPATH' ) || exit;

/**
 * Checks that the SEO title is within the optimal 50–60 character range.
 *
 * @since 1.0.0
 */
final class SeoTitleLength extends AbstractCriterion {

    /**
     * Shortest SEO title, in characters, that passes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MIN_LENGTH = 50;

    /**
     * Longest SEO title, in characters, that passes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_LENGTH = 60;

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'seo_title_length';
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
        return 7;
    }

    /**
     * Evaluate whether the SEO title length is within the recommended range.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        $length = mb_strlen( $ctx->seo_title );

        if ( $length >= self::MIN_LENGTH && $length <= self::MAX_LENGTH ) {
            return $this->pass(
                sprintf(
                    /* translators: %d is the title length in characters */
                    __( 'SEO title is %d characters — ideal length.', 'statute-seo' ),
                    $length
                )
            );
        }

        if ( ( $length >= 30 && $length < self::MIN_LENGTH ) || ( $length > self::MAX_LENGTH && $length <= 70 ) ) {
            return $this->warning(
                sprintf(
                    /* translators: %d is the title length in characters */
                    __( 'SEO title is %d characters. Aim for 50–60 characters.', 'statute-seo' ),
                    $length
                )
            );
        }

        return $this->fail(
            sprintf(
                /* translators: %d is the title length in characters */
                __( 'SEO title is %d characters. Keep it between 50 and 60 characters.', 'statute-seo' ),
                $length
            )
        );
    }
}
