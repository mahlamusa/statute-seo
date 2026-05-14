<?php
/**
 * Statute Cloud analyze-readability job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Handles completed AI readability-analysis callbacks from Statute Cloud (spec 049).
 *
 * Shapes the webhook payload into an overall score plus paragraph-level
 * findings (sentence length, passive voice, keyword placement) with optional
 * suggested rewrites. Results are cached per content hash by the base class.
 *
 * @since 1.0.0 Added as part of spec 049 (Content AI Suggestions).
 */
final class AnalyzeReadabilityHandler extends AiCacheHandler {

    /**
     * Single per-post post-meta key used for storage.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_KEY = '_statute_seo_ai_cache_analyze_readability';

    /**
     * Job-type slug shared with ApiClient and WebhookReceiver.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TYPE = 'analyze_readability';

    /**
     * Build the cache value from a webhook payload.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload Decoded webhook JSON body.
     *
     * @return array<string, mixed>|null Cache value, or null when the payload yields no usable result.
     */
    protected static function build_cache_value( array $payload ): ?array {
        $score      = isset( $payload['score'] ) ? max( 0, min( 100, (int) $payload['score'] ) ) : null;
        $paragraphs = self::sanitize_paragraphs( $payload['paragraphs'] ?? array() );
        $summary    = isset( $payload['summary'] ) ? sanitize_textarea_field( (string) $payload['summary'] ) : '';

        if ( null === $score && empty( $paragraphs ) && '' === $summary ) {
            return null;
        }

        return array(
            'score'      => $score,
            'paragraphs' => $paragraphs,
            'summary'    => $summary,
        );
    }

    /**
     * Sanitize a list of paragraph findings from the webhook payload.
     *
     * @since 1.0.0
     *
     * @param mixed $raw Raw payload value, expected to be an array of paragraph entries.
     *
     * @return array<int, array{index: int, issue: string, severity: string, excerpt: string, suggestion: string}>
     */
    private static function sanitize_paragraphs( $raw ): array {
        if ( ! is_array( $raw ) ) {
            return array();
        }

        $paragraphs = array();
        foreach ( $raw as $paragraph ) {
            if ( ! is_array( $paragraph ) ) {
                continue;
            }
            $paragraphs[] = array(
                'index'      => isset( $paragraph['index'] ) ? (int) $paragraph['index'] : 0,
                'issue'      => isset( $paragraph['issue'] ) ? sanitize_text_field( (string) $paragraph['issue'] ) : '',
                'severity'   => isset( $paragraph['severity'] ) ? sanitize_key( (string) $paragraph['severity'] ) : 'info',
                'excerpt'    => isset( $paragraph['excerpt'] ) ? sanitize_textarea_field( (string) $paragraph['excerpt'] ) : '',
                'suggestion' => isset( $paragraph['suggestion'] ) ? sanitize_textarea_field( (string) $paragraph['suggestion'] ) : '',
            );
        }
        return array_slice( $paragraphs, 0, 50 );
    }
}
