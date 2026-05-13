<?php
namespace StatuteSeo\Admin;

use WP_User;

/**
 * Adds an "SEO" column with an "Edit SEO" trigger button to the user list table
 * and an inline trigger on the user profile screen.
 *
 * @since 1.0.0
 */
class UserListTableColumns {

    const COLUMN = 'statute_seo';

    /**
     * Register user list and profile hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'manage_users_columns', array( $this, 'add_column' ) );
        add_filter( 'manage_users_custom_column', array( $this, 'render_column' ), 10, 3 );
        add_action( 'edit_user_profile', array( $this, 'render_profile_trigger' ) );
        add_action( 'show_user_profile', array( $this, 'render_profile_trigger' ) );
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
     * Render the trigger button in the SEO column cell.
     *
     * @since 1.0.0
     *
     * @param string $content     Existing content (ignored).
     * @param string $column_name Column slug.
     * @param int    $user_id     User ID.
     *
     * @return string
     */
    public function render_column( $content, $column_name, $user_id ): string {
        if ( self::COLUMN !== $column_name ) {
            return (string) $content;
        }
        if ( ! current_user_can( 'edit_user', (int) $user_id ) ) {
            return '';
        }
        return sprintf(
            '<button type="button" class="statute-seo-trigger button-link" data-id="%d" data-type="user">%s</button>',
            (int) $user_id,
            esc_html__( 'Edit SEO', 'statute-seo' )
        );
    }

    /**
     * Render an "Edit SEO" trigger on the user profile screen.
     *
     * @since 1.0.0
     *
     * @param WP_User $user User being edited.
     *
     * @return void
     */
    public function render_profile_trigger( WP_User $user ): void {
        if ( ! current_user_can( 'edit_user', $user->ID ) ) {
            return;
        }
        printf(
            '<h2>%s</h2><p><button type="button" class="statute-seo-trigger button" data-id="%d" data-type="user">%s</button></p>',
            esc_html__( 'SEO', 'statute-seo' ),
            (int) $user->ID,
            esc_html__( 'Edit SEO', 'statute-seo' )
        );
    }
}
