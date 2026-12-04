<?php
/**
 * Latest Statute Cloud job of each AI tool per post.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers the job submitted last for each AI tool of a post.
 *
 * Keeps the job ID and content hash in post meta, so a panel that opens
 * again can pick up a job that is still running, and an identical request
 * reuses that job instead of paying for a second one. A job counts as
 * running while its pending record exists; the record is forgotten when its
 * webhook arrives or expires, so a lost webhook never blocks a new request.
 * Used by the Content AI tools (meta, keywords, readability), internal
 * link suggestions, single and bulk AI optimize, which never send a second
 * paid optimize for a post while one is still running, the FAQ generator,
 * which never sends the same FAQ request twice while it runs, bulk image alt
 * text, which skips images whose alt text job is still running, and bulk
 * titles and descriptions, which skips posts whose job is still running.
 *
 * @since 1.0.0
 */
final class LatestPostJob {

    /**
     * Post-meta key prefix, followed by the job type.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const META_PREFIX = '_statute_seo_ai_job_';

    /**
     * Remember the job just submitted for a post and tool.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $type    Job type.
     * @param string $job_id  Job ID from the submission receipt.
     * @param string $hash    Content hash the job was submitted with.
     *
     * @return void
     */
    public static function remember( int $post_id, string $type, string $job_id, string $hash ): void {
        update_post_meta(
            $post_id,
            self::META_PREFIX . $type,
            array(
                'job_id' => $job_id,
                'hash'   => $hash,
            )
        );
    }

    /**
     * Forget the job remembered for a post and tool, when it is the given job.
     *
     * Used when Statute Cloud cancels a queued job, so the post can be sent
     * again at once. A newer job remembered since is kept.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $type    Job type.
     * @param string $job_id  Job ID that was cancelled.
     *
     * @return void
     */
    public static function forget( int $post_id, string $type, string $job_id ): void {
        if ( self::is_latest( $post_id, $type, $job_id ) ) {
            delete_post_meta( $post_id, self::META_PREFIX . $type );
        }
    }

    /**
     * Whether a job is the one submitted last for a post and tool.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $type    Job type.
     * @param string $job_id  Job ID.
     *
     * @return bool False when a newer job replaced it or none is remembered.
     */
    public static function is_latest( int $post_id, string $type, string $job_id ): bool {
        $latest = self::get( $post_id, $type );
        return null !== $latest && $latest['job_id'] === $job_id;
    }

    /**
     * The job submitted last for a post and tool, running or not.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $type    Job type.
     *
     * @return array{job_id: string, hash: string}|null Job, or null when none was submitted.
     */
    public static function get( int $post_id, string $type ): ?array {
        $row = get_post_meta( $post_id, self::META_PREFIX . $type, true );
        if ( ! is_array( $row ) || empty( $row['job_id'] ) || empty( $row['hash'] ) ) {
            return null;
        }
        return array(
            'job_id' => (string) $row['job_id'],
            'hash'   => (string) $row['hash'],
        );
    }

    /**
     * The job submitted last for a post and tool, while it still runs.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $type    Job type.
     *
     * @return array{job_id: string, hash: string}|null Job, or null when none is running.
     */
    public static function in_flight( int $post_id, string $type ): ?array {
        $latest = self::get( $post_id, $type );
        if ( null === $latest ) {
            return null;
        }

        $pending = PendingJobs::get( $latest['job_id'] );
        if ( null === $pending || (int) ( $pending['post_id'] ?? 0 ) !== $post_id || ( $pending['type'] ?? '' ) !== $type ) {
            return null;
        }
        return $latest;
    }
}
