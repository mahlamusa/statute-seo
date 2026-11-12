<?php
/**
 * Inserted internal link store.
 *
 * @package StatuteSeo\InternalLinks
 * @since   1.0.0
 */

namespace StatuteSeo\InternalLinks;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers the internal links the user inserted into a post, so each one can be undone.
 *
 * One record per target post, kept for a week like the optimize snapshot.
 * Used by the internal link inserter (adds a record), the internal link
 * remover (reads and drops it) and the suggestions status route (lists the
 * links that can still be undone).
 *
 * @since 1.0.0
 */
final class InsertedLinkStore {

    /**
     * Transient key prefix, keyed by post ID.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const TRANSIENT_PREFIX = 'statute_seo_inserted_links_';

    /**
     * Remember a link that was inserted.
     *
     * @since 1.0.0
     *
     * @param int    $post_id        Post the link was added to.
     * @param int    $target_post_id Linked post.
     * @param string $url            Link URL as written into the post.
     * @param string $anchor_text    Anchor text of the suggestion.
     * @param string $target_title   Title of the linked post.
     *
     * @return void
     */
    public function add( int $post_id, int $target_post_id, string $url, string $anchor_text, string $target_title ): void {
        $links                    = $this->all( $post_id );
        $links[ $target_post_id ] = array(
            'target_post_id' => $target_post_id,
            'url'            => $url,
            'anchor_text'    => $anchor_text,
            'target_title'   => $target_title,
        );
        set_transient( self::TRANSIENT_PREFIX . $post_id, $links, WEEK_IN_SECONDS );
    }

    /**
     * Every remembered link of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<int, array{target_post_id: int, url: string, anchor_text: string, target_title: string}> Links keyed by target post ID.
     */
    public function all( int $post_id ): array {
        $links = get_transient( self::TRANSIENT_PREFIX . $post_id );
        return is_array( $links ) ? $links : array();
    }

    /**
     * The remembered link to one target.
     *
     * @since 1.0.0
     *
     * @param int $post_id        Post ID.
     * @param int $target_post_id Linked post.
     *
     * @return array{target_post_id: int, url: string, anchor_text: string, target_title: string}|null Link, or null when none is remembered.
     */
    public function get( int $post_id, int $target_post_id ): ?array {
        return $this->all( $post_id )[ $target_post_id ] ?? null;
    }

    /**
     * Forget the link to one target.
     *
     * @since 1.0.0
     *
     * @param int $post_id        Post ID.
     * @param int $target_post_id Linked post.
     *
     * @return void
     */
    public function forget( int $post_id, int $target_post_id ): void {
        $links = $this->all( $post_id );
        if ( ! isset( $links[ $target_post_id ] ) ) {
            return;
        }
        unset( $links[ $target_post_id ] );
        if ( empty( $links ) ) {
            delete_transient( self::TRANSIENT_PREFIX . $post_id );
            return;
        }
        set_transient( self::TRANSIENT_PREFIX . $post_id, $links, WEEK_IN_SECONDS );
    }
}
