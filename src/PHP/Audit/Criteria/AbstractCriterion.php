<?php
namespace StatuteSeo\Audit\Criteria;

use StatuteSeo\Audit\CriterionResult;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract base for criterion classes.
 *
 * Provides weight resolution via the statute_seo/audit/criterion_weights
 * filter and a factory method for building CriterionResult value objects.
 *
 * @since 1.0.0
 */
abstract class AbstractCriterion implements CriterionInterface {

    /**
     * Resolve this criterion's weight by merging the default with the filter.
     *
     * @since 1.0.0
     *
     * @return int Effective weight.
     */
    protected function weight(): int {
        $weights = apply_filters( 'statute_seo_audit_criterion_weights', array() );
        if ( is_array( $weights ) && isset( $weights[ $this->get_id() ] ) ) {
            return (int) $weights[ $this->get_id() ];
        }
        return $this->get_default_weight();
    }

    /**
     * Build a pass result.
     *
     * @since 1.0.0
     *
     * @param string $message Human-readable message.
     *
     * @return CriterionResult Result with status pass.
     */
    protected function pass( string $message ): CriterionResult {
        return new CriterionResult( $this->get_id(), $this->get_section(), 'pass', $message, $this->weight() );
    }

    /**
     * Build a warning result.
     *
     * @since 1.0.0
     *
     * @param string $message Human-readable message.
     *
     * @return CriterionResult Result with status warning.
     */
    protected function warning( string $message ): CriterionResult {
        return new CriterionResult( $this->get_id(), $this->get_section(), 'warning', $message, $this->weight() );
    }

    /**
     * Build a fail result.
     *
     * @since 1.0.0
     *
     * @param string $message Human-readable message.
     *
     * @return CriterionResult Result with status fail.
     */
    protected function fail( string $message ): CriterionResult {
        return new CriterionResult( $this->get_id(), $this->get_section(), 'fail', $message, $this->weight() );
    }

    /**
     * Build an info result (excluded from scoring).
     *
     * @since 1.0.0
     *
     * @param string $message Human-readable message.
     *
     * @return CriterionResult Result with status info.
     */
    protected function info( string $message ): CriterionResult {
        return new CriterionResult( $this->get_id(), $this->get_section(), 'info', $message, $this->weight() );
    }

    /**
     * Build the info result for images on other sites that were not requested.
     *
     * Adds where to turn on checking images on other sites to the sentence
     * saying what was not checked.
     *
     * @since 1.0.0
     *
     * @param string $not_checked Translated sentence saying what was not checked.
     *
     * @return CriterionResult Result with status info.
     */
    protected function not_checked_on_other_site( string $not_checked ): CriterionResult {
        return $this->info(
            $not_checked . ' ' . __( 'To check images on other sites, turn on Check links and images on other sites in Statute SEO > Settings > Broken Link Detection.', 'statute-seo' )
        );
    }

    /**
     * Build an na result (excluded from scoring, used for unsupported locales).
     *
     * @since 1.0.0
     *
     * @param string $message Human-readable message.
     *
     * @return CriterionResult Result with status na.
     */
    protected function na( string $message ): CriterionResult {
        return new CriterionResult( $this->get_id(), $this->get_section(), 'na', $message, $this->weight() );
    }

    /**
     * Return an na result with the standard "locale not supported" message.
     *
     * @since 1.0.0
     *
     * @param string $locale Full locale string (e.g. ja_JP).
     *
     * @return CriterionResult Result with status na.
     */
    protected function na_locale( string $locale ): CriterionResult {
        /* translators: %s is the locale string, e.g. ja_JP */
        return $this->na( sprintf( __( 'Heuristic not available for %s', 'statute-seo' ), $locale ) );
    }

    /**
     * Check whether the given language code is supported for locale-based heuristics.
     *
     * @since 1.0.0
     *
     * @param string $lang Two-letter language code.
     *
     * @return bool True if supported.
     */
    protected function is_supported_lang( string $lang ): bool {
        return in_array( $lang, array( 'en', 'es', 'fr', 'de', 'pt', 'it' ), true );
    }

    /**
     * Load a locale word list from the Locale sub-directory.
     *
     * @since 1.0.0
     *
     * @param string $type Word list type (PowerWords, SentimentWords, TransitionWords, PassiveVoicePatterns).
     * @param string $lang Two-letter language code.
     *
     * @return string[] Word list or empty array if not found.
     */
    protected function load_locale_words( string $type, string $lang ): array {
        $path = dirname( __DIR__ ) . '/Locale/' . $type . '/' . $lang . '.php';
        if ( ! file_exists( $path ) ) {
            return array();
        }
        $words = require $path;
        return is_array( $words ) ? $words : array();
    }
}
