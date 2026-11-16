<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Services\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Google Web Stories SEO integration.
 *
 * @since 1.0.0
 */
class WebStories {

    /**
     * Post meta key where Web Stories stores the story poster.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const POSTER_META_KEY = 'web_stories_poster';

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        // Suppress the Web Stories plugin's own meta output to avoid duplicates.
        add_filter( 'web_stories_enable_metadata', '__return_false' );
        add_filter( 'web_stories_enable_schemaorg_metadata', '__return_false' );
        add_filter( 'web_stories_enable_open_graph_metadata', '__return_false' );
        add_filter( 'web_stories_enable_twitter_metadata', '__return_false' );
        add_action( 'wp_loaded', array( $this, 'remove_core_canonical' ) );
    }

    /**
     * Stop WordPress printing a second canonical link on story pages.
     *
     * Web Stories adds the core canonical to its story head on `init`, after
     * this class registers its hooks, so it can only be removed once
     * WordPress has loaded. Statute SEO prints the story canonical instead.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function remove_core_canonical(): void {
        remove_action( 'web_stories_story_head', 'rel_canonical' );
    }

    /**
     * Check if the Web Stories SEO module is enabled.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public static function is_module_enabled(): bool {
        return ModuleRegistry::is_enabled( 'web-stories' );
    }

    /**
     * Check if a specific post is a Web Story and the module is enabled.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool
     */
    public static function is_web_story_post( int $post_id ): bool {
        return self::is_module_enabled() && 'web-story' === get_post_type( $post_id );
    }

    /**
     * Get the poster image URL for a Web Story.
     *
     * Web Stories stores the poster as an object with a `url` key; the
     * featured image is the fallback.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string Poster URL, or an empty string when the story has none.
     */
    public static function get_poster_url( int $post_id ): string {
        $poster = get_post_meta( $post_id, self::POSTER_META_KEY, true );
        if ( is_array( $poster ) && ! empty( $poster['url'] ) && is_string( $poster['url'] ) ) {
            return $poster['url'];
        }

        return (string) get_the_post_thumbnail_url( $post_id, 'full' );
    }
}
