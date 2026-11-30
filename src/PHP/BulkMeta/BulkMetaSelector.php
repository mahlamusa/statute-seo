<?php
/**
 * Selects the posts and fields a bulk titles and descriptions run covers.
 *
 * @package StatuteSeo\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\BulkMeta;

use StatuteSeo\Cloud\Jobs\BulkMetaHandler;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Optimize\OptimizePreview;
use StatuteSeo\TrackedPostTypes;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Works out which of the chosen fields each post needs.
 *
 * A field is needed when it is empty or, in the "also failing" mode, when the
 * post's stored audit rates one of the field's checks as failing or as a
 * warning. A field whose suggestions still wait for review is not needed, and
 * a post whose bulk titles and descriptions job still runs needs nothing, so
 * a second run neither pays for the same posts again nor stops at posts
 * awaiting review. Only posts of a type with SEO enabled that the current user
 * may edit are selected, and at most {@see self::MAX_POSTS}, the Statute Cloud
 * batch limit. The AI page reaches every post of a type one batch at a time
 * ({@see self::select_page()}).
 *
 * The audit is never run inline, since one audit fetches the post and its
 * images and scans every post's content: a post with no stored audit is
 * reported as not audited yet ({@see self::not_audited()}) and a background
 * audit is queued for it, so a later run can check its filled-in fields.
 *
 * @since 1.0.0
 */
class BulkMetaSelector {

    /**
     * Maximum posts in one batch (the cloud rejects larger batches).
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_POSTS = 50;

    /**
     * Most posts of a type one AI page batch scans.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const SCAN_LIMIT = 200;

    /**
     * Audit statuses that mean a check still needs work.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const FAILING_STATUSES = array( 'fail', 'warning' );

    /**
     * Posts of the last selection whose filled-in fields could not be checked for lack of a stored audit.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    private array $not_audited = array();

    /**
     * Candidates the last selection examined before it reached the batch limit or ran out.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $examined = 0;

    /**
     * Fields each post needs, for the first editable posts that need any.
     *
     * Queues a background audit for each post reported by {@see self::not_audited()}.
     *
     * @since 1.0.0
     *
     * @param int[]    $post_ids Candidate post IDs, in order.
     * @param string[] $fields   Field keys to consider.
     * @param string   $mode     {@see BulkMetaFields::MODE_EMPTY} or {@see BulkMetaFields::MODE_FAILING}.
     *
     * @return array<int, string[]> Needed field keys keyed by post ID, at most MAX_POSTS posts.
     */
    public function select( array $post_ids, array $fields, string $mode ): array {
        $selected          = array();
        $this->not_audited = array();
        $this->examined    = 0;
        foreach ( array_unique( array_map( 'intval', $post_ids ) ) as $post_id ) {
            if ( count( $selected ) >= self::MAX_POSTS ) {
                break;
            }
            ++$this->examined;
            if ( ! $this->selectable( $post_id ) ) {
                continue;
            }
            $needed = $this->needed_fields( $post_id, $fields, $mode );
            if ( ! empty( $needed ) ) {
                $selected[ $post_id ] = $needed;
            }
        }
        foreach ( $this->not_audited as $post_id ) {
            JobDispatcher::async( new RunAuditJob( $post_id ) );
        }
        return $selected;
    }

    /**
     * Posts of the last selection that have no stored audit yet.
     *
     * Their empty fields are still selected; their filled-in fields were not
     * checked against the audit. Only posts examined before the batch limit
     * was reached are listed.
     *
     * @since 1.0.0
     *
     * @return int[] Post IDs.
     */
    public function not_audited(): array {
        return $this->not_audited;
    }

    /**
     * One batch of a post type's posts that need the chosen fields, for the AI page.
     *
     * Scans up to {@see self::SCAN_LIMIT} posts, newest first, from `$offset`
     * and selects up to {@see self::MAX_POSTS} of them. The next batch starts
     * right after the last post this one examined, so every post of the type
     * can be reached one batch at a time.
     *
     * @since 1.0.0
     *
     * @param string   $post_type Post type.
     * @param int      $offset    Posts of the type, newest first, to skip.
     * @param string[] $fields    Field keys to consider.
     * @param string   $mode      {@see BulkMetaFields::MODE_EMPTY} or {@see BulkMetaFields::MODE_FAILING}.
     *
     * @return array{selected: array<int, string[]>, next_offset: int|null} Needed field keys keyed by post ID, and where
     *                                                                       the next batch starts (null when no posts are left).
     */
    public function select_page( string $post_type, int $offset, array $fields, string $mode ): array {
        $offset   = max( 0, $offset );
        $post_ids = array_map(
            'intval',
            get_posts(
                array(
                    'post_type'      => $post_type,
                    'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
                    // One more than a batch scans, to tell whether older posts are left.
                    'posts_per_page' => self::SCAN_LIMIT + 1,
                    'offset'         => $offset,
                    'orderby'        => array(
                        'date' => 'DESC',
                        'ID'   => 'DESC',
                    ),
                    'fields'         => 'ids',
                    'no_found_rows'  => true,
                )
            )
        );
        $more     = count( $post_ids ) > self::SCAN_LIMIT;
        $post_ids = array_slice( $post_ids, 0, self::SCAN_LIMIT );
        $selected = $this->select( $post_ids, $fields, $mode );

        return array(
            'selected'    => $selected,
            'next_offset' => $more || $this->examined < count( $post_ids ) ? $offset + $this->examined : null,
        );
    }

    /**
     * Whether a post can be selected at all: it exists, Statute SEO tracks its post type and the current user may edit it.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool True when the post can be selected.
     */
    public function selectable( int $post_id ): bool {
        $post = $post_id > 0 ? get_post( $post_id ) : null;

        return $post instanceof WP_Post && in_array( $post->post_type, TrackedPostTypes::get(), true ) && current_user_can( 'edit_post', $post_id );
    }

    /**
     * Whether a post's bulk titles and descriptions job still runs.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool True while the job runs.
     */
    public function in_flight( int $post_id ): bool {
        return null !== LatestPostJob::in_flight( $post_id, BulkMetaHandler::TYPE );
    }

    /**
     * The chosen fields one post needs.
     *
     * None while the post's bulk titles and descriptions job still runs, and
     * never a field whose suggestions still wait for review. In failing mode a
     * post without a stored audit is recorded as not audited yet.
     *
     * @since 1.0.0
     *
     * @param int      $post_id Post ID.
     * @param string[] $fields  Field keys.
     * @param string   $mode    Selection mode.
     *
     * @return string[] Needed field keys.
     */
    private function needed_fields( int $post_id, array $fields, string $mode ): array {
        if ( $this->in_flight( $post_id ) ) {
            return array();
        }

        $pending  = ( new BulkMetaSuggestions() )->get( $post_id )['fields'] ?? array();
        $needed   = array();
        $statuses = null;
        foreach ( $fields as $field ) {
            if ( isset( $pending[ $field ] ) ) {
                continue;
            }
            if ( '' === BulkMetaFields::value( $post_id, $field ) ) {
                $needed[] = $field;
                continue;
            }
            if ( BulkMetaFields::MODE_FAILING !== $mode ) {
                continue;
            }
            if ( null === $statuses ) {
                $statuses = $this->check_statuses( $post_id );
                if ( null === $statuses ) {
                    $this->not_audited[] = $post_id;
                    $statuses            = array();
                }
            }
            foreach ( BulkMetaFields::CHECKS[ $field ] as $check ) {
                if ( in_array( $statuses[ $check ] ?? '', self::FAILING_STATUSES, true ) ) {
                    $needed[] = $field;
                    break;
                }
            }
        }
        return $needed;
    }

    /**
     * Audit status of each check, from the post's stored audit.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, string>|null Status keyed by check ID, or null when the post has no stored audit.
     */
    private function check_statuses( int $post_id ): ?array {
        $audit = OptimizePreview::saved_audit( $post_id );
        if ( null === $audit ) {
            return null;
        }
        $statuses = array();
        foreach ( (array) $audit['criteria'] as $section ) {
            foreach ( (array) $section as $criterion ) {
                if ( is_array( $criterion ) && isset( $criterion['id'], $criterion['status'] ) ) {
                    $statuses[ (string) $criterion['id'] ] = (string) $criterion['status'];
                }
            }
        }
        return $statuses;
    }
}
