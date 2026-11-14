<?php
/**
 * Published posts a voice profile can be learned from.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the published posts the Learn from my posts picker offers and reads their text.
 *
 * Only published, public, not password protected posts of a public post
 * type qualify: anyone can read them already, so sending their text to
 * Statute Cloud reveals nothing new. Each post's text is stripped of markup
 * and shortcodes and cut to {@see self::WORDS_PER_POST} words. Used by
 * {@see VoiceLearnRequest} and the voice learning REST routes.
 *
 * @since 1.0.0
 */
class VoiceLearnPosts {

    /**
     * Most words of a post sent to Statute Cloud.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const WORDS_PER_POST = 1500;

    /**
     * Most posts a search lists.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const SEARCH_LIMIT = 20;

    /**
     * Recent published posts, optionally matching a search.
     *
     * @since 1.0.0
     *
     * @param string $search Words to search for; empty for the most recent posts.
     *
     * @return array<int, array{id: int, title: string, type: string, date: string}> Posts, newest first.
     */
    public function search( string $search ): array {
        $args = array(
            'post_type'           => $this->post_types(),
            'post_status'         => 'publish',
            'has_password'        => false,
            'posts_per_page'      => self::SEARCH_LIMIT,
            'orderby'             => 'date',
            'order'               => 'DESC',
            'no_found_rows'       => true,
            'ignore_sticky_posts' => true,
        );
        if ( '' !== $search ) {
            $args['s'] = $search;
        }

        $posts = array();
        foreach ( ( new WP_Query( $args ) )->posts as $post ) {
            if ( ! $post instanceof WP_Post ) {
                continue;
            }
            $type    = get_post_type_object( $post->post_type );
            $posts[] = array(
                'id'    => (int) $post->ID,
                'title' => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
                'type'  => $type ? (string) $type->labels->singular_name : $post->post_type,
                'date'  => (string) get_the_date( '', $post ),
            );
        }

        return $posts;
    }

    /**
     * The title and text of a post, when it may be learned from.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array{title: string, content: string}|null Title and plain text cut to {@see self::WORDS_PER_POST} words, or null when the post does not qualify or has no text.
     */
    public function text( int $post_id ): ?array {
        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' !== $post->post_password || ! in_array( $post->post_type, $this->post_types(), true ) ) {
            return null;
        }

        $text = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), ENT_QUOTES, 'UTF-8' ) ) );
        if ( '' === $text ) {
            return null;
        }
        $words = explode( ' ', $text );

        return array(
            'title'   => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
            'content' => count( $words ) > self::WORDS_PER_POST ? implode( ' ', array_slice( $words, 0, self::WORDS_PER_POST ) ) : $text,
        );
    }

    /**
     * Post types whose posts qualify: every public type but attachments.
     *
     * @since 1.0.0
     *
     * @return string[] Post type names.
     */
    private function post_types(): array {
        return array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
    }
}
