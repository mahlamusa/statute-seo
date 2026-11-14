<?php
/**
 * AI run sanitizer.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Utils\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Cleans a finished run before it is saved to the history.
 *
 * A run comes from the browser (when a stream ends) or from the webhook of a
 * background job. The model output is untrusted HTML: it is cut to a size
 * limit and filtered like post content. The word and credit counts are kept
 * for display only; Statute Cloud's own count is what is billed.
 *
 * @since 1.0.0
 */
class RunSanitizer {

    /**
     * Run statuses.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const STATUSES = array( 'done', 'stopped', 'failed' );

    /**
     * Longest output kept, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const OUTPUT_MAX = 200000;

    /**
     * Most sources kept.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const SOURCES_MAX = 20;

    /**
     * Largest word or credit count kept.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const COUNT_MAX = 1000000;

    /**
     * Clean a run.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $run     Raw run: cloud_run_id, kind, tool, post_id, voice_id, language, tier, input, output, sources, words, credits, status.
     * @param int                  $user_id User the run belongs to.
     *
     * @return array{user_id: int, post_id: int, kind: string, tool: string, voice_id: string, language: string, tier: string, input: string, output: string, sources: string, words: int, credits: int, status: string, cloud_run_id: string} Row for {@see HistoryRepository::save()}; `input` and `sources` are JSON.
     */
    public function clean( array $run, int $user_id ): array {
        $kind     = isset( $run['kind'] ) && in_array( $run['kind'], RunKinds::ALL, true ) ? $run['kind'] : 'tool';
        $status   = isset( $run['status'] ) && in_array( $run['status'], self::STATUSES, true ) ? $run['status'] : 'done';
        $tier     = isset( $run['tier'] ) && in_array( $run['tier'], WritingRunRequest::TIERS, true ) ? $run['tier'] : 'standard';
        $language = isset( $run['language'] ) && is_string( $run['language'] ) && 1 === preg_match( WritingRunRequest::LANGUAGE_PATTERN, $run['language'] )
            ? $run['language']
            : VoicePreferences::LANGUAGE_AUTO;
        $output   = isset( $run['output'] ) && is_string( $run['output'] ) ? $run['output'] : '';

        return array(
            'user_id'      => $user_id,
            'post_id'      => isset( $run['post_id'] ) && is_numeric( $run['post_id'] ) ? max( 0, (int) $run['post_id'] ) : 0,
            'kind'         => $kind,
            'tool'         => strtolower( $this->key( $run['tool'] ?? '', 64 ) ),
            'voice_id'     => $this->key( $run['voice_id'] ?? '', 64 ),
            'language'     => $language,
            'tier'         => $tier,
            'input'        => $this->input( $run['input'] ?? array() ),
            'output'       => wp_kses_post( Sanitizer::truncate( $output, self::OUTPUT_MAX ) ),
            'sources'      => (string) wp_json_encode( $this->sources( $run['sources'] ?? array() ) ),
            'words'        => $this->count( $run['words'] ?? 0 ),
            'credits'      => $this->count( $run['credits'] ?? 0 ),
            'status'       => $status,
            'cloud_run_id' => $this->key( $run['cloud_run_id'] ?? '', 64 ),
        );
    }

    /**
     * The input of a run as JSON, or an empty object when it is not a list of fields or is too large.
     *
     * @since 1.0.0
     *
     * @param mixed $input Raw input.
     *
     * @return string JSON.
     */
    private function input( $input ): string {
        $json = is_array( $input ) ? (string) wp_json_encode( $input ) : '';

        return '' === $json || strlen( $json ) > WritingRunRequest::INPUT_MAX_BYTES ? '{}' : $json;
    }

    /**
     * An identifier: letters, digits, underscores and hyphens, cut to a length.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw value.
     * @param int   $max   Longest value, in characters.
     *
     * @return string Identifier, or an empty string.
     */
    private function key( $value, int $max ): string {
        return is_string( $value ) ? substr( (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $value ), 0, $max ) : '';
    }

    /**
     * A word or credit count.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw value.
     *
     * @return int Count between zero and the largest count kept.
     */
    private function count( $value ): int {
        return is_numeric( $value ) ? max( 0, min( self::COUNT_MAX, (int) $value ) ) : 0;
    }

    /**
     * The sources a run was written from.
     *
     * @since 1.0.0
     *
     * @param mixed $sources Raw list of `{ url, title }`.
     *
     * @return array<int, array{url: string, title: string}> Sources with a valid http(s) URL.
     */
    private function sources( $sources ): array {
        $clean = array();
        foreach ( is_array( $sources ) ? $sources : array() as $source ) {
            $url = is_array( $source ) && isset( $source['url'] ) && is_string( $source['url'] ) ? esc_url_raw( $source['url'], array( 'http', 'https' ) ) : '';
            if ( '' === $url ) {
                continue;
            }
            $clean[] = array(
                'url'   => $url,
                'title' => isset( $source['title'] ) && is_string( $source['title'] ) ? Sanitizer::truncate( sanitize_text_field( $source['title'] ), 200 ) : '',
            );
        }

        return array_slice( $clean, 0, self::SOURCES_MAX );
    }
}
