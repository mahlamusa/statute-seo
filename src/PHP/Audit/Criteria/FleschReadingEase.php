<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;
use StatuteSeo\Audit\Locale\FleschCalculator;

/**
 * Calculates a Flesch-style reading ease score.
 *
 * Formula variants:
 * - en → Flesch–Kincaid Reading Ease
 * - es → Fernández–Huerta
 * - fr → Kandel–Moles
 * - de → Wiener Sachtextformel (inverted to 0–100)
 * - other → na (excluded from scoring)
 *
 * pass: ≥60 | warning: 30–59 | fail: <30
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class FleschReadingEase extends AbstractCriterion {

    /**
     * Flesch calculator.
     *
     * @var FleschCalculator
     */
    private FleschCalculator $calculator;

    /**
     * Build a FleschReadingEase criterion with an injected calculator.
     *
     * @since 1.0.0
     *
     * @param FleschCalculator|null $calculator Optional calculator (injected for testing).
     */
    public function __construct( ?FleschCalculator $calculator = null ) {
        $this->calculator = $calculator ?? new FleschCalculator();
    }

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'flesch_reading_ease';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'content_readability';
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
     * Evaluate the Flesch reading ease score for the post content.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( ! $this->calculator->supports( $ctx->lang ) ) {
            return $this->na_locale( $ctx->locale );
        }

        $score = $this->calculator->calculate( $ctx->content_text, $ctx->lang );
        if ( null === $score ) {
            return $this->info( __( 'Could not calculate reading ease score — content may be too short.', 'statute-seo' ) );
        }

        if ( $score >= 60 ) {
            return $this->pass(
                sprintf(
                    /* translators: %s is the Flesch reading ease score */
                    __( 'Reading ease score is %.0f — easy to read.', 'statute-seo' ),
                    $score
                )
            );
        }

        if ( $score >= 30 ) {
            return $this->warning(
                sprintf(
                    /* translators: %s is the Flesch reading ease score */
                    __( 'Reading ease score is %.0f — fairly difficult. Aim for 60+.', 'statute-seo' ),
                    $score
                )
            );
        }

        return $this->fail(
            sprintf(
                /* translators: %s is the Flesch reading ease score */
                __( 'Reading ease score is %.0f — very hard to read. Simplify your language.', 'statute-seo' ),
                $score
            )
        );
    }
}
