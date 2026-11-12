<?php
/**
 * AI writing preferences sent with every AI job.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use StatuteSeo\Settings;
use StatuteSeo\Utils\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the AI writing preferences saved on the AI page as Statute Cloud's `preferences` object.
 *
 * Every AI job request carries this object at its top level (once per batch,
 * never per entry). Each value is cut to the limits Statute Cloud accepts and
 * a value it would reject is left out, so a saved preference can never make a
 * request fail validation. Used by every AI job submission in
 * {@see ApiClient} and the bulk titles and descriptions client.
 *
 * @since 1.0.0
 */
class AiPreferences {

    /**
     * Longest tone Statute Cloud accepts, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const TONE_MAX = 32;

    /**
     * Longest language code Statute Cloud accepts, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const LANGUAGE_MAX = 16;

    /**
     * Longest target audience Statute Cloud accepts, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const AUDIENCE_MAX = 300;

    /**
     * Longest brand voice Statute Cloud accepts, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const BRAND_VOICE_MAX = 500;

    /**
     * Longest single term Statute Cloud accepts, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const TERM_MAX = 100;

    /**
     * Most terms to use Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const TERMS_USE_MAX = 10;

    /**
     * Most terms to avoid Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const TERMS_AVOID_MAX = 20;

    /**
     * Pattern a tone must match: a letter or digit, then letters, digits, spaces, underscores or hyphens.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const TONE_PATTERN = '/^[\p{L}\p{N}][\p{L}\p{N} _-]*$/u';

    /**
     * Pattern a language must match: `auto` or a code such as `en`, `pt-BR` or `en_US`.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const LANGUAGE_PATTERN = '/^(auto|[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})*)$/';

    /**
     * The saved preferences as the `preferences` object of an AI job request.
     *
     * @since 1.0.0
     *
     * @return array{tone?: string, language?: string, audience?: string, brand_voice?: string, terms_use?: string[], terms_avoid?: string[]} Preferences; a key is left out when its value is empty or not accepted.
     */
    public static function read(): array {
        $preferences = array(
            'tone'        => self::matching( self::text( Settings::get( 'content_ai', 'tone', '' ), self::TONE_MAX ), self::TONE_PATTERN ),
            'language'    => self::matching( self::text( Settings::get( 'content_ai', 'language', '' ), self::LANGUAGE_MAX ), self::LANGUAGE_PATTERN ),
            'audience'    => self::text( Settings::get( 'content_ai', 'audience', '' ), self::AUDIENCE_MAX ),
            'brand_voice' => self::text( Settings::get( 'content_ai', 'brand_voice', '' ), self::BRAND_VOICE_MAX ),
            'terms_use'   => self::terms( Settings::get( 'content_ai', 'required_terms', '' ), self::TERMS_USE_MAX ),
            'terms_avoid' => self::terms( Settings::get( 'content_ai', 'avoid_terms', '' ), self::TERMS_AVOID_MAX ),
        );

        return array_filter(
            $preferences,
            static function ( $value ): bool {
                return '' !== $value && array() !== $value;
            }
        );
    }

    /**
     * A saved text value, trimmed and cut to a length.
     *
     * @since 1.0.0
     *
     * @param mixed $value Saved value.
     * @param int   $max   Longest value allowed, in characters.
     *
     * @return string Value, or an empty string when it is not text.
     */
    private static function text( $value, int $max ): string {
        if ( ! is_scalar( $value ) ) {
            return '';
        }

        return trim( Sanitizer::truncate( trim( (string) $value ), $max ) );
    }

    /**
     * A value when it matches a pattern.
     *
     * @since 1.0.0
     *
     * @param string $value   Value.
     * @param string $pattern Regular expression the value must match.
     *
     * @return string Value, or an empty string when it does not match.
     */
    private static function matching( string $value, string $pattern ): string {
        return 1 === preg_match( $pattern, $value ) ? $value : '';
    }

    /**
     * A saved comma-separated list of terms as a list.
     *
     * @since 1.0.0
     *
     * @param mixed $value Saved comma-separated terms.
     * @param int   $limit Most terms kept.
     *
     * @return string[] Terms, each cut to the longest term allowed, without empties or duplicates.
     */
    private static function terms( $value, int $limit ): array {
        if ( ! is_scalar( $value ) ) {
            return array();
        }

        $terms = array();
        foreach ( explode( ',', (string) $value ) as $term ) {
            $term = self::text( $term, self::TERM_MAX );
            if ( '' !== $term ) {
                $terms[] = $term;
            }
        }

        return array_slice( array_values( array_unique( $terms ) ), 0, $limit );
    }
}
