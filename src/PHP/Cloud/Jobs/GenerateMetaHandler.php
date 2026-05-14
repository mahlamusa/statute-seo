<?php
/**
 * Statute Cloud generate-meta job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

use StatuteSeo\Utils\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Handles completed AI meta-generation job callbacks from Statute Cloud (spec 049).
 *
 * Shapes the webhook payload into a list of candidate SEO titles and meta
 * descriptions. The base class persists the result keyed by the latest
 * content hash so subsequent identical requests hit the cache.
 *
 * @since 1.0.0 Added as part of spec 049 (Content AI Suggestions).
 */
final class GenerateMetaHandler extends AiCacheHandler {

    /**
     * Single per-post post-meta key used for storage.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_KEY = '_statute_seo_ai_cache_generate_meta';

    /**
     * Job-type slug shared with ApiClient and WebhookReceiver.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TYPE = 'generate_meta';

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
        $titles       = Sanitizer::string_list( $payload['titles'] ?? array(), 5 );
        $descriptions = Sanitizer::string_list( $payload['descriptions'] ?? array(), 5 );

        if ( empty( $titles ) && empty( $descriptions ) ) {
            return null;
        }

        return array(
            'titles'       => $titles,
            'descriptions' => $descriptions,
            'confidence'   => isset( $payload['confidence'] ) ? (float) $payload['confidence'] : null,
        );
    }
}
