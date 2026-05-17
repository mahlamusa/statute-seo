<?php
namespace StatuteSeo\Admin;

use StatuteSeo\Settings;
use StatuteSeo\Utils\TitleTemplate;
use WP_Query;

/**
 * Adds SEO columns to post list tables for all supported post types.
 */
class PostListTableColumns {

    const COL_DETAILS = 'statute_seo_details';
    const COL_TITLE   = 'statute_seo_title';
    const COL_DESC    = 'statute_seo_desc';
    const COL_SCORE   = 'statute_seo_score';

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
        $query->set( 'meta_key', '_statute_seo_score' );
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
            self::COL_DETAILS => __( 'SEO Details', 'statute-seo' ),
            self::COL_TITLE   => __( 'SEO Title', 'statute-seo' ),
            self::COL_DESC    => __( 'SEO Desc', 'statute-seo' ),
            self::COL_SCORE   => __( 'SEO Score', 'statute-seo' ),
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
     * Output SEO Details cell: score, keyword, schema.
     *
     * The trigger button for opening the drawer lives in the SEO Score column
     * (see {@see self::render_score()}); this cell stays informational only.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     */
    private function render_details( int $post_id ): void {
        $score    = get_post_meta( $post_id, '_statute_seo_score', true );
        $keywords = get_post_meta( $post_id, '_statute_seo_focus_keywords', true );
        if ( ! is_array( $keywords ) ) {
            $keywords = array();
        }
        $first_keyword = isset( $keywords[0] ) && is_string( $keywords[0] ) ? $keywords[0] : '';

        $score_label   = ( '' !== $score && is_numeric( $score ) ) ? (int) $score : __( 'N/A', 'statute-seo' );
        $keyword_label = '' !== $first_keyword ? $first_keyword : __( 'Not Set', 'statute-seo' );
        $schema_label  = __( 'Article', 'statute-seo' );

        echo '<div class="statute-seo-list-details">';
        echo esc_html( (string) $score_label );
        echo '<br>';
        echo esc_html( __( 'Keyword:', 'statute-seo' ) . ' ' . $keyword_label );
        echo '<br>';
        echo esc_html( __( 'Schema:', 'statute-seo' ) . ' ' . $schema_label );
        echo '</div>';
    }

    /**
     * Output SEO Title cell: custom title or global template fallback.
     *
     * @since 1.0.0 Delegates template resolution to {@see TitleTemplate} so the
     *              cell, the drawer placeholder, and the frontend MetaOutput all
     *              read from the same source.
     *
     * @param int    $post_id   Post ID.
     * @param string $post_type Post type (kept in the signature for the parent
     *                          custom-column dispatch — resolution happens via
     *                          the post object inside TitleTemplate).
     */
    private function render_title( int $post_id, string $post_type ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Dispatch signature.
        unset( $post_type );
        $title = get_post_meta( $post_id, '_statute_seo_title', true );
        if ( is_string( $title ) && '' !== $title ) {
            echo esc_html( $title );
            return;
        }
        $post = get_post( $post_id );
        if ( ! $post ) {
            return;
        }
        echo esc_html( TitleTemplate::resolve_title( $post ) );
    }

    /**
     * Output SEO Description cell: custom description or global template fallback, truncated.
     *
     * @since 1.0.0 Delegates template resolution to {@see TitleTemplate}.
     *
     * @param int    $post_id   Post ID.
     * @param string $post_type Post type (kept in the signature for the parent
     *                          custom-column dispatch — resolution happens via
     *                          the post object inside TitleTemplate).
     */
    private function render_desc( int $post_id, string $post_type ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Dispatch signature.
        unset( $post_type );
        $desc = get_post_meta( $post_id, '_statute_seo_meta_description', true );
        if ( is_string( $desc ) && '' !== $desc ) {
            $display = mb_strlen( $desc ) > self::DESC_TRUNCATE
                ? mb_substr( $desc, 0, self::DESC_TRUNCATE ) . '…'
                : $desc;
            echo esc_html( $display );
            return;
        }
        $post = get_post( $post_id );
        if ( ! $post ) {
            return;
        }
        $formatted = TitleTemplate::resolve_description( $post );
        $display   = mb_strlen( $formatted ) > self::DESC_TRUNCATE
            ? mb_substr( $formatted, 0, self::DESC_TRUNCATE ) . '…'
            : $formatted;
        echo esc_html( $display );
    }

    /**
     * Output SEO Score cell as a status chip that opens the drawer.
     *
     * The chip mirrors the dashboard's ScoreChip component: a small SVG ring
     * with a band-tinted background and a label ("Excellent", "Good", "Needs
     * work", "Poor", "Critical", "No data"). The whole chip is the drawer
     * trigger for that row when the user can edit the post.
     *
     * The chip is wrapped in a hydration container so the list-table-scores
     * JS entry can batch un-scored rows into a single REST call against
     * `/statute-seo/v1/checks/page`. Posts with a cached score render
     * immediately (no flash); posts without one start as the neutral "No
     * data" chip and update asynchronously.
     *
     * @since 1.0.0 Rendered as a status chip mirroring the dashboard component.
     * @since 1.0.0 Wrapped chip in hydration container for the lazy-evaluation engine.
     *
     * @param int $post_id Post ID.
     *
     * @return void
     */
    private function render_score( int $post_id ): void {
        $can_edit      = current_user_can( 'edit_post', $post_id );
        $stored_score  = get_post_meta( $post_id, '_statute_seo_score', true );
        $needs_hydrate = ( '' === $stored_score || ! is_numeric( $stored_score ) ) ? '1' : '0';
        $renderer_html = ( new ScoreChipRenderer() )->render( $post_id, 'post', $can_edit );

        printf(
            '<span class="statute-seo-page-score" data-id="%1$d" data-type="post" data-needs-hydration="%2$s">%3$s</span>',
            (int) $post_id,
            esc_attr( $needs_hydrate ),
            $renderer_html // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer returns pre-escaped HTML.
        );
    }
}
