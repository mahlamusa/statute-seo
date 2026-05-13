<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks what percentage of sentences contain a transition word.
 *
 * Locale-dependent: returns na for unsupported locales.
 * pass: ≥30% | warning: 20–29% | fail: <20%
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class TransitionWords extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'transition_words';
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
        return 3;
    }

    /**
     * Evaluate the percentage of sentences containing a transition word.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( ! $this->is_supported_lang( $ctx->lang ) ) {
            return $this->na_locale( $ctx->locale );
        }

        $words     = $this->load_locale_words( 'TransitionWords', $ctx->lang );
        $words     = apply_filters( 'statute_seo/audit/transition_words/' . $ctx->lang, $words );
        $sentences = preg_split( '/(?<=[.!?])\s+/u', trim( $ctx->content_text ), -1, PREG_SPLIT_NO_EMPTY );
        $sentences = is_array( $sentences ) ? $sentences : array();
        $total     = count( $sentences );

        if ( 0 === $total ) {
            return $this->warning( __( 'No sentences found to analyse.', 'statute-seo' ) );
        }

        $with_transition = 0;
        foreach ( $sentences as $sentence ) {
            $lower = mb_strtolower( $sentence );
            foreach ( (array) $words as $word ) {
                if ( str_contains( $lower, (string) $word ) ) {
                    ++$with_transition;
                    break;
                }
            }
        }

        $pct = ( $with_transition / $total ) * 100;

        if ( $pct >= 30 ) {
            return $this->pass(
                sprintf(
                    /* translators: %s is the percentage of sentences with transition words */
                    __( '%.0f%% of sentences contain a transition word — great!', 'statute-seo' ),
                    $pct
                )
            );
        }

        if ( $pct >= 20 ) {
            return $this->warning(
                sprintf(
                    /* translators: %s is the percentage of sentences with transition words */
                    __( '%.0f%% of sentences contain a transition word. Aim for at least 30%%.', 'statute-seo' ),
                    $pct
                )
            );
        }

        return $this->fail(
            sprintf(
                /* translators: %s is the percentage of sentences with transition words */
                __( 'Only %.0f%% of sentences contain a transition word. Aim for at least 30%%.', 'statute-seo' ),
                $pct
            )
        );
    }
}
