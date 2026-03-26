<?php
namespace SeoMaestro\Admin;

use SeoMaestro\Settings;
use WP_Post;
use WP_Query;

/**
 * Adds SEO columns to post list tables for all supported post types.
 */
class PostListTableColumns {

    const COL_DETAILS = 'seo_maestro_details';
    const COL_TITLE   = 'seo_maestro_title';
    const COL_DESC    = 'seo_maestro_desc';
    const COL_SCORE   = 'seo_maestro_score';

    const DESC_TRUNCATE = 60;

    /**
     * Get post types that have SEO optimization enabled.
     *
     * @return array<int, string>
     */
    private function get_post_types(): array {
        $post_types = Settings::get_raw( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $post_types ) ) {
            $post_types = array( 'post', 'page' );
        }
        return array_values( array_filter( array_map( 'sanitize_key', $post_types ) ) );
    }

    /**
     * Register list table column filters and actions for each supported post type.
     */
    public function register_hooks(): void {
        $post_types = $this->get_post_types();
        foreach ( $post_types as $post_type ) {
            add_filter( "manage_{$post_type}_posts_columns", array( $this, 'add_columns' ) );
            add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_column' ), 10, 2 );
            add_filter( "manage_edit-{$post_type}_sortable_columns", array( $this, 'add_sortable_columns' ) );
        }
        add_action( 'pre_get_posts', array( $this, 'handle_sort_by_score' ) );
    }

    /**
     * Make the SEO Score column sortable.
     *
     * @param array<string, string|array> $columns Sortable columns.
     * @return array<string, string|array>
     */
    public function add_sortable_columns( array $columns ): array {
        $columns[ self::COL_SCORE ] = array( self::COL_SCORE, false );
        return $columns;
    }

    /**
     * Handle sorting by SEO score meta value.
     *
     * @param WP_Query $query Main query.
     */
    public function handle_sort_by_score( WP_Query $query ): void {
        if ( ! is_admin() || ! $query->is_main_query() ) {
            return;
        }
        if ( self::COL_SCORE !== $query->get( 'orderby' ) ) {
            return;
        }
        $query->set( 'meta_key', '_seo_maestro_score' );
        $query->set( 'orderby', 'meta_value_num' );
    }

    /**
     * Add SEO column headers to the list table.
     *
     * @param array<string, string> $columns Existing columns.
     * @return array<string, string>
     */
    public function add_columns( array $columns ): array {
        $seo_columns = array(
            self::COL_DETAILS => __( 'SEO Details', 'seo-maestro' ),
            self::COL_TITLE   => __( 'SEO Title', 'seo-maestro' ),
            self::COL_DESC    => __( 'SEO Desc', 'seo-maestro' ),
            self::COL_SCORE   => __( 'SEO Score', 'seo-maestro' ),
        );
        return array_merge( $columns, $seo_columns );
    }

    /**
     * Render custom column content.
     *
     * @param string $column_name Column slug.
     * @param int    $post_id     Post ID.
     */
    public function render_column( string $column_name, int $post_id ): void {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return;
        }
        switch ( $column_name ) {
            case self::COL_DETAILS:
                $this->render_details( $post_id );
                break;
            case self::COL_TITLE:
                $this->render_title( $post_id, $post->post_type );
                break;
            case self::COL_DESC:
                $this->render_desc( $post_id, $post->post_type );
                break;
            case self::COL_SCORE:
                $this->render_score( $post_id );
                break;
        }
    }

    /**
     * Replace title template placeholders with values from post and settings.
     *
     * @param string   $template Template string (e.g. %title% %sep% %sitename%).
     * @param WP_Post $post     Post object.
     * @return string Formatted title.
     */
    private function format_title_from_template( string $template, WP_Post $post ): string {
        $sep      = Settings::get( 'titles', 'title_separator', '-' );
        $sitename = Settings::get( 'titles', 'website_name', '' );
        if ( $sitename === '' ) {
            $sitename = get_bloginfo( 'name', 'display' );
        }
        $title   = $post->post_title ? $post->post_title : __( '(no title)', 'seo-maestro' );
        $replace = array(
            '%title%'    => $title,
            '%sep%'      => $sep,
            '%sitename%' => $sitename,
        );
        return str_replace( array_keys( $replace ), array_values( $replace ), $template );
    }

    /**
     * Replace description template placeholders with values from post and settings.
     *
     * @param string   $template Template string (e.g. %excerpt%).
     * @param WP_Post $post     Post object.
     * @return string Formatted description.
     */
    private function format_description_from_template( string $template, WP_Post $post ): string {
        if ( $post->post_excerpt && trim( $post->post_excerpt ) !== '' ) {
            $excerpt = wp_strip_all_tags( strip_shortcodes( $post->post_excerpt ) );
        } else {
            $content = strip_shortcodes( $post->post_content );
            $excerpt = wp_trim_words( wp_strip_all_tags( $content ), 30 );
        }
        $replace = array(
            '%excerpt%' => $excerpt,
        );
        return str_replace( array_keys( $replace ), array_values( $replace ), $template );
    }

    /**
     * Output SEO Details cell: score, keyword, schema.
     *
     * @param int $post_id Post ID.
     */
    private function render_details( int $post_id ): void {
        $score    = get_post_meta( $post_id, '_seo_maestro_score', true );
        $keywords = get_post_meta( $post_id, '_seo_maestro_focus_keywords', true );
        if ( ! is_array( $keywords ) ) {
            $keywords = array();
        }
        $first_keyword = isset( $keywords[0] ) && is_string( $keywords[0] ) ? $keywords[0] : '';

        $score_label   = ( $score !== '' && is_numeric( $score ) ) ? (int) $score : __( 'N/A', 'seo-maestro' );
        $keyword_label = $first_keyword !== '' ? $first_keyword : __( 'Not Set', 'seo-maestro' );
        $schema_label  = __( 'Article', 'seo-maestro' );

        echo '<div class="seo-maestro-list-details">';
        echo esc_html( (string) $score_label );
        echo '<br>';
        echo esc_html( __( 'Keyword:', 'seo-maestro' ) . ' ' . $keyword_label );
        echo '<br>';
        echo esc_html( __( 'Schema:', 'seo-maestro' ) . ' ' . $schema_label );
        echo '</div>';
    }

    /**
     * Output SEO Title cell: custom title or template fallback.
     *
     * @param int    $post_id   Post ID.
     * @param string $post_type Post type.
     */
    private function render_title( int $post_id, string $post_type ): void {
        $title = get_post_meta( $post_id, '_seo_maestro_title', true );
        if ( is_string( $title ) && $title !== '' ) {
            echo esc_html( $title );
            return;
        }
        $titles   = Settings::get_group( 'titles' );
        $key      = 'pt_' . $post_type . '_title';
        $template = isset( $titles[ $key ] ) && is_string( $titles[ $key ] ) && $titles[ $key ] !== ''
            ? $titles[ $key ]
            : '%title% %sep% %sitename%';
        $post     = get_post( $post_id );
        echo esc_html( $post ? $this->format_title_from_template( $template, $post ) : $template );
    }

    /**
     * Output SEO Description cell: custom description or template fallback, truncated.
     *
     * @param int    $post_id   Post ID.
     * @param string $post_type Post type.
     */
    private function render_desc( int $post_id, string $post_type ): void {
        $desc = get_post_meta( $post_id, '_seo_maestro_meta_description', true );
        if ( is_string( $desc ) && $desc !== '' ) {
            $display = mb_strlen( $desc ) > self::DESC_TRUNCATE
                ? mb_substr( $desc, 0, self::DESC_TRUNCATE ) . '…'
                : $desc;
            echo esc_html( $display );
            return;
        }
        $titles    = Settings::get_group( 'titles' );
        $key       = 'pt_' . $post_type . '_description';
        $template  = isset( $titles[ $key ] ) && is_string( $titles[ $key ] ) && $titles[ $key ] !== ''
            ? $titles[ $key ]
            : '%excerpt%';
        $post      = get_post( $post_id );
        $formatted = $post ? $this->format_description_from_template( $template, $post ) : $template;
        $display   = mb_strlen( $formatted ) > self::DESC_TRUNCATE
            ? mb_substr( $formatted, 0, self::DESC_TRUNCATE ) . '…'
            : $formatted;
        echo esc_html( $display );
    }

    /**
     * Output SEO Score cell: 0–100 or N/A.
     *
     * @param int $post_id Post ID.
     */
    private function render_score( int $post_id ): void {
        $score = get_post_meta( $post_id, '_seo_maestro_score', true );
        if ( $score === '' || ! is_numeric( $score ) ) {
            echo esc_html( __( 'N/A', 'seo-maestro' ) );
            return;
        }
        $score = (int) $score;
        $score = max( 0, min( 100, $score ) );
        echo '<span class="seo-maestro-score" aria-label="' . esc_attr( (string) $score ) . '">';
        echo esc_html( (string) $score );
        echo '</span>';
    }
}
