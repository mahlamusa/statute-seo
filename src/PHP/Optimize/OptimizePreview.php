<?php
/**
 * Optimize scope preview.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\Audit\AuditEngine;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\RunAuditJob;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Counts, per post and scope group, the failing checks an optimize would send.
 *
 * Only posts the current user may edit are previewed.
 *
 * Drives the optimize scope modal. For a single post it reads the stored
 * audit and only runs a fresh audit when none is stored. For a bulk run it
 * reads the stored audit alone ({@see self::saved_audit()}) and never audits
 * inline: a post without one is reported as not audited yet and a background
 * audit is queued for it, as bulk optimize itself does.
 *
 * @since 1.0.0
 */
class OptimizePreview {

    /**
     * Maximum posts previewed at once (the bulk optimize batch cap).
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_POSTS = 50;

    /**
     * Failing AI-fixable check counts per group for each post.
     *
     * In a bulk preview a post without a stored audit is left out of the
     * counts, listed as not audited and given a background audit.
     *
     * @since 1.0.0
     *
     * @param int[] $post_ids Post IDs.
     * @param bool  $bulk     Whether the preview is for a bulk run, which never audits inline.
     *
     * @return array{posts: array<int, array<string, int>>, not_audited: int[]} Counts keyed by post ID, then group
     *         key, and the IDs of posts with no stored audit yet (bulk only).
     */
    public function counts( array $post_ids, bool $bulk ): array {
        $selector    = new FailingMetricsSelector();
        $language    = OptimizeRequestBuilder::site_language();
        $counts      = array();
        $not_audited = array();

        foreach ( $this->editable( $post_ids ) as $post_id ) {
            $audit = $bulk ? self::saved_audit( $post_id ) : self::stored_audit( $post_id );
            if ( null === $audit ) {
                $not_audited[] = $post_id;
                JobDispatcher::async( new RunAuditJob( $post_id ) );
                continue;
            }
            $counts[ $post_id ] = $selector->count_by_group(
                $audit,
                $language,
                FailingMetricsSelector::content_has_images( (string) get_post_field( 'post_content', $post_id ) )
            );
        }
        return array(
            'posts'       => $counts,
            'not_audited' => $not_audited,
        );
    }

    /**
     * Posts among the previewed ones that could get a featured image from their content.
     *
     * @since 1.0.0
     *
     * @param int[] $post_ids Post IDs.
     *
     * @return int[] IDs of editable posts whose type supports a featured image, that have
     *               none, and whose content has a media library image to use.
     */
    public function missing_featured_image( array $post_ids ): array {
        $fallback = new FeaturedImageFallback();
        $missing  = array();
        foreach ( $this->editable( $post_ids ) as $post_id ) {
            if ( ! has_post_thumbnail( $post_id )
                && post_type_supports( (string) get_post_type( $post_id ), 'thumbnail' )
                && $fallback->first_attachment_id( (string) get_post_field( 'post_content', $post_id ) ) > 0
            ) {
                $missing[] = $post_id;
            }
        }
        return $missing;
    }

    /**
     * Whether more posts were selected than one optimize takes.
     *
     * @since 1.0.0
     *
     * @param int[] $post_ids Post IDs.
     *
     * @return bool True when only the first MAX_POSTS are previewed and optimized.
     */
    public static function is_limited( array $post_ids ): bool {
        return count( array_unique( array_map( 'intval', $post_ids ) ) ) > self::MAX_POSTS;
    }

    /**
     * The first MAX_POSTS existing posts the current user may edit.
     *
     * @since 1.0.0
     *
     * @param int[] $post_ids Post IDs.
     *
     * @return int[] Post IDs.
     */
    private function editable( array $post_ids ): array {
        $editable = array();
        foreach ( array_slice( array_unique( array_map( 'intval', $post_ids ) ), 0, self::MAX_POSTS ) as $post_id ) {
            if ( $post_id > 0 && get_post( $post_id ) instanceof WP_Post && current_user_can( 'edit_post', $post_id ) ) {
                $editable[] = $post_id;
            }
        }
        return $editable;
    }

    /**
     * Stored audit of a post, or a fresh one when none is stored.
     *
     * Used by the optimize scope modal when it previews a single post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, mixed> Audit result.
     */
    public static function stored_audit( int $post_id ): array {
        return self::saved_audit( $post_id ) ?? ( new AuditEngine() )->run_quick_audit( $post_id );
    }

    /**
     * Stored audit of a post, without auditing it.
     *
     * Read by bulk optimize and the bulk titles and descriptions tool, which
     * must not run the full audit inline for every post of a batch.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, mixed>|null Audit result, or null when the post has no stored audit.
     */
    public static function saved_audit( int $post_id ): ?array {
        $stored = get_post_meta( $post_id, '_statute_seo_audit_data', true );
        if ( is_string( $stored ) && '' !== $stored ) {
            $decoded = json_decode( $stored, true );
            if ( is_array( $decoded ) && isset( $decoded['criteria'] ) ) {
                return $decoded;
            }
        }
        return null;
    }
}
