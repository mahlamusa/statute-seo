<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether the SEO title contains a sentiment (positive or negative) word.
 *
 * Locale-dependent: returns na for unsupported locales.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class TitleSentiment extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'title_sentiment';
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
        return 2;
    }

    /**
     * Evaluate whether the title contains a sentiment word.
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

        $words = $this->load_locale_words( 'SentimentWords', $ctx->lang );
        $words = apply_filters( 'statute_seo_audit_sentiment_words_' . $ctx->lang, $words );

        foreach ( (array) $words as $word ) {
            if ( preg_match( '/\b' . preg_quote( (string) $word, '/' ) . '\b/iu', $ctx->seo_title ) ) {
                return $this->pass( __( 'Your title contains a positive or negative sentiment word.', 'statute-seo' ) );
            }
        }

        return $this->fail( __( "Your title doesn't contain a positive or a negative sentiment word.", 'statute-seo' ) );
    }
}
