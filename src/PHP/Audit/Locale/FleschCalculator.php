<?php
namespace StatuteSeo\Audit\Locale;

/**
 * Per-locale Flesch readability score calculator.
 *
 * Formula variants:
 * - en  → Flesch–Kincaid Reading Ease
 * - es  → Fernández–Huerta
 * - fr  → Kandel–Moles
 * - de  → Wiener Sachtextformel (returns 0–20; converted to 0–100 for uniform comparison)
 * - other locales → returns null so the caller can mark the criterion `na`
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class FleschCalculator {

    /**
     * Supported language codes.
     *
     * @var string[]
     */
    private const SUPPORTED = array( 'en', 'es', 'fr', 'de' );

    /**
     * Whether the given language has a supported formula.
     *
     * @since 1.0.0
     *
     * @param string $lang Two-letter language code.
     *
     * @return bool True if a formula variant exists.
     */
    public function supports( string $lang ): bool {
        return in_array( $lang, self::SUPPORTED, true );
    }

    /**
     * Calculate a Flesch-style readability score for the given text and locale.
     *
     * Returns null for unsupported locales. The score range is 0–100 for all
     * supported variants; for German (Wiener Sachtextformel) the raw score is
     * inverted so higher = more readable, consistent with other variants.
     *
     * @since 1.0.0
     *
     * @param string $text Plain text (HTML stripped).
     * @param string $lang Two-letter language code.
     *
     * @return float|null Score 0–100 or null for unsupported locales.
     */
    public function calculate( string $text, string $lang ): ?float {
        if ( ! $this->supports( $lang ) ) {
            return null;
        }

        $sentences = $this->count_sentences( $text );
        $words     = $this->count_words( $text );
        $syllables = $this->count_syllables( $text, $lang );

        if ( 0 === $sentences || 0 === $words ) {
            return null;
        }

        $asl = $words / $sentences;     // Average sentence length.
        $asw = $syllables / $words;     // Average syllables per word.

        switch ( $lang ) {
            case 'en':
                return $this->clamp( 206.835 - ( 1.015 * $asl ) - ( 84.6 * $asw ) );

            case 'es':
                // Fernández–Huerta formula.
                return $this->clamp( 206.84 - ( 0.60 * $asl ) - ( 60.0 * $asw ) );

            case 'fr':
                // Kandel–Moles formula.
                return $this->clamp( 209.0 - ( 1.15 * $asl ) - ( 68.0 * $asw ) );

            case 'de':
                // Wiener Sachtextformel: raw score is a grade level (lower = easier).
                // Convert to 0–100 where 100 = easiest: score = 100 - (raw * 5).
                $wstf = ( 0.1935 * $asw * 100 ) + ( 0.1672 * $asl ) + ( 0.1297 * ( $syllables / $words * 100 ) ) - ( 0.0327 * ( $syllables / $words * 100 ) ) - 0.875;
                return $this->clamp( 100.0 - ( $wstf * 5.0 ) );
        }

        return null;
    }

    /**
     * Count sentences in plain text.
     *
     * @since 1.0.0
     *
     * @param string $text Plain text.
     *
     * @return int Number of sentences (minimum 1).
     */
    public function count_sentences( string $text ): int {
        $count = preg_match_all( '/[.!?]+(?:\s|$)/u', $text );
        return max( 1, (int) $count );
    }

    /**
     * Count words in plain text.
     *
     * @since 1.0.0
     *
     * @param string $text Plain text.
     *
     * @return int Word count.
     */
    public function count_words( string $text ): int {
        $words = preg_split( '/\s+/u', trim( $text ), -1, PREG_SPLIT_NO_EMPTY );
        return is_array( $words ) ? count( $words ) : 0;
    }

    /**
     * Estimate syllable count for a text string.
     *
     * Uses a locale-agnostic vowel-cluster heuristic: counts runs of vowels in
     * each word, with minimum 1 syllable per word.
     *
     * @since 1.0.0
     *
     * @param string $text Plain text.
     * @param string $lang Language code (unused for now; hook provided for extension).
     *
     * @return int Estimated syllable count.
     */
    public function count_syllables( string $text, string $lang ): int { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $lang reserved for future per-language syllable rules.
        unset( $lang );
        $words     = preg_split( '/\s+/u', trim( $text ), -1, PREG_SPLIT_NO_EMPTY );
        $syllables = 0;
        if ( ! is_array( $words ) ) {
            return 1;
        }
        foreach ( $words as $word ) {
            $word       = strtolower( (string) preg_replace( '/[^a-zàáâãäåæçèéêëìíîïðñòóôõöùúûüýþÿ]/ui', '', $word ) );
            $count      = preg_match_all( '/[aeiouàáâãäåæèéêëìíîïòóôõöùúûüý]+/ui', $word );
            $syllables += max( 1, (int) $count );
        }
        return max( 1, $syllables );
    }

    /**
     * Clamp a score to the 0–100 range.
     *
     * @since 1.0.0
     *
     * @param float $score Raw score.
     *
     * @return float Clamped score.
     */
    private function clamp( float $score ): float {
        return max( 0.0, min( 100.0, $score ) );
    }
}
