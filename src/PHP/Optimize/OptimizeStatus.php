<?php
/**
 * Per-post optimize status.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\Cloud\ConnectionStamp;
use StatuteSeo\Cloud\PendingJobs;

defined( 'ABSPATH' ) || exit;

/**
 * Records the outcome of a post's latest AI optimize so the editor can show it.
 *
 * Written when the job is queued and when its webhook succeeds or fails; the
 * drawer's AI tab polls it after starting an optimize. A queued run older
 * than the pending-job lifetime, or queued before the site last disconnected
 * from Statute Cloud, is read as failed, because its result can no longer
 * arrive.
 *
 * @since 1.0.0
 */
final class OptimizeStatus {

    /**
     * Post meta key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const META_KEY = '_statute_seo_optimize_status';

    /**
     * Status while the job runs.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const QUEUED = 'queued';

    /**
     * Status after the result was applied.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const COMPLETED = 'completed';

    /**
     * Status after the job or its apply failed.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FAILED = 'failed';

    /**
     * Record a post's optimize status.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $status  QUEUED, COMPLETED or FAILED.
     * @param string $message Message to show: why it failed, or what a completed run could not apply.
     *
     * @return void
     */
    public static function set( int $post_id, string $status, string $message = '' ): void {
        if ( $post_id < 1 ) {
            return;
        }
        update_post_meta(
            $post_id,
            self::META_KEY,
            array(
                'status'     => $status,
                'message'    => $message,
                'at'         => time(),
                'connection' => ConnectionStamp::current(),
            )
        );
    }

    /**
     * Record a completed optimize whose content edits were dropped because the post changed.
     *
     * Keeps the Statute Cloud job ID, so a refund reported later for that job
     * is shown only on this run's status ({@see self::refunded()}).
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $job_id  Statute Cloud job ID of the result.
     *
     * @return void
     */
    public static function content_kept( int $post_id, string $job_id ): void {
        self::set( $post_id, self::COMPLETED, self::content_kept_message( 0 ) );
        $value = get_post_meta( $post_id, self::META_KEY, true );
        if ( is_array( $value ) ) {
            $value['job_id'] = $job_id;
            update_post_meta( $post_id, self::META_KEY, $value );
        }
    }

    /**
     * Add the credits Statute Cloud refunded for a job's dropped edits to the post's content-kept message.
     *
     * Only changes the status while it is still the completed run of that
     * job, so a newer run keeps its own status. The completion time is kept.
     *
     * @since 1.0.0
     *
     * @param int    $post_id  Post ID.
     * @param string $job_id   Statute Cloud job ID of the result.
     * @param int    $refunded Credits refunded.
     *
     * @return void
     */
    public static function refunded( int $post_id, string $job_id, int $refunded ): void {
        $value = get_post_meta( $post_id, self::META_KEY, true );
        if ( $refunded < 1 || '' === $job_id || ! is_array( $value ) || self::COMPLETED !== ( $value['status'] ?? '' ) || ( $value['job_id'] ?? '' ) !== $job_id ) {
            return;
        }
        $value['message'] = self::content_kept_message( $refunded );
        update_post_meta( $post_id, self::META_KEY, $value );
    }

    /**
     * Message for a completed optimize whose content edits were dropped because the post changed.
     *
     * Statute Cloud refunds the dropped content edits once the plugin reports
     * them, so the message says how many credits came back when that is known.
     *
     * @since 1.0.0
     *
     * @param int $refunded Credits Statute Cloud refunded for the dropped edits, 0 while unknown or when none were.
     *
     * @return string Translated message.
     */
    public static function content_kept_message( int $refunded ): string {
        $message = __( 'The post changed while the AI worked, so its content changes were not applied. Only the SEO title, description and keywords were updated. Run it again to improve the content.', 'statute-seo' );
        if ( $refunded < 1 ) {
            return $message;
        }

        /* translators: %s: number of credits refunded. */
        return $message . ' ' . sprintf( _n( '%s credit was refunded.', '%s credits were refunded.', $refunded, 'statute-seo' ), number_format_i18n( $refunded ) );
    }

    /**
     * Mark a post's queued optimize as cancelled.
     *
     * Used when a bulk batch is cancelled and the post's job will never send
     * a result. The run is recorded as failed with a cancel message, so an
     * editor watching it stops waiting. A post whose result already arrived
     * keeps its status.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return void
     */
    public static function cancel( int $post_id ): void {
        $value = get_post_meta( $post_id, self::META_KEY, true );
        if ( is_array( $value ) && self::QUEUED === ( $value['status'] ?? '' ) ) {
            self::set( $post_id, self::FAILED, __( 'The optimization was cancelled.', 'statute-seo' ) );
        }
    }

    /**
     * A post's latest optimize status.
     *
     * A queued run older than the pending-job lifetime, or queued before the
     * site last disconnected, is returned as failed with a message to run it
     * again, so the editor stops waiting for it.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array{status: string, message: string, at: int}|null Status, or null when the post was never optimized.
     */
    public static function get( int $post_id ): ?array {
        $value = get_post_meta( $post_id, self::META_KEY, true );
        if ( ! is_array( $value ) || empty( $value['status'] ) ) {
            return null;
        }
        $status = array(
            'status'  => (string) $value['status'],
            'message' => (string) ( $value['message'] ?? '' ),
            'at'      => (int) ( $value['at'] ?? 0 ),
        );
        if ( self::QUEUED !== $status['status'] ) {
            return $status;
        }
        if ( ! ConnectionStamp::matches( $value ) ) {
            $status['status']  = self::FAILED;
            $status['message'] = ConnectionStamp::disconnected_message();
        } elseif ( PendingJobs::outlived( $status['at'] ) ) {
            $status['status']  = self::FAILED;
            $status['message'] = __( 'No result arrived from Statute Cloud. Run it again.', 'statute-seo' );
        }
        return $status;
    }
}
