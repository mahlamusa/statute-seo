<?php
namespace StatuteSeo\Admin;

use StatuteSeo\Frontend\LinkCounter;
use StatuteSeo\Settings;

/**
 * Shows the Link Counter module's internal and external link counts in the post list tables.
 *
 * The counts are recorded when a post is saved, so a post that has not been
 * saved since the module was turned on shows a dash.
 *
 * @since 1.0.0
 */
class LinkCountColumn {

    /**
     * Column slug.
     *
     * @since 1.0.0
     *
     * @var string
     */
    const COLUMN = 'statute_seo_links';

    /**
     * Register the column for each post type the plugin optimizes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        $post_types = Settings::get( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $post_types ) ) {
            return;
        }

        foreach ( array_filter( array_map( 'sanitize_key', $post_types ) ) as $post_type ) {
            add_filter( "manage_{$post_type}_posts_columns", array( $this, 'add_column' ) );
            add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_column' ), 10, 2 );
        }
    }

    /**
     * Add the Links column header.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $columns Existing columns.
     *
     * @return array<string, string> Columns with the Links column added.
     */
    public function add_column( array $columns ): array {
        $columns[ self::COLUMN ] = __( 'Links', 'statute-seo' );

        return $columns;
    }

    /**
     * Print the internal and external link counts for a post.
     *
     * @since 1.0.0
     *
     * @param string $column_name Column slug.
     * @param int    $post_id     Post ID.
     *
     * @return void
     */
    public function render_column( string $column_name, int $post_id ): void {
        if ( self::COLUMN !== $column_name ) {
            return;
        }

        $internal = get_post_meta( $post_id, LinkCounter::META_INTERNAL_LINKS, true );
        $external = get_post_meta( $post_id, LinkCounter::META_EXTERNAL_LINKS, true );

        if ( ! is_numeric( $internal ) && ! is_numeric( $external ) ) {
            echo '&mdash;';
            return;
        }

        printf(
            /* translators: 1: number of internal links, 2: number of external links. */
            esc_html__( '%1$d internal, %2$d external', 'statute-seo' ),
            (int) $internal,
            (int) $external
        );
    }
}
