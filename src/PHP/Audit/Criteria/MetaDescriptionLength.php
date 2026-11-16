<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

defined( 'ABSPATH' ) || exit;

/**
 * Checks that the meta description is within the optimal 120–160 character range.
 *
 * @since 1.0.0
 */
final class MetaDescriptionLength extends AbstractCriterion {

    /**
     * Shortest meta description, in characters, that passes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MIN_LENGTH = 120;

    /**
     * Longest meta description, in characters, that passes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_LENGTH = 160;

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'meta_description_length';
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
     * Evaluate whether the meta description length is within the recommended range.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        $length = mb_strlen( $ctx->meta_desc );

        if ( 0 === $length ) {
            return $this->fail( __( 'No meta description set. Write one between 120 and 160 characters.', 'statute-seo' ) );
        }

        if ( $length >= self::MIN_LENGTH && $length <= self::MAX_LENGTH ) {
            return $this->pass(
                sprintf(
                    /* translators: %d is the meta description length in characters */
                    __( 'Meta description is %d characters — ideal length.', 'statute-seo' ),
                    $length
                )
            );
        }

        if ( ( $length >= 50 && $length < self::MIN_LENGTH ) || ( $length > self::MAX_LENGTH && $length <= 200 ) ) {
            return $this->warning(
                sprintf(
                    /* translators: %d is the meta description length in characters */
                    __( 'Meta description is %d characters. Aim for 120–160 characters.', 'statute-seo' ),
                    $length
                )
            );
        }

        return $this->fail(
            sprintf(
                /* translators: %d is the meta description length in characters */
                __( 'Meta description is %d characters. Keep it between 120 and 160 characters.', 'statute-seo' ),
                $length
            )
        );
    }
}
