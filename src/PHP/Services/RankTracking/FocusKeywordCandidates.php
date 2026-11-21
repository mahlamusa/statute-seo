<?php
/**
 * Focus keywords that can be tracked.
 *
 * @package StatuteSeo\Services\RankTracking
 * @since   1.0.0
 */

namespace StatuteSeo\Services\RankTracking;

use StatuteSeo\Services\PostAccess;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the focus keywords of published content that are not tracked yet,
 * so the rank tracking tool can offer them.
 *
 * Reads the most recently modified published posts of any type that have
 * focus keywords. Each keyword is listed once, with the post it came from.
 *
 * @since 1.0.0
 */
final class FocusKeywordCandidates {

    /**
     * Post meta key holding a post's focus keywords.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const META_KEY = '_statute_seo_focus_keywords';

    /**
     * Most posts read for candidates.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_POSTS = 200;

    /**
     * Focus keywords not tracked yet.
     *
     * Skips the posts the current user may not edit, since a keyword can
     * only be tracked for a post the user may edit.
     *
     * @since 1.0.0
     *
     * @param string[] $tracked Normalised keywords already tracked.
     * @param int      $limit   Most candidates returned.
     *
     * @return array<int, array{keyword: string, post_id: int, post_title: string}> Candidates, from the most recently modified posts first.
     */
    public function find( array $tracked, int $limit ): array {
        $post_ids = get_posts(
            array(
                'post_type'        => 'any',
                'post_status'      => 'publish',
                'meta_key'         => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only posts with focus keywords, capped by MAX_POSTS.
                'orderby'          => 'modified',
                'order'            => 'DESC',
                'posts_per_page'   => self::MAX_POSTS,
                'fields'           => 'ids',
                'no_found_rows'    => true,
                'suppress_filters' => false,
            )
        );

        $seen       = array_fill_keys( $tracked, true );
        $candidates = array();
        foreach ( (array) $post_ids as $post_id ) {
            if ( ! PostAccess::can_edit( (int) $post_id ) ) {
                continue;
            }
            $keywords = get_post_meta( (int) $post_id, self::META_KEY, true );
            foreach ( is_array( $keywords ) ? $keywords : array() as $keyword ) {
                $keyword = is_string( $keyword ) ? RankTrackingStore::normalise( $keyword ) : '';
                if ( '' === $keyword || isset( $seen[ $keyword ] ) || mb_strlen( $keyword ) > RankTrackingStore::KEYWORD_MAX_LENGTH ) {
                    continue;
                }
                $seen[ $keyword ] = true;
                $candidates[]     = array(
                    'keyword'    => $keyword,
                    'post_id'    => (int) $post_id,
                    'post_title' => get_the_title( (int) $post_id ),
                );
                if ( count( $candidates ) >= $limit ) {
                    return $candidates;
                }
            }
        }

        return $candidates;
    }
}
