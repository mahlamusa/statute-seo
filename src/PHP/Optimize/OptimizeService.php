<?php
/**
 * Per-post optimize pipeline.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\Audit\AuditEngine;
use StatuteSeo\Cloud\JobReceipt;
use StatuteSeo\Optimize\Blocks\ContentBlocks;
use StatuteSeo\Plugin;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the per-post optimize pipeline shared by single and bulk optimize.
 *
 * Fixes the image checks it can without the AI, audits the post, picks its
 * failing AI-fixable metrics and builds the request;
 * single optimize then submits it directly, bulk collects many and submits them
 * as one batch.
 *
 * @since 1.0.0
 */
class OptimizeService {

    /**
     * Error code for a post with no failing AI-fixable metric.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NOTHING_TO_OPTIMIZE = 'nothing_to_optimize';

    /**
     * Error code for a post over Statute Cloud's content size limits.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CONTENT_TOO_LONG = 'content_too_long';

    /**
     * Request builder.
     *
     * @since 1.0.0
     *
     * @var OptimizeRequestBuilder
     */
    private OptimizeRequestBuilder $builder;

    /**
     * Constructor.
     *
     * @since 1.0.0
     */
    public function __construct() {
        $this->builder = new OptimizeRequestBuilder();
    }

    /**
     * Audit a post and build its optimize request.
     *
     * Sets a missing featured image from the content first.
     *
     * @since 1.0.0
     *
     * @param WP_Post       $post   Post to optimize.
     * @param string[]|null $groups Scope groups to limit metrics to, or null for every group.
     *
     * @return array<string, mixed>|WP_Error Request payload, or why the post is not sent.
     */
    public function prepare( WP_Post $post, ?array $groups = null ): array|WP_Error {
        // Image checks are fixed locally before the audit, so they never cost credits.
        ( new FeaturedImageFallback() )->apply( $post );

        $audit = ( new AuditEngine() )->run_quick_audit( (int) $post->ID );
        if ( ! empty( $audit['error'] ) ) {
            return new WP_Error( 'audit_failed', (string) $audit['error'] );
        }
        return $this->builder->build( $post, $audit, $groups );
    }

    /**
     * Queue a single-post optimize job.
     *
     * @since 1.0.0
     *
     * @param WP_Post       $post   Post to optimize.
     * @param string[]|null $groups Scope groups to limit metrics to, or null for every group.
     *
     * @return JobReceipt|WP_Error Job receipt, or an error (NOTHING_TO_OPTIMIZE, CONTENT_TOO_LONG or a cloud error).
     */
    public function queue_post( WP_Post $post, ?array $groups = null ): JobReceipt|WP_Error {
        $payload = $this->prepare( $post, $groups );
        if ( is_wp_error( $payload ) ) {
            return $payload;
        }

        return Plugin::get_instance()->get_cloud_api()->optimize_post( $payload, ContentBlocks::hash( (string) $post->post_content ) );
    }
}
