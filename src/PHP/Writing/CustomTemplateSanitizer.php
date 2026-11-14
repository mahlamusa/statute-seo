<?php
/**
 * Custom writing template validator.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Cleans and checks the fields of a custom writing template.
 *
 * A template has a name, a category, a description, up to ten form fields
 * (as read by {@see ToolFieldSchema}), instructions that refer to the
 * fields with `{field}` placeholders, a default voice and a default tier.
 * The instructions go to Statute Cloud as user content inside its fixed
 * system prompt, so they cannot change the safety and formatting rules.
 *
 * @since 1.0.0
 */
class CustomTemplateSanitizer {

    /**
     * Most form fields a template may have.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_FIELDS = 10;

    /**
     * Most characters a template field value may have; Statute Cloud accepts no more.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_VALUE_LENGTH = 10000;

    /**
     * Most characters of the instructions.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_INSTRUCTIONS = 4000;

    /**
     * Voice profile store.
     *
     * @since 1.0.0
     *
     * @var VoiceProfiles
     */
    private VoiceProfiles $voices;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param VoiceProfiles $voices Voice profile store, to check the default voice.
     */
    public function __construct( VoiceProfiles $voices ) {
        $this->voices = $voices;
    }

    /**
     * Clean a template.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $fields Raw template: name, category, description, fields, instructions, voice_id, tier.
     *
     * @return array{name: string, category: string, description: string, fields: array<int, array<string, mixed>>, instructions: string, voice_id: string, tier: string}|WP_Error The clean template, or `invalid_template` (400) saying what to fix.
     */
    public function clean( array $fields ): array|WP_Error {
        $name = isset( $fields['name'] ) && is_string( $fields['name'] ) ? mb_substr( sanitize_text_field( $fields['name'] ), 0, 100 ) : '';
        if ( '' === $name ) {
            return $this->invalid( __( 'Give the template a name.', 'statute-seo' ) );
        }

        $instructions = isset( $fields['instructions'] ) && is_string( $fields['instructions'] ) ? trim( sanitize_textarea_field( $fields['instructions'] ) ) : '';
        if ( '' === $instructions ) {
            return $this->invalid( __( 'Write the instructions for the AI.', 'statute-seo' ) );
        }
        if ( mb_strlen( $instructions ) > self::MAX_INSTRUCTIONS ) {
            /* translators: %d: most characters allowed */
            return $this->invalid( sprintf( __( 'Keep the instructions under %d characters.', 'statute-seo' ), self::MAX_INSTRUCTIONS ) );
        }

        $raw = isset( $fields['fields'] ) && is_array( $fields['fields'] ) ? $fields['fields'] : array();
        if ( count( $raw ) > self::MAX_FIELDS ) {
            /* translators: %d: most fields a template can have */
            return $this->invalid( sprintf( __( 'A template can have up to %d fields.', 'statute-seo' ), self::MAX_FIELDS ) );
        }
        foreach ( $raw as $field ) {
            if ( null === ToolFieldSchema::clean( $field ) ) {
                return $this->invalid( __( 'Each field needs a placeholder name that starts with a letter (letters, digits and underscores), and a choice field needs at least one choice.', 'statute-seo' ) );
            }
        }

        $form    = array_map(
            static function ( array $field ): array {
                $field['max_length'] = min( $field['max_length'], self::MAX_VALUE_LENGTH );
                return $field;
            },
            ToolFieldSchema::clean_all( $raw, self::MAX_FIELDS )
        );
        $unknown = array_diff( self::placeholders( $instructions ), array_column( $form, 'name' ) );
        if ( array() !== $unknown ) {
            /* translators: %s: placeholder such as {product} */
            return $this->invalid( sprintf( __( 'The instructions use %s, which is not one of the fields.', 'statute-seo' ), '{' . reset( $unknown ) . '}' ) );
        }

        $voice_id = isset( $fields['voice_id'] ) && is_string( $fields['voice_id'] ) ? $fields['voice_id'] : '';
        if ( '' !== $voice_id && ! $this->has_voice( $voice_id ) ) {
            return $this->invalid( __( 'That voice profile does not exist.', 'statute-seo' ) );
        }

        $category = isset( $fields['category'] ) && is_string( $fields['category'] ) ? substr( sanitize_key( $fields['category'] ), 0, 40 ) : '';

        return array(
            'name'         => $name,
            'category'     => '' === $category ? 'other' : $category,
            'description'  => isset( $fields['description'] ) && is_string( $fields['description'] ) ? mb_substr( sanitize_text_field( $fields['description'] ), 0, 300 ) : '',
            'fields'       => $form,
            'instructions' => $instructions,
            'voice_id'     => $voice_id,
            'tier'         => isset( $fields['tier'] ) && in_array( $fields['tier'], WritingRunRequest::TIERS, true ) ? $fields['tier'] : 'standard',
        );
    }

    /**
     * Whether the site has a voice profile.
     *
     * @since 1.0.0
     *
     * @param string $voice_id Voice profile ID.
     *
     * @return bool True when the profile exists.
     */
    public function has_voice( string $voice_id ): bool {
        return null !== $this->voices->get( $voice_id );
    }

    /**
     * The field names the instructions refer to.
     *
     * @since 1.0.0
     *
     * @param string $instructions Instructions.
     *
     * @return string[] Placeholder names, without braces, each once.
     */
    public static function placeholders( string $instructions ): array {
        preg_match_all( '/\{([a-z][a-z0-9_]*)\}/', $instructions, $matches );

        return array_values( array_unique( $matches[1] ) );
    }

    /**
     * A 400 error for a template to fix.
     *
     * @since 1.0.0
     *
     * @param string $message What to fix.
     *
     * @return WP_Error Error.
     */
    private function invalid( string $message ): WP_Error {
        return new WP_Error( 'invalid_template', $message, array( 'status' => 400 ) );
    }
}
