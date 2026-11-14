<?php
/**
 * Voice profile sanitizer.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Utils\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Cleans the fields of a voice profile to the limits Statute Cloud accepts.
 *
 * A profile is saved only in the shape this class returns, so a saved voice
 * can never make an AI request fail validation: the tone matches the pattern
 * Statute Cloud accepts, every term is cut to its limit and the lists keep
 * their maximum length. Used by {@see VoiceProfiles} for every create and update.
 *
 * @since 1.0.0
 */
class VoiceProfileSanitizer {

    /**
     * Longest profile name, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const NAME_MAX = 80;

    /**
     * Longest tone Statute Cloud accepts, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const TONE_MAX = 32;

    /**
     * Longest target audience Statute Cloud accepts, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const AUDIENCE_MAX = 300;

    /**
     * Longest style notes Statute Cloud accepts, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const STYLE_NOTES_MAX = 500;

    /**
     * Longest single term Statute Cloud accepts, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const TERM_MAX = 100;

    /**
     * Most words to use Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const WORDS_USE_MAX = 10;

    /**
     * Most words to avoid Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const WORDS_AVOID_MAX = 20;

    /**
     * Most words kept of the writing sample.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const SAMPLE_WORDS_MAX = 1500;

    /**
     * Reading levels a profile may have.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const READING_LEVELS = array( 'simple', 'general', 'expert' );

    /**
     * Pattern a tone must match: a letter or digit, then letters, digits, spaces, underscores or hyphens.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const TONE_PATTERN = '/^[\p{L}\p{N}][\p{L}\p{N} _-]*$/u';

    /**
     * Clean the editable fields of a profile.
     *
     * Leaves out the profile ID and the default flag, which
     * {@see VoiceProfiles} owns.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $fields Raw fields: name, tone, audience, style_notes, words_use, words_avoid, reading_level, sample.
     *
     * @return array{name: string, tone: string, audience: string, style_notes: string, words_use: string[], words_avoid: string[], reading_level: string, sample: string} Clean fields. A tone that does not match the pattern becomes an empty string.
     */
    public function clean( array $fields ): array {
        $tone  = $this->text( $fields['tone'] ?? '', self::TONE_MAX );
        $level = $this->text( $fields['reading_level'] ?? '', 16 );

        return array(
            'name'          => $this->text( $fields['name'] ?? '', self::NAME_MAX ),
            'tone'          => 1 === preg_match( self::TONE_PATTERN, $tone ) ? $tone : '',
            'audience'      => $this->text( $fields['audience'] ?? '', self::AUDIENCE_MAX ),
            'style_notes'   => $this->text( $fields['style_notes'] ?? '', self::STYLE_NOTES_MAX ),
            'words_use'     => $this->terms( $fields['words_use'] ?? array(), self::WORDS_USE_MAX ),
            'words_avoid'   => $this->terms( $fields['words_avoid'] ?? array(), self::WORDS_AVOID_MAX ),
            'reading_level' => in_array( $level, self::READING_LEVELS, true ) ? $level : 'general',
            'sample'        => $this->first_words( $this->multiline( $fields['sample'] ?? '' ), self::SAMPLE_WORDS_MAX ),
        );
    }

    /**
     * A single-line text value, trimmed and cut to a length.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw value.
     * @param int   $max   Longest value allowed, in characters.
     *
     * @return string Value, or an empty string when it is not text.
     */
    private function text( $value, int $max ): string {
        if ( ! is_scalar( $value ) ) {
            return '';
        }

        return trim( Sanitizer::truncate( sanitize_text_field( (string) $value ), $max ) );
    }

    /**
     * A multi-line text value, trimmed.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw value.
     *
     * @return string Value, or an empty string when it is not text.
     */
    private function multiline( $value ): string {
        return is_scalar( $value ) ? trim( sanitize_textarea_field( (string) $value ) ) : '';
    }

    /**
     * The first words of a text.
     *
     * A text within the limit is returned unchanged; a longer one is cut to
     * the limit and its whitespace collapses to single spaces.
     *
     * @since 1.0.0
     *
     * @param string $text  Text.
     * @param int    $limit Most words kept.
     *
     * @return string Text.
     */
    private function first_words( string $text, int $limit ): string {
        $words = preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY );

        return is_array( $words ) && count( $words ) > $limit ? implode( ' ', array_slice( $words, 0, $limit ) ) : $text;
    }

    /**
     * A list of terms, each cut to the longest term allowed, without empties or duplicates.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw list.
     * @param int   $limit Most terms kept.
     *
     * @return string[] Terms.
     */
    private function terms( $value, int $limit ): array {
        $terms = array();
        foreach ( is_array( $value ) ? $value : array() as $term ) {
            $term = $this->text( $term, self::TERM_MAX );
            if ( '' !== $term ) {
                $terms[] = $term;
            }
        }

        return array_slice( array_values( array_unique( $terms ) ), 0, $limit );
    }
}
