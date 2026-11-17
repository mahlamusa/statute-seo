<?php
/**
 * Internal-link candidate provider.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\Utils\ExcludedIds;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the published posts and pages Statute Cloud may suggest as internal-link targets.
 *
 * Pages marked as pillar content come first, so the cap cuts newer posts before them.
 *
 * @since 1.0.0
 */
final class SitePostsProvider {

    /**
     * Maximum number of candidates sent with one post.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX = 200;

    /**
     * Post types that can be link targets.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const POST_TYPES = array( 'post', 'page' );

    /**
     * Post meta key that marks a post as pillar content.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PILLAR_META_KEY = '_statute_seo_pillar_content';

    /**
     * Published link candidates, pillar content first, then the newest posts.
     *
     * Pillar content is included however old, up to the cap, so a hub page
     * does not fall out of the list on a large site.
     *
     * @since 1.0.0
     *
     * @param int $exclude_id Post to leave out (the post being optimized).
     *
     * @return array<int, array{id: int, title: string, url: string}> Candidates.
     */
    public function list( int $exclude_id ): array {
        $exclude = array( $exclude_id );
        $pillars = $this->query(
            $exclude,
            self::MAX,
            array(
                'meta_key'   => self::PILLAR_META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Pillar pages are few and the query is capped.
                'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Pillar pages are few and the query is capped.
            )
        );

        $posts     = $pillars;
        $remaining = self::MAX - count( $pillars );
        if ( $remaining > 0 ) {
            foreach ( $pillars as $pillar ) {
                $exclude[] = (int) $pillar->ID;
            }
            $posts = array_merge( $pillars, $this->query( $exclude, $remaining, array() ) );
        }

        $list = array();
        foreach ( $posts as $post ) {
            $list[] = array(
                'id'    => (int) $post->ID,
                'title' => (string) $post->post_title,
                'url'   => (string) get_permalink( $post ),
            );
        }
        return $list;
    }

    /**
     * Published candidates, newest first, without the excluded posts.
     *
     * The excluded posts are dropped in PHP after the query, which reads
     * enough extra rows to still return the limit.
     *
     * @since 1.0.0
     *
     * @param int[]                $exclude Posts to leave out.
     * @param int                  $limit   Maximum number of posts to return.
     * @param array<string, mixed> $extra   Extra get_posts() arguments.
     *
     * @return WP_Post[] Posts.
     */
    private function query( array $exclude, int $limit, array $extra ): array {
        $window = ExcludedIds::window( 1, $limit, $exclude );
        $posts  = get_posts(
            array_merge(
                array(
                    'post_type'              => self::POST_TYPES,
                    'post_status'            => 'publish',
                    'posts_per_page'         => $window['limit'],
                    'orderby'                => 'date',
                    'order'                  => 'DESC',
                    'no_found_rows'          => true,
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false,
                ),
                $extra
            )
        );

        return ExcludedIds::page( $posts, $exclude, 1, $limit );
    }
}
