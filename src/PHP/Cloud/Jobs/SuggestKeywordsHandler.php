<?php
/**
 * Statute Cloud suggest-keywords job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

use StatuteSeo\Utils\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Handles completed AI related-keyword suggestion callbacks from Statute Cloud (spec 049).
 *
 * Shapes the webhook payload into three buckets — semantically related terms,
 * LSI terms, and question-format phrases — and caches them per content hash.
 *
 * @since 1.0.0 Added as part of spec 049 (Content AI Suggestions).
 */
final class SuggestKeywordsHandler extends AiCacheHandler {

    /**
     * Single per-post post-meta key used for storage.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_KEY = '_statute_seo_ai_cache_suggest_keywords';

    /**
     * Job-type slug shared with ApiClient and WebhookReceiver.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TYPE = 'suggest_keywords';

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
        $related   = Sanitizer::string_list( $payload['related_keywords'] ?? array(), 20 );
        $lsi       = Sanitizer::string_list( $payload['lsi_keywords'] ?? array(), 20 );
        $questions = Sanitizer::string_list( $payload['questions'] ?? array(), 20 );

        if ( empty( $related ) && empty( $lsi ) && empty( $questions ) ) {
            return null;
        }

        return array(
            'related_keywords' => $related,
            'lsi_keywords'     => $lsi,
            'questions'        => $questions,
        );
    }
}
