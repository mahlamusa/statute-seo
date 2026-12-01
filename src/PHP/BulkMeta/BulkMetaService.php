<?php
/**
 * Bulk titles and descriptions orchestration.
 *
 * @package StatuteSeo\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\BulkMeta;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\BatchReceipt;
use StatuteSeo\Cloud\MetaBatchClient;
use StatuteSeo\Cloud\Jobs\BulkMetaHandler;
use StatuteSeo\Cloud\OptionLock;
use StatuteSeo\Cloud\PostJobClaims;
use StatuteSeo\Optimize\BulkProgress;
use StatuteSeo\Plugin;
use StatuteSeo\Utils\PostTypeLabels;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Queues a Statute Cloud batch that writes SEO titles and meta descriptions.
 *
 * Shared by the Posts list bulk action, the AI page tool, the AI agent
 * ability and the generate on publish setting: selects the fields each post
 * needs, builds the batch and submits it. A run a user starts goes through
 * {@see self::start()}, which also records the batch progress; a run started
 * by publishing a post calls {@see self::queue()}, since it is not shown as a
 * progress banner.
 *
 * A run holds an {@see OptionLock} for its user and selection from the post
 * selection until the batch is recorded, so a double click on the confirm
 * button queues and charges one batch: the second request either finds the
 * lock held or, once the first is recorded, finds its posts still running.
 * Each post sent is also claimed on its own ({@see PostJobClaims}), so runs
 * with overlapping selections, or by two users, never send a post twice.
 *
 * There is no undo, by design: an empty field is filled as soon as its result
 * arrives, so nothing is lost, and a field that already has a value changes
 * only when the user accepts the suggestion on the review screen, after
 * seeing both values. The replaced value is not kept.
 *
 * @since 1.0.0
 */
class BulkMetaService {

    /**
     * Option name prefix of the queue lock, followed by the md5 of the user and selection.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const LOCK_PREFIX = 'statute_seo_bulk_meta_lock_';

    /**
     * Seconds after which a queue lock counts as left behind by a request that died.
     *
     * Well above the batch submission timeout plus the post selection.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const LOCK_STALE_AFTER = 2 * MINUTE_IN_SECONDS;

    /**
     * Statute Cloud client, or null to use the plugin's.
     *
     * @since 1.0.0
     *
     * @var ApiClient|null
     */
    private ?ApiClient $api_client;

    /**
     * Post and field selector.
     *
     * @since 1.0.0
     *
     * @var BulkMetaSelector
     */
    private BulkMetaSelector $selector;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient|null        $api_client Statute Cloud client; defaults to the plugin's.
     * @param BulkMetaSelector|null $selector   Post and field selector; defaults to a new one.
     */
    public function __construct( ?ApiClient $api_client = null, ?BulkMetaSelector $selector = null ) {
        $this->api_client = $api_client;
        $this->selector   = $selector ?? new BulkMetaSelector();
    }

    /**
     * Queue a batch and record its progress for the user.
     *
     * The run a user starts from the Posts list, the AI page or an AI agent:
     * {@see self::queue()}, then the batch is added to the user's progress
     * banner and bulk status ({@see BulkProgress}).
     *
     * @since 1.0.0
     *
     * @param int[]    $post_ids Candidate post IDs.
     * @param int      $user_id  User the batch runs for.
     * @param string[] $fields   Field keys to fill.
     * @param string   $mode     {@see BulkMetaFields::MODE_EMPTY} or {@see BulkMetaFields::MODE_FAILING}.
     *
     * @return array{receipt: BatchReceipt, queued: int, skipped: int, in_progress: int, not_audited: int}|WP_Error Receipt
     *         and counts as described on {@see self::queue()}, or error.
     */
    public function start( array $post_ids, int $user_id, array $fields, string $mode ): array|WP_Error {
        return $this->start_with_outcomes( $post_ids, $user_id, $fields, $mode )['result'];
    }

    /**
     * Start a batch as {@see self::start()} does, and name the outcome of each post.
     *
     * The outcome of a post is `queued`, or why it was not: `not_editable`
     * (missing, of a post type Statute SEO does not track or not editable by
     * the user), `nothing_to_fix` (nothing to fill, no text or password
     * protected), `in_progress`, `not_audited` (no stored audit yet, so its
     * filled-in fields were not checked; an audit was queued) or `failed`
     * (the cloud took no job for it). A run refused before the posts were
     * read names none.
     *
     * @since 1.0.0
     *
     * @param int[]    $post_ids Candidate post IDs.
     * @param int      $user_id  User the batch runs for.
     * @param string[] $fields   Field keys to fill.
     * @param string   $mode     {@see BulkMetaFields::MODE_EMPTY} or {@see BulkMetaFields::MODE_FAILING}.
     *
     * @return array{result: array{receipt: BatchReceipt, queued: int, skipped: int, in_progress: int, not_audited: int}|WP_Error, outcomes: array<int, string>}
     *         What {@see self::start()} returns, and the outcome by post ID in the order the posts were named.
     */
    public function start_with_outcomes( array $post_ids, int $user_id, array $fields, string $mode ): array {
        $run = $this->queue_with_outcomes( $post_ids, $user_id, $fields, $mode );
        if ( ! is_wp_error( $run['result'] ) ) {
            ( new BulkProgress() )->start( $user_id, $run['result']['receipt'], BulkProgress::KIND_META );
        }

        return $run;
    }

    /**
     * Queue a batch for the posts that need any of the chosen fields.
     *
     * @since 1.0.0
     *
     * @param int[]    $post_ids Candidate post IDs.
     * @param int      $user_id  User the batch runs for.
     * @param string[] $fields   Field keys to fill.
     * @param string   $mode     {@see BulkMetaFields::MODE_EMPTY} or {@see BulkMetaFields::MODE_FAILING}.
     *
     * @return array{receipt: BatchReceipt, queued: int, skipped: int, in_progress: int, not_audited: int}|WP_Error Receipt
     *         and counts (skipped: not editable, nothing to fill, no text or password protected; in_progress: a titles
     *         and descriptions job is still running; not_audited: no stored audit yet, so filled-in fields were not
     *         checked and a background audit was queued), or error.
     */
    public function queue( array $post_ids, int $user_id, array $fields, string $mode ): array|WP_Error {
        return $this->queue_with_outcomes( $post_ids, $user_id, $fields, $mode )['result'];
    }

    /**
     * Queue a batch as {@see self::queue()} does, and name the outcome of each post.
     *
     * @since 1.0.0
     *
     * @param int[]    $post_ids Candidate post IDs.
     * @param int      $user_id  User the batch runs for.
     * @param string[] $fields   Field keys to fill.
     * @param string   $mode     {@see BulkMetaFields::MODE_EMPTY} or {@see BulkMetaFields::MODE_FAILING}.
     *
     * @return array{result: array{receipt: BatchReceipt, queued: int, skipped: int, in_progress: int, not_audited: int}|WP_Error, outcomes: array<int, string>}
     *         What {@see self::queue()} returns, and the outcomes described on {@see self::start_with_outcomes()}.
     */
    public function queue_with_outcomes( array $post_ids, int $user_id, array $fields, string $mode ): array {
        $fields = BulkMetaFields::sanitize( $fields );
        if ( empty( $fields ) ) {
            return self::refused( new WP_Error( 'no_fields', __( 'Choose the SEO title, the meta description or both.', 'statute-seo' ), array( 'status' => 400 ) ) );
        }

        $api_client = $this->api_client ?? Plugin::get_instance()->get_cloud_api();
        if ( $api_client->is_cloud_unreachable() ) {
            return self::refused( ApiClient::unreachable_error() );
        }

        $lock_name = self::LOCK_PREFIX . md5( (string) wp_json_encode( array( $user_id, self::selection( $post_ids ), $fields, $mode ) ) );
        $lock      = OptionLock::acquire( $lock_name, self::LOCK_STALE_AFTER );
        if ( null === $lock ) {
            $count = count( self::selection( $post_ids ) );

            return self::refused(
                new WP_Error(
                    'bulk_meta_busy',
                    sprintf(
                        /* translators: %s: post type label of the selected items, such as Post or Articles. */
                        _n( 'This %s is already being queued. Wait a moment, then check the progress or the review list.', 'These %s are already being queued. Wait a moment, then check the progress or the review list.', $count, 'statute-seo' ),
                        self::selection_label( $post_ids )
                    ),
                    array( 'status' => 409 )
                )
            );
        }

        $claims = new PostJobClaims( BulkMetaHandler::TYPE );
        try {
            return $this->queue_selection( $api_client, $post_ids, $user_id, $fields, $mode, $claims );
        } finally {
            $claims->release();
            OptionLock::release( $lock_name, $lock );
        }
    }

    /**
     * Select the posts and submit their batch, while the caller holds the queue lock.
     *
     * Each selected post is claimed before it is sent; a post another run is
     * still sending is reported as in progress. The caller releases the claims.
     *
     * @since 1.0.0
     *
     * @param ApiClient     $api_client Statute Cloud client.
     * @param int[]         $post_ids   Candidate post IDs.
     * @param int           $user_id    User the batch runs for.
     * @param string[]      $fields     Sanitized field keys to fill.
     * @param string        $mode       Selection mode.
     * @param PostJobClaims $claims     Claims of the run, taken here for the posts sent.
     *
     * @return array{result: array{receipt: BatchReceipt, queued: int, skipped: int, in_progress: int, not_audited: int}|WP_Error, outcomes: array<int, string>}
     *         Receipt and counts as described on {@see self::queue()}, or error, and the outcome by post ID.
     */
    private function queue_selection( ApiClient $api_client, array $post_ids, int $user_id, array $fields, string $mode, PostJobClaims $claims ): array {
        $builder = new BulkMetaRequestBuilder();
        $posts   = array();
        $needed  = array();
        $busy    = array();
        foreach ( $this->selector->select( $post_ids, $fields, $mode ) as $post_id => $post_fields ) {
            $post  = get_post( $post_id );
            $entry = $post instanceof WP_Post ? $builder->build( $post ) : null;
            if ( null === $entry ) {
                continue;
            }
            // The selector skipped posts whose job runs; another run may still be sending this one.
            if ( ! $claims->claim( $post_id ) ) {
                $busy[ $post_id ] = true;
                continue;
            }
            $posts[]            = $entry;
            $needed[ $post_id ] = $post_fields;
        }

        $candidates  = array_unique( array_map( 'intval', $post_ids ) );
        $in_progress = 0;
        $outcomes    = array();
        foreach ( $candidates as $post_id ) {
            if ( isset( $needed[ $post_id ] ) ) {
                // Until the cloud answers; a post it does not take a job for stays failed.
                $outcomes[ $post_id ] = 'failed';
            } elseif ( isset( $busy[ $post_id ] ) ) {
                ++$in_progress;
                $outcomes[ $post_id ] = 'in_progress';
            } elseif ( current_user_can( 'edit_post', $post_id ) && $this->selector->in_flight( $post_id ) ) {
                // A post the user cannot edit is skipped, as in the selector, even while its job runs.
                ++$in_progress;
                $outcomes[ $post_id ] = 'in_progress';
            } elseif ( in_array( $post_id, $this->selector->not_audited(), true ) ) {
                $outcomes[ $post_id ] = 'not_audited';
            } else {
                // A missing or untracked ID reads like one the user cannot edit, so the outcome never tells whether it exists.
                $outcomes[ $post_id ] = $this->selector->selectable( $post_id ) ? 'nothing_to_fix' : 'not_editable';
            }
        }

        $not_audited = count( $this->selector->not_audited() );

        if ( empty( $posts ) ) {
            return array(
                'result'   => self::nothing_to_queue( $candidates, $not_audited, $in_progress ),
                'outcomes' => $outcomes,
            );
        }

        $receipt = ( new MetaBatchClient( $api_client ) )->submit( $posts, $needed, $user_id );
        if ( is_wp_error( $receipt ) ) {
            return array(
                'result'   => $receipt,
                'outcomes' => $outcomes,
            );
        }

        foreach ( array_keys( $receipt->jobs ) as $queued_id ) {
            $outcomes[ (int) $queued_id ] = 'queued';
        }

        $queued = count( $receipt->jobs );
        // A post queued for its empty fields is counted as queued, not as waiting for its audit.
        $waiting = count( array_diff( $this->selector->not_audited(), array_keys( $receipt->jobs ), array_keys( $busy ) ) );
        return array(
            'result'   => array(
                'receipt'     => $receipt,
                'queued'      => $queued,
                'skipped'     => max( 0, count( $candidates ) - $queued - $in_progress - $waiting ),
                'in_progress' => $in_progress,
                'not_audited' => $not_audited,
            ),
            'outcomes' => $outcomes,
        );
    }

    /**
     * The refusal of a run with no post to send, saying why.
     *
     * @since 1.0.0
     *
     * @param int[] $candidates  Candidate post IDs, without duplicates.
     * @param int   $not_audited Posts with no stored audit yet.
     * @param int   $in_progress Posts whose titles and descriptions are already being written.
     *
     * @return WP_Error `no_valid_posts`.
     */
    private static function nothing_to_queue( array $candidates, int $not_audited, int $in_progress ): WP_Error {
        $count = count( $candidates );
        $label = self::selection_label( $candidates );
        if ( $not_audited > 0 ) {
            return new WP_Error(
                'no_valid_posts',
                sprintf(
                    /* translators: %s: post type label of the selected items, such as Post or Articles. */
                    _n( 'Nothing to generate yet: the selected %s has no SEO audit yet. An audit is now running for it in the background; try again in a few minutes.', 'Nothing to generate yet: the selected %s have no SEO audit yet. An audit is now running for them in the background; try again in a few minutes.', $count, 'statute-seo' ),
                    $label
                ),
                array( 'status' => 400 )
            );
        }
        if ( $in_progress > 0 ) {
            return new WP_Error(
                'no_valid_posts',
                sprintf(
                    /* translators: %s: post type label of the selected items, such as Post or Articles. */
                    _n( 'Nothing to generate: the selected %s already has its title and description being written, or already has the chosen fields.', 'Nothing to generate: the selected %s already have titles and descriptions being written, or already have the chosen fields.', $count, 'statute-seo' ),
                    $label
                ),
                array( 'status' => 400 )
            );
        }
        return new WP_Error(
            'no_valid_posts',
            sprintf(
                /* translators: %s: post type label of the selected items, such as Post or Articles. */
                _n( 'Nothing to generate: the selected %s already has the chosen fields, has no text to work from, or is password protected.', 'Nothing to generate: the selected %s already have the chosen fields, have no text to work from, or are password protected.', $count, 'statute-seo' ),
                $label
            ),
            array( 'status' => 400 )
        );
    }

    /**
     * A run refused before the posts were read, so it names no outcome.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Refusal.
     *
     * @return array{result: WP_Error, outcomes: array<int, string>} The refusal and no outcomes.
     */
    private static function refused( WP_Error $error ): array {
        return array(
            'result'   => $error,
            'outcomes' => array(),
        );
    }

    /**
     * Candidate post IDs as a sorted list without duplicates, so the same selection always names the same lock.
     *
     * @since 1.0.0
     *
     * @param int[] $post_ids Candidate post IDs.
     *
     * @return int[] Sorted unique post IDs.
     */
    private static function selection( array $post_ids ): array {
        $ids = array_values( array_unique( array_map( 'intval', $post_ids ) ) );
        sort( $ids );
        return $ids;
    }

    /**
     * The post type label the messages name the selected posts by.
     *
     * The selected posts' own post type label, singular for one post and
     * plural otherwise, so a selection of articles says Articles. A selection
     * that mixes post types is named Posts. Only posts the user can edit
     * name their type; a selection with none is named Posts.
     *
     * @since 1.0.0
     *
     * @param int[] $post_ids Candidate post IDs.
     *
     * @return string The label.
     */
    private static function selection_label( array $post_ids ): string {
        $ids   = self::selection( $post_ids );
        $types = array();
        foreach ( $ids as $post_id ) {
            $post = get_post( $post_id );
            // Only editable posts name the type, so a message never tells what an uneditable or missing ID is.
            if ( $post instanceof WP_Post && current_user_can( 'edit_post', $post_id ) ) {
                $types[ $post->post_type ] = true;
            }
        }

        return PostTypeLabels::for_count( 1 === count( $types ) ? (string) key( $types ) : '', count( $ids ) );
    }
}
