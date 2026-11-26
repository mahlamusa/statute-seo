<?php
/**
 * Adds the configured snippets to RSS feed content.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * RSS feed content modifications: prepend/append content with variable replacement.
 *
 * @since 1.0.0
 */
class RssOutput {

    /**
     * Register WordPress hooks for RSS output.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks() {
        add_filter( 'the_content_feed', array( $this, 'filter_feed_content' ), 10 );
        add_filter( 'the_excerpt_rss', array( $this, 'filter_feed_content' ), 10 );
    }

    /**
     * Filter RSS feed content to prepend/append configured text.
     *
     * The snippets are run through wp_kses_post() on output as well as on
     * save, so the feed only ever carries post-safe HTML from them.
     *
     * @since 1.0.0
     *
     * @param string $content Feed content.
     *
     * @return string Feed content with the snippets added.
     */
    public function filter_feed_content( $content ) {
        $before = Settings::get( 'general', 'rss_before_content', '' );
        $after  = Settings::get( 'general', 'rss_after_content', '' );

        if ( is_string( $before ) && '' !== $before ) {
            $content = wp_kses_post( $this->replace_variables( $before ) ) . $content;
        }

        if ( is_string( $after ) && '' !== $after ) {
            $content = $content . wp_kses_post( $this->replace_variables( $after ) );
        }

        return $content;
    }

    /**
     * Replace RSS content variables.
     *
     * @since 1.0.0
     *
     * @param string $text Text with variables.
     *
     * @return string Text with the variables replaced by escaped links.
     */
    private function replace_variables( $text ) {
        $post_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url( get_permalink() ),
            esc_html( get_the_title() )
        );

        $blog_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url( home_url( '/' ) ),
            esc_html( get_bloginfo( 'name' ) )
        );

        $blog_desc_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url( home_url( '/' ) ),
            esc_html( get_bloginfo( 'description' ) )
        );

        $replacements = array(
            '%POSTLINK%'     => $post_link,
            '%BLOGLINK%'     => $blog_link,
            '%BLOGDESCLINK%' => $blog_desc_link,
        );

        return str_replace( array_keys( $replacements ), array_values( $replacements ), $text );
    }
}
