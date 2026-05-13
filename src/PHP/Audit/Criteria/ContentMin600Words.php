<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether the post content meets the 600-word minimum.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class ContentMin600Words extends AbstractCriterion {

    /**
     * Minimum word count threshold.
     *
     * @var int
     */
    private const MIN_WORDS = 600;

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'content_min_600_words';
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
        return 6;
    }

    /**
     * Evaluate whether the post content has at least 600 words.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        $count = $ctx->word_count;

        if ( $count >= self::MIN_WORDS ) {
            return $this->pass(
                sprintf(
                    /* translators: %d is the word count */
                    __( 'Content is %d words. Good length.', 'statute-seo' ),
                    $count
                )
            );
        }

        if ( $count >= (int) round( self::MIN_WORDS * 0.5 ) ) {
            return $this->warning(
                sprintf(
                    /* translators: %d is the word count */
                    __( 'Content is %d words. Consider using at least 600 words.', 'statute-seo' ),
                    $count
                )
            );
        }

        return $this->fail(
            sprintf(
                /* translators: %d is the word count */
                __( 'Content is %d words long. Consider using at least 600 words.', 'statute-seo' ),
                $count
            )
        );
    }
}
