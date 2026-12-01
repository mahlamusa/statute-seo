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
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\PostJobClaims;
use StatuteSeo\Optimize\Blocks\ContentBlocks;
use StatuteSeo\Plugin;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the per-post optimize pipeline shared by single and bulk optimize.
 *
 * Single optimize audits the post afresh; bulk optimize reads each post's
 * stored audit instead, so a batch never runs the full audit inline. Both pick
 * the failing AI-fixable metrics and build the request; single optimize then
 * submits it directly, bulk collects many and submits them as one batch.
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
     * Error code for a request without any scope group.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NO_SCOPE = 'no_scope';

    /**
     * Error code for a post another request is still sending for optimization.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const IN_PROGRESS = 'in_progress';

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
     * @since 1.0.0
     *
     * @param WP_Post  $post   Post to optimize.
     * @param string[] $groups Scope groups the user chose.
     *
     * @return array<string, mixed>|WP_Error Request payload, or why the post is not sent.
     */
    public function prepare( WP_Post $post, array $groups ): array|WP_Error {
        $audit = ( new AuditEngine() )->run_quick_audit( (int) $post->ID );
        if ( ! empty( $audit['error'] ) ) {
            return new WP_Error( 'audit_failed', (string) $audit['error'] );
        }
        return $this->builder->build( $post, $audit, $groups );
    }

    /**
     * Build a post's optimize request from its stored audit, without auditing it.
     *
     * @since 1.0.0
     *
     * @param WP_Post  $post   Post to optimize.
     * @param string[] $groups Scope groups the user chose.
     *
     * @return array<string, mixed>|WP_Error|null Request payload, why the post is not sent, or null when the post
     *                                            has no stored audit yet.
     */
    public function prepare_stored( WP_Post $post, array $groups ): array|WP_Error|null {
        $audit = OptimizePreview::saved_audit( (int) $post->ID );
        return null === $audit ? null : $this->builder->build( $post, $audit, $groups );
    }

    /**
     * Queue a single-post optimize job.
     *
     * While an optimize job (single or bulk) is still running for the post,
     * that job is returned instead of paying for a second one. While another
     * request is still sending one, IN_PROGRESS is returned, so the post is
     * never sent twice.
     *
     * @since 1.0.0
     *
     * @param WP_Post  $post           Post to optimize.
     * @param string[] $groups         Scope groups the user chose.
     * @param bool     $featured_image Whether to set a missing featured image once the result is applied.
     *
     * @return JobReceipt|WP_Error Job receipt (the running job's when one exists), or an error (NO_SCOPE without groups,
     *         NOTHING_TO_OPTIMIZE, CONTENT_TOO_LONG, IN_PROGRESS or a cloud error).
     */
    public function queue_post( WP_Post $post, array $groups, bool $featured_image = false ): JobReceipt|WP_Error {
        if ( empty( $groups ) ) {
            return self::no_scope_error();
        }

        $claims = new PostJobClaims( 'optimize' );
        if ( ! $claims->claim( (int) $post->ID ) ) {
            $running = LatestPostJob::in_flight( (int) $post->ID, 'optimize' );

            return null !== $running
                ? new JobReceipt( $running['job_id'], 'queued', null )
                : new WP_Error( self::IN_PROGRESS, __( 'This post is already being sent for optimization. Wait a moment, then check its progress.', 'statute-seo' ), array( 'status' => 409 ) );
        }

        try {
            $payload = $this->prepare( $post, $groups );
            if ( is_wp_error( $payload ) ) {
                return $payload;
            }

            $job            = self::job_record( $post, $payload, $featured_image );
            $job['user_id'] = get_current_user_id();

            $receipt = Plugin::get_instance()->get_cloud_api()->optimize_post( $payload, $job );
            if ( ! is_wp_error( $receipt ) ) {
                OptimizeStatus::set( (int) $post->ID, OptimizeStatus::QUEUED );
            }
            return $receipt;
        } finally {
            $claims->release();
        }
    }

    /**
     * Fields kept on the pending job so the webhook result can be checked and applied safely.
     *
     * @since 1.0.0
     *
     * @param WP_Post              $post           Post being optimized.
     * @param array<string, mixed> $payload        Request sent for it.
     * @param bool                 $featured_image Whether to set a missing featured image once the result is applied.
     *
     * @return array{content_hash: string, site_post_ids: int[], set_featured_image: bool} Hash of the content the
     *         request was built from, the link targets that were offered, and the featured image option.
     */
    public static function job_record( WP_Post $post, array $payload, bool $featured_image ): array {
        $site_posts = isset( $payload['site_posts'] ) && is_array( $payload['site_posts'] ) ? $payload['site_posts'] : array();
        return array(
            'content_hash'       => ContentBlocks::hash( (string) $post->post_content ),
            'site_post_ids'      => array_map( 'intval', array_column( $site_posts, 'id' ) ),
            'set_featured_image' => $featured_image,
        );
    }

    /**
     * Error returned when no scope group was chosen.
     *
     * @since 1.0.0
     *
     * @return WP_Error Error with code NO_SCOPE.
     */
    public static function no_scope_error(): WP_Error {
        return new WP_Error( self::NO_SCOPE, __( 'Choose what to optimize first.', 'statute-seo' ) );
    }

    /**
     * User-facing message for an optimize error, including Statute Cloud's coded rejections.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from the optimize pipeline or the cloud request.
     *
     * @return string Translated message.
     */
    public static function error_message( WP_Error $error ): string {
        $data = $error->get_error_data();
        $code = is_array( $data ) && ! empty( $data['code'] ) ? (string) $data['code'] : (string) $error->get_error_code();

        switch ( $code ) {
            case self::CONTENT_TOO_LONG:
                return __( 'This post is too long to optimize with AI.', 'statute-seo' );
            case 'no_actionable_metrics':
                return __( 'Statute Cloud found nothing it can fix in the selected checks.', 'statute-seo' );
            case 'invalid_blocks':
                return __( 'Statute Cloud could not read the post content. Save the post and try again.', 'statute-seo' );
            default:
                return $error->get_error_message();
        }
    }
}
