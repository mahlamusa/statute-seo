<?php
/**
 * Internal-link candidate provider.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the published posts and pages Statute Cloud may suggest as internal-link targets.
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
     * Published link candidates, newest first, excluding one post.
     *
     * @since 1.0.0
     *
     * @param int $exclude_id Post to leave out (the post being optimized).
     *
     * @return array<int, array{id: int, title: string, url: string}> Candidates.
     */
    public function list( int $exclude_id ): array {
        $posts = get_posts(
            array(
                'post_type'              => self::POST_TYPES,
                'post_status'            => 'publish',
                'posts_per_page'         => self::MAX,
                'exclude'                => array( $exclude_id ),
                'orderby'                => 'date',
                'order'                  => 'DESC',
                'no_found_rows'          => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            )
        );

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
}
