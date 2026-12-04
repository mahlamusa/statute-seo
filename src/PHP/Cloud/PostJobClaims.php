<?php
/**
 * Per-post claims for submitting a paid Statute Cloud job.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Lets only one request at a time submit a job of one type for a post or image.
 *
 * {@see LatestPostJob::in_flight()} only knows a job once Statute Cloud has
 * answered, so two overlapping requests could both pass it and both pay for
 * the same work. A claim is an {@see OptionLock} named after the job type and
 * the post, taken before that check: a request that cannot take it, or finds
 * the job already running once it holds it, skips the post. The request keeps
 * its claims until the jobs are submitted and remembered, then releases them
 * all, whatever the outcome. A claim older than {@see self::STALE_AFTER} was
 * left by a request that died (out of memory or time), so a later request
 * takes it over.
 *
 * Used by bulk and single AI optimize, bulk image alt text and bulk titles and
 * descriptions, which the Posts list and Media Library bulk actions, the REST
 * routes and the AI agent abilities share. The FAQ generator and internal link
 * suggestions only hold the lock ({@see self::hold()}) and keep their own
 * running-job check, which compares the request.
 *
 * @since 1.0.0
 */
final class PostJobClaims {

    /**
     * Option name prefix, followed by the job type and the post ID.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PREFIX = 'statute_seo_post_job_claim_';

    /**
     * Seconds after which a claim counts as left behind by a request that died.
     *
     * Well above the longest submission: an alt text run starts batches for
     * its time budget, and the last one can upload for the upload timeout.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const STALE_AFTER = 5 * MINUTE_IN_SECONDS;

    /**
     * Job type the claims are for.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $type;

    /**
     * Tokens of the claims this request holds, keyed by post ID.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private array $tokens = array();

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param string $type Job type, as {@see LatestPostJob} remembers it.
     */
    public function __construct( string $type ) {
        $this->type = $type;
    }

    /**
     * Claim a post for a new job of the type.
     *
     * The lock is taken before the running-job check, and the post's cached
     * meta is dropped before it, so a job another request submitted and
     * released in between is always seen.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post or attachment ID.
     *
     * @return bool True when this request may submit the job; false while another request is submitting one or a
     *              job of the type still runs for the post.
     */
    public function claim( int $post_id ): bool {
        if ( ! $this->hold( $post_id ) ) {
            return false;
        }
        if ( null !== LatestPostJob::in_flight( $post_id, $this->type ) ) {
            $this->release_one( $post_id );
            return false;
        }

        return true;
    }

    /**
     * Hold a post's lock without the running-job check.
     *
     * For a service that decides itself whether a running job blocks a new
     * one, such as the FAQ generator and internal link suggestions, which
     * reuse a running job for the same request and send a changed or
     * repeated-on-purpose one. Holding the lock from that check until the
     * new job is remembered keeps two overlapping requests from both paying
     * for the same job. The post's cached meta is dropped once the lock is
     * held, so the check reads a job another request remembered meanwhile.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post or attachment ID.
     *
     * @return bool True when this request holds the lock; false while another request holds it.
     */
    public function hold( int $post_id ): bool {
        $token = OptionLock::acquire( $this->name( $post_id ), self::STALE_AFTER );
        if ( null === $token ) {
            return false;
        }
        // The post's meta may have been cached by this request before the lock, so read the job another request remembered meanwhile.
        wp_cache_delete( $post_id, 'post_meta' );
        $this->tokens[ $post_id ] = $token;

        return true;
    }

    /**
     * Release every claim this request holds.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function release(): void {
        foreach ( array_keys( $this->tokens ) as $post_id ) {
            $this->release_one( $post_id );
        }
    }

    /**
     * Release the claim this request holds on one post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post or attachment ID.
     *
     * @return void
     */
    private function release_one( int $post_id ): void {
        OptionLock::release( $this->name( $post_id ), $this->tokens[ $post_id ] );
        unset( $this->tokens[ $post_id ] );
    }

    /**
     * Option name of a post's claim.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post or attachment ID.
     *
     * @return string Name.
     */
    private function name( int $post_id ): string {
        return self::PREFIX . $this->type . '_' . $post_id;
    }
}
