<?php
namespace StatuteSeo\Admin;

use StatuteSeo\Services\DrawerAccess;

defined( 'ABSPATH' ) || exit;

/**
 * Adds an "SEO" column with an "Edit SEO" trigger button to term list tables.
 *
 * Registered for every public taxonomy whose terms have SEO meta registered
 * (see MetaFields::register_term_meta()).
 *
 * @since 1.0.0
 */
class TermListTableColumns {

    const COLUMN = 'statute_seo';

    /**
     * Hook the column registration on `admin_init`.
     *
     * Plugins register their taxonomies on `init`, after this runs, so the
     * public taxonomies are read on `admin_init`.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'admin_init', array( $this, 'register_taxonomy_hooks' ) );
    }

    /**
     * Register column hooks for every public taxonomy.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_taxonomy_hooks(): void {
        $taxonomies = get_taxonomies( array( 'public' => true ), 'names' );
        foreach ( $taxonomies as $taxonomy ) {
            add_filter( "manage_edit-{$taxonomy}_columns", array( $this, 'add_column' ) );
            add_filter( "manage_{$taxonomy}_custom_column", array( $this, 'render_column' ), 10, 3 );
        }
    }

    /**
     * Add the SEO header column.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $columns Existing columns.
     *
     * @return array<string, string>
     */
    public function add_column( array $columns ): array {
        $columns[ self::COLUMN ] = __( 'SEO', 'statute-seo' );
        return $columns;
    }

    /**
     * Render the score chip in the SEO column cell.
     *
     * The chip opens the drawer when the user may open it for the term
     * ({@see DrawerAccess::can_open_term()}), and is read-only otherwise.
     * Users who may not edit the term get an empty cell.
     *
     * The filter signature passes the existing content as the first arg so the
     * caller can chain — we ignore it and emit the cell content.
     *
     * @since 1.0.0
     *
     * @param string $content     Existing content (ignored).
     * @param string $column_name Column slug.
     * @param int    $term_id     Term ID.
     *
     * @return string
     */
    public function render_column( $content, $column_name, $term_id ): string {
        if ( self::COLUMN !== $column_name ) {
            return (string) $content;
        }
        if ( ! current_user_can( 'edit_term', (int) $term_id ) ) {
            return '';
        }
        return ( new ScoreChipRenderer() )->render( (int) $term_id, 'term', DrawerAccess::can_open_term( (int) $term_id ) );
    }
}
