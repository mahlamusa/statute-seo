<?php
/**
 * Writing run request validator.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Validates what the browser asks for when it starts a writing run.
 *
 * The same request starts a streamed run (ticket) and a background run (job),
 * so both routes read it through this class. It cleans every field, resolves
 * the voice profile and builds the voice text the run carries.
 *
 * @since 1.0.0
 */
class WritingRunRequest {

    /**
     * Quality tiers a run can use.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const TIERS = array( 'standard', 'premium' );

    /**
     * Most words a single run may generate.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_WORDS = 4000;

    /**
     * Words a run may generate when the request names no limit.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const DEFAULT_WORDS = 1000;

    /**
     * Largest input accepted, in bytes of JSON.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const INPUT_MAX_BYTES = 200000;

    /**
     * Pattern an action must match.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const ACTION_PATTERN = '/^[a-z][a-z.]{1,31}$/';

    /**
     * Pattern a language must match: `auto` or a code such as `en`, `pt-BR` or `en_US`.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const LANGUAGE_PATTERN = '/^(auto|[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})*)$/';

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
     * @param VoiceProfiles $voices Voice profile store.
     */
    public function __construct( VoiceProfiles $voices ) {
        $this->voices = $voices;
    }

    /**
     * Validate a run request.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $params Request parameters: action, tool, tier, language, max_words, post_id, voice_id, input.
     *
     * @return array{action: string, tool: string, tier: string, language: string, max_words: int, post_id: int, voice_id: string, input: array<string, mixed>, history_input: array<string, mixed>, voice: string}|WP_Error The clean run, or `invalid_run` (400), `voice_not_found` (404) or the error a `statute_seo_writing_run_input` callback returned.
     */
    public function clean( array $params ): array|WP_Error {
        $action = isset( $params['action'] ) && is_string( $params['action'] ) ? $params['action'] : '';
        if ( 1 !== preg_match( self::ACTION_PATTERN, $action ) ) {
            return $this->invalid( __( 'Choose what the AI should do.', 'statute-seo' ) );
        }

        $input = $params['input'] ?? null;
        if ( ! is_array( $input ) || array() === $input ) {
            return $this->invalid( __( 'Tell the AI what to write.', 'statute-seo' ) );
        }
        if ( strlen( (string) wp_json_encode( $input ) ) > self::INPUT_MAX_BYTES ) {
            return $this->invalid( __( 'That request is too long. Shorten it and try again.', 'statute-seo' ) );
        }

        /**
         * Filters the input of a writing run before it goes to Statute Cloud.
         *
         * A feature checks the input of its own action here, and may complete
         * it from data only the site has (a custom template's instructions,
         * for example). Return a WP_Error to refuse the run.
         *
         * @since 1.0.0
         *
         * @param array<string, mixed> $input  Run input from the browser.
         * @param string               $action Statute Cloud writing action.
         */
        $history_input = $input;
        $input         = apply_filters( 'statute_seo_writing_run_input', $input, $action );
        if ( is_wp_error( $input ) ) {
            return $input;
        }
        if ( ! is_array( $input ) || array() === $input ) {
            return $this->invalid( __( 'Tell the AI what to write.', 'statute-seo' ) );
        }

        $voice_id = isset( $params['voice_id'] ) && is_string( $params['voice_id'] ) ? $params['voice_id'] : '';
        $profile  = null;
        if ( '' !== $voice_id ) {
            $profile = $this->voices->get( $voice_id );
            if ( null === $profile ) {
                return new WP_Error( 'voice_not_found', __( 'That voice profile does not exist.', 'statute-seo' ), array( 'status' => 404 ) );
            }
        }

        $tier = isset( $params['tier'] ) && in_array( $params['tier'], self::TIERS, true ) ? $params['tier'] : 'standard';
        // Without a language the run follows the site language, which Statute Cloud's writing endpoints need as a code.
        $language = isset( $params['language'] ) && is_string( $params['language'] ) && 1 === preg_match( self::LANGUAGE_PATTERN, $params['language'] ) && 'auto' !== $params['language']
            ? $params['language']
            : substr( (string) get_locale(), 0, 2 );
        $words    = isset( $params['max_words'] ) && is_numeric( $params['max_words'] ) ? (int) $params['max_words'] : self::DEFAULT_WORDS;

        return array(
            'action'        => $action,
            'tool'          => isset( $params['tool'] ) && is_string( $params['tool'] ) ? substr( sanitize_key( $params['tool'] ), 0, 64 ) : '',
            'tier'          => $tier,
            'language'      => $language,
            'max_words'     => max( 1, min( self::MAX_WORDS, $words ) ),
            'post_id'       => isset( $params['post_id'] ) && is_numeric( $params['post_id'] ) ? max( 0, (int) $params['post_id'] ) : 0,
            'voice_id'      => null === $profile ? '' : $voice_id,
            'input'         => $input,
            // What the browser asked for: a background run keeps this in the history, as a streamed run does, so data the site added (such as a template's instructions) never reaches the history.
            'history_input' => $history_input,
            'voice'         => VoicePreferences::render( $profile ),
        );
    }

    /**
     * A 400 error for a request the AI cannot act on.
     *
     * @since 1.0.0
     *
     * @param string $message What to fix.
     *
     * @return WP_Error Error.
     */
    private function invalid( string $message ): WP_Error {
        return new WP_Error( 'invalid_run', $message, array( 'status' => 400 ) );
    }
}
