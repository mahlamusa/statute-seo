<?php
/**
 * Voice preferences for AI requests.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Utils\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the default voice profile into what the AI requests carry.
 *
 * Every AI job request carries the `preferences` object at its top level
 * (once per batch, never per entry): tone, language, audience, brand voice
 * and the words to use or avoid. It is built from the default voice profile,
 * so the existing AI tools (optimize, titles and descriptions, FAQ, keyword
 * research, content brief, image alt text, internal links) write in the voice
 * the site chose. A site without a profile gets a professional tone and
 * automatic language detection. The profile fields are already cut to the
 * limits Statute Cloud accepts ({@see VoiceProfileSanitizer}), so a saved
 * voice can never make a request fail validation. The reading level and the
 * writing sample are not sent on these jobs; writing requests carry the whole
 * profile as text ({@see self::render()}). Used by every AI job submission in the Statute Cloud API client,
 * the bulk titles and descriptions client and the content AI context.
 *
 * @since 1.0.0
 */
class VoicePreferences {

    /**
     * Longest voice text a writing request may carry, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const VOICE_MAX = 4000;

    /**
     * Tone of a site without a voice profile.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const DEFAULT_TONE = 'professional';

    /**
     * Reading level of a site without a voice profile.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const DEFAULT_READING_LEVEL = 'general';

    /**
     * Language value that lets Statute Cloud detect the language from the content.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const LANGUAGE_AUTO = 'auto';

    /**
     * The default voice as the `preferences` object of an AI job request.
     *
     * @since 1.0.0
     *
     * @return array{tone: string, language: string, audience?: string, brand_voice?: string, terms_use?: string[], terms_avoid?: string[]} Preferences; a key is left out when its value is empty.
     */
    public static function read(): array {
        return self::non_empty( self::fields( self::default_profile() ) );
    }

    /**
     * The default voice as the voice fields of the content AI context.
     *
     * @since 1.0.0
     *
     * @return array{tone: string, language: string, audience: string, reading_level: string, brand_voice: string, required_terms: string[], avoid_terms: string[]} Voice fields; empty strings and lists when the profile sets none.
     */
    public static function context(): array {
        $profile = self::default_profile();

        return array(
            'tone'           => self::tone_of( $profile ),
            'language'       => self::LANGUAGE_AUTO,
            'audience'       => (string) ( $profile['audience'] ?? '' ),
            'reading_level'  => (string) ( $profile['reading_level'] ?? self::DEFAULT_READING_LEVEL ),
            'brand_voice'    => (string) ( $profile['style_notes'] ?? '' ),
            'required_terms' => (array) ( $profile['words_use'] ?? array() ),
            'avoid_terms'    => (array) ( $profile['words_avoid'] ?? array() ),
        );
    }

    /**
     * The tone of the default voice.
     *
     * @since 1.0.0
     *
     * @return string Tone.
     */
    public static function tone(): string {
        return self::tone_of( self::default_profile() );
    }

    /**
     * A voice profile as the text a writing request carries.
     *
     * Statute Cloud's writing endpoints take the voice as one block of text
     * (at most {@see self::VOICE_MAX} characters) instead of the structured
     * `preferences` object the older AI jobs use. Every filled field becomes a
     * line; the writing sample goes last, so it is the part cut when the text
     * is too long.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed>|null $profile Voice profile, or null to use the default voice.
     *
     * @return string Voice text; an empty string when the profile sets nothing.
     */
    public static function render( ?array $profile ): string {
        $profile = $profile ?? self::default_profile();
        $lines   = array();
        if ( ! empty( $profile['tone'] ) ) {
            $lines[] = 'Tone: ' . $profile['tone'];
        }
        if ( ! empty( $profile['audience'] ) ) {
            $lines[] = 'Audience: ' . $profile['audience'];
        }
        if ( ! empty( $profile['style_notes'] ) ) {
            $lines[] = 'Style notes: ' . $profile['style_notes'];
        }
        if ( ! empty( $profile['reading_level'] ) ) {
            $lines[] = 'Reading level: ' . $profile['reading_level'];
        }
        if ( ! empty( $profile['words_use'] ) ) {
            $lines[] = 'Use these words where they fit: ' . implode( ', ', (array) $profile['words_use'] );
        }
        if ( ! empty( $profile['words_avoid'] ) ) {
            $lines[] = 'Never use these words: ' . implode( ', ', (array) $profile['words_avoid'] );
        }
        if ( ! empty( $profile['sample'] ) ) {
            $lines[] = "Writing sample to match:\n" . $profile['sample'];
        }

        return Sanitizer::truncate( implode( "\n", $lines ), self::VOICE_MAX );
    }

    /**
     * The default voice profile.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> The profile, or an empty array when the site has none.
     */
    private static function default_profile(): array {
        return ( new VoiceProfiles( new VoiceProfileSanitizer() ) )->get_default() ?? array();
    }

    /**
     * The tone of a profile.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $profile Voice profile, or an empty array.
     *
     * @return string Tone, or the default tone when the profile sets none.
     */
    private static function tone_of( array $profile ): string {
        $tone = (string) ( $profile['tone'] ?? '' );

        return '' !== $tone ? $tone : self::DEFAULT_TONE;
    }

    /**
     * The fields every request carries, from a profile.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $profile Voice profile, or an empty array.
     *
     * @return array<string, mixed> Tone, language, audience, brand voice and the terms to use and avoid.
     */
    private static function fields( array $profile ): array {
        return array(
            'tone'        => self::tone_of( $profile ),
            'language'    => self::LANGUAGE_AUTO,
            'audience'    => (string) ( $profile['audience'] ?? '' ),
            'brand_voice' => (string) ( $profile['style_notes'] ?? '' ),
            'terms_use'   => (array) ( $profile['words_use'] ?? array() ),
            'terms_avoid' => (array) ( $profile['words_avoid'] ?? array() ),
        );
    }

    /**
     * Preferences without the empty values.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $preferences Preferences.
     *
     * @return array<string, mixed> Preferences without empty strings and lists.
     */
    private static function non_empty( array $preferences ): array {
        return array_filter(
            $preferences,
            static function ( $value ): bool {
                return '' !== $value && array() !== $value;
            }
        );
    }
}
