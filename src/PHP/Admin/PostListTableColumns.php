<?php
namespace StatuteSeo\Admin;

use StatuteSeo\Services\DrawerAccess;
use StatuteSeo\Services\ScoreSortQuery;
use StatuteSeo\TrackedPostTypes;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Adds SEO columns to post list tables for all supported post types.
 *
 * @since 1.0.0
 */
class PostListTableColumns {

    const COL_DETAILS = 'statute_seo_details';
    const COL_TITLE   = 'statute_seo_title';
    const COL_DESC    = 'statute_seo_desc';
    const COL_SCORE   = 'statute_seo_score';

    /**
     * Values of the SEO columns.
     *
     * @since 1.0.0
     *
     * @var PostSeoColumnValues
     */
    private $values;

    /**
     * Create the columns.
     *
     * @since 1.0.0
     */
    public function __construct() {
        $this->values = new PostSeoColumnValues();
    }

    /**
     * Get post types that have SEO optimization enabled.
     *
     * Read before init to name the list table hooks, so the list can include
     * a post type this site does not register; its hooks never fire.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    private function get_post_types(): array {
        return TrackedPostTypes::get_raw();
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
     * Sort the posts list by the stored SEO score, keeping unscored posts.
     *
     * Uses the sort the KB Articles app uses ({@see ScoreSortQuery}) instead
     * of a top-level `meta_key`, which would drop the posts without a score.
     *
     * @since 1.0.0
     *
     * @param WP_Query $query Main query.
     *
     * @return void
     */
    public function handle_sort_by_score( WP_Query $query ): void {
        if ( ! is_admin() || ! $query->is_main_query() ) {
            return;
        }
        if ( self::COL_SCORE !== $query->get( 'orderby' ) ) {
            return;
        }
        $args = ScoreSortQuery::apply(
            array( 'meta_query' => $query->get( 'meta_query' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Sorting by the stored score; a meta filter already set is kept.
            (string) $query->get( 'order' )
        );
        $query->set( 'meta_query', $args['meta_query'] );
        $query->set( 'orderby', $args['orderby'] );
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
     * The score line is marked with the post ID, so the lazy score hydration
     * that fills the chip of an unscored post fills this line with the same
     * score.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return void
     */
    private function render_details( int $post_id ): void {
        $lines = array_map( 'esc_html', $this->values->details( $post_id ) );

        $lines[0] = sprintf( '<span class="statute-seo-list-details__score" data-id="%1$d">%2$s</span>', $post_id, $lines[0] );

        echo '<div class="statute-seo-list-details">';
        echo implode( '<br>', $lines ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each line is escaped by esc_html.
        echo '</div>';
    }

    /**
     * Output SEO Title cell: custom title or global template fallback.
     *
     * Template variables in a custom title are resolved the way the title
     * tag resolves them. A post with no SEO title of its own shows Missing
     * above the title its page prints.
     *
     * @since 1.0.0
     *
     * @param int    $post_id   Post ID.
     * @param string $post_type Post type (kept in the signature for the parent
     *                          custom-column dispatch — resolution happens via
     *                          the post object inside TitleTemplate).
     *
     * @return void
     */
    private function render_title( int $post_id, string $post_type ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Dispatch signature.
        unset( $post_type );
        $post = get_post( $post_id );
        if ( ! $post ) {
            return;
        }
        if ( ! $this->values->title_missing( $post ) ) {
            echo esc_html( $this->values->title( $post ) );
            return;
        }

        $this->render_missing( $this->values->missing_title_lines( $post ) );
    }

    /**
     * Output SEO Description cell: custom description or global template fallback, truncated.
     *
     * Template variables in a custom description are resolved as well. A post
     * with no meta description of its own shows Missing, as the Missing meta
     * description filter counts it, above the fallback text its page prints.
     *
     * @since 1.0.0
     *
     * @param int    $post_id   Post ID.
     * @param string $post_type Post type (kept in the signature for the parent
     *                          custom-column dispatch — resolution happens via
     *                          the post object inside TitleTemplate).
     *
     * @return void
     */
    private function render_desc( int $post_id, string $post_type ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Dispatch signature.
        unset( $post_type );
        $post = get_post( $post_id );
        if ( ! $post ) {
            return;
        }
        if ( ! $this->values->description_missing( $post ) ) {
            echo esc_html( $this->values->description( $post ) );
            return;
        }

        $this->render_missing( $this->values->missing_description_lines( $post ) );
    }

    /**
     * Output the Missing line, then the fallback line when there is one.
     *
     * @since 1.0.0
     *
     * @param string[] $lines The Missing line and the optional fallback line.
     *
     * @return void
     */
    private function render_missing( array $lines ): void {
        echo '<span class="statute-seo-list-missing">' . esc_html( $lines[0] ) . '</span>';
        if ( isset( $lines[1] ) ) {
            echo '<br><span class="statute-seo-list-fallback">' . esc_html( $lines[1] ) . '</span>';
        }
    }

    /**
     * Output SEO Score cell as a status chip that opens the drawer.
     *
     * The chip mirrors the dashboard's ScoreChip component: a small SVG ring
     * with a band-tinted background and a label ("Excellent", "Good", "Needs
     * work", "Poor", "Critical", "No data"). The whole chip is the drawer
     * trigger for that row when the user may open the drawer for the post
     * ({@see DrawerAccess::can_open_post()}); everyone else gets a read-only chip.
     *
     * The chip is wrapped in a hydration container so the list-table-scores
     * JS entry can batch un-scored rows into a single REST call against
     * `/statute-seo/v1/checks/page`. Posts with a cached score render
     * immediately (no flash); posts without one start as the neutral "No data"
     * chip and update asynchronously.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return void
     */
    private function render_score( int $post_id ): void {
        $can_edit      = DrawerAccess::can_open_post( $post_id );
        $renderer      = new ScoreChipRenderer();
        $needs_hydrate = null === $renderer->resolve_score( $post_id, 'post' ) ? '1' : '0';
        $renderer_html = $renderer->render( $post_id, 'post', $can_edit );

        printf(
            '<span class="statute-seo-page-score" data-id="%1$d" data-type="post" data-needs-hydration="%2$s">%3$s</span>',
            (int) $post_id,
            esc_attr( $needs_hydrate ),
            $renderer_html // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer returns pre-escaped HTML.
        );
    }
}
