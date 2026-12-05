<?php
/**
 * Statute Cloud job receipt value object.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable value object representing an async job receipt from Statute Cloud.
 *
 * Returned immediately by every ApiClient method that enqueues a job. The
 * actual result arrives later via webhook callback to WebhookReceiver.
 *
 * @since 1.0.0
 */
final class JobReceipt {

    /**
     * Unique job identifier on Statute Cloud.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public string $job_id;

    /**
     * Current job status (queued | processing | done | failed).
     *
     * @since 1.0.0
     *
     * @var string
     */
    public string $status;

    /**
     * Estimated seconds until the job completes and fires the callback.
     *
     * Null when the cloud does not provide an ETA.
     *
     * @since 1.0.0
     *
     * @var int|null
     */
    public ?int $eta_seconds;

    /**
     * Whether this is the receipt of a job already running, reused instead of sending a new one.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    public bool $reused = false;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param string   $job_id      Unique job identifier.
     * @param string   $status      Job status string.
     * @param int|null $eta_seconds Estimated seconds to completion, or null.
     */
    public function __construct( string $job_id, string $status, ?int $eta_seconds ) {
        $this->job_id      = $job_id;
        $this->status      = $status;
        $this->eta_seconds = $eta_seconds;
    }

    /**
     * The receipt of a queued job already running, reused instead of sending a new one.
     *
     * @since 1.0.0
     *
     * @param string $job_id Job identifier of the running job.
     *
     * @return self Receipt marked as reused.
     */
    public static function reused( string $job_id ): self {
        $receipt         = new self( $job_id, 'queued', null );
        $receipt->reused = true;

        return $receipt;
    }
}
