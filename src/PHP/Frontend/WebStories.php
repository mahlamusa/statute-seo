<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Services\ModuleRegistry;

/**
 * Google Web Stories SEO integration.
 */
class WebStories {

    /**
     * Register hooks.
     */
    public function register_hooks(): void {
        // Suppress the Web Stories plugin's own meta output to avoid duplicates.
        add_filter( 'web_stories_enable_metadata', '__return_false' );
        add_filter( 'web_stories_enable_schemaorg_metadata', '__return_false' );
        add_filter( 'web_stories_enable_open_graph_metadata', '__return_false' );
        add_filter( 'web_stories_enable_twitter_metadata', '__return_false' );
        remove_action( 'web_stories_story_head', 'rel_canonical' );
    }

    /**
     * Check if the Web Stories SEO module is enabled.
     *
     * @return bool
     */
    public static function is_module_enabled(): bool {
        return ModuleRegistry::is_enabled( 'web-stories' );
    }

    /**
     * Check if a specific post is a Web Story and the module is enabled.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    public static function is_web_story_post( int $post_id ): bool {
        return self::is_module_enabled() && 'web-story' === get_post_type( $post_id );
    }

    /**
     * Get the poster image URL for a Web Story.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    public static function get_poster_url( int $post_id ): string {
        $poster = get_post_meta( $post_id, 'web_story_poster', true );
        if ( $poster ) {
            return (string) $poster;
        }

        return (string) get_the_post_thumbnail_url( $post_id, 'full' );
    }
}
