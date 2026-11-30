<?php
/**
 * Status of the jobs the AI fix abilities start.
 *
 * @package StatuteSeo\Abilities\CloudAi
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\CloudAi;

use StatuteSeo\Cloud\Jobs\ImageAltHandler;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\ImageAlt\ImageAltService;
use StatuteSeo\Optimize\BulkProgress;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The `get-job-status` resolvers of bulk titles and descriptions, bulk
 * Optimize and alt text jobs.
 *
 * A bulk batch is read from {@see BulkProgress}, the same progress the Posts
 * list banner shows, for the user who started it; that progress is dropped
 * once the batch outlives its pending jobs (about 12 hours) or the site
 * disconnects from Statute Cloud, while the job ID lives 7 days. An alt text run has no batch:
 * its job keeps the images the run sent to Statute Cloud, and each image
 * counts as done once it has alt text and as running while its Statute Cloud
 * job runs.
 *
 * @since 1.0.0
 */
class AiFixJobStatus {

    /**
     * Job type of a bulk titles and descriptions run.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META = 'bulk_meta';

    /**
     * Job type of a bulk Optimize run.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const OPTIMIZE = 'bulk_optimize';

    /**
     * Job type of an alt text run.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ALT_TEXT = 'alt_text';

    /**
     * Bulk batch progress.
     *
     * @since 1.0.0
     *
     * @var BulkProgress
     */
    private BulkProgress $progress;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param BulkProgress $progress Bulk batch progress.
     */
    public function __construct( BulkProgress $progress ) {
        $this->progress = $progress;
    }

    /**
     * Status of a bulk batch, from the progress of the user who started it.
     *
     * Each post is done once its result arrived: completed, content kept
     * (only its SEO fields changed), waiting for review (a titles and
     * descriptions field that had a value) or failed. The result lists the
     * done posts by outcome; a post still running is in none of the lists.
     *
     * @since 1.0.0
     *
     * @param array{job_id: string, type: string, ref: string, user_id: int, created_at: int} $job Job record; `ref` is the batch ID.
     *
     * @return array{status: string, progress: array{done: int, total: int}, result: array<string, int[]>}|WP_Error Status
     *         with the post IDs per outcome, or `job_not_found` saying the progress is no longer kept once the batch is not tracked.
     */
    public function batch( array $job ) {
        foreach ( $this->progress->statuses( $job['user_id'] ) as $batch ) {
            if ( $batch['batch_id'] !== $job['ref'] ) {
                continue;
            }

            $done = $batch['completed'] + $batch['content_kept'] + $batch['review'] + $batch['failed'];
            if ( $batch['cancelled'] ) {
                $status = 'cancelled';
            } elseif ( $batch['active'] ) {
                $status = $done > 0 ? 'running' : 'queued';
            } else {
                $status = $batch['failed'] === $batch['total'] ? 'failed' : 'complete';
            }

            $posts = array_fill_keys( array( BulkProgress::COMPLETED, BulkProgress::CONTENT_KEPT, BulkProgress::REVIEW, BulkProgress::FAILED ), array() );
            foreach ( $batch['post_statuses'] as $post_id => $outcome ) {
                if ( isset( $posts[ $outcome ] ) ) {
                    $posts[ $outcome ][] = (int) $post_id;
                }
            }

            return array(
                'status'   => $status,
                'progress' => array(
                    'done'  => $done,
                    'total' => $batch['total'],
                ),
                'result'   => $posts,
            );
        }

        // The job ID lives 7 days, the batch progress only as long as its pending jobs.
        return new WP_Error(
            'job_not_found',
            __( 'The progress of this run is no longer kept: it is kept for about 12 hours after the run starts, and is cleared when the site disconnects from Statute Cloud. Check the posts themselves for the result.', 'statute-seo' ),
            array( 'status' => 404 )
        );
    }

    /**
     * Status of an alt text run.
     *
     * The result lists the images that have alt text now and the done ones
     * that still have none; an image still running is in neither list.
     *
     * @since 1.0.0
     *
     * @param array{job_id: string, type: string, ref: string, user_id: int, created_at: int} $job Job record; `ref` lists the attachment IDs the run sent, comma separated.
     *
     * @return array{status: string, progress: array{done: int, total: int}, result: array{written: int[], without_alt: int[]}} Status with the attachment IDs per outcome.
     */
    public function alt_text( array $job ): array {
        $ids         = AiFixEstimates::ids( explode( ',', $job['ref'] ) );
        $written     = array();
        $without_alt = array();
        $running     = 0;
        foreach ( $ids as $id ) {
            if ( ImageAltService::has_alt( $id ) ) {
                $written[] = $id;
            } elseif ( null !== LatestPostJob::in_flight( $id, ImageAltHandler::TYPE ) ) {
                ++$running;
            } else {
                $without_alt[] = $id;
            }
        }

        if ( $running > 0 ) {
            $status = count( $written ) > 0 ? 'running' : 'queued';
        } else {
            $status = 0 === count( $written ) && count( $ids ) > 0 ? 'failed' : 'complete';
        }

        return array(
            'status'   => $status,
            'progress' => array(
                'done'  => count( $ids ) - $running,
                'total' => count( $ids ),
            ),
            'result'   => array(
                'written'     => $written,
                'without_alt' => $without_alt,
            ),
        );
    }
}
