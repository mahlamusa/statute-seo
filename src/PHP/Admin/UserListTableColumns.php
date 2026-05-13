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
        $can_edit = current_user_can( 'edit_user', (int) $user_id );
        if ( ! $can_edit ) {
            return '';
        }
        return ( new ScoreChipRenderer() )->render( (int) $user_id, 'user', true );
    }

    /**
     * Render an "Edit SEO" chip on the user profile screen.
     *
     * @since 1.0.0 Replaced the plain "Edit SEO" button with the unified
     *              score chip for visual consistency with post list rows.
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
            '<h2>%s</h2><p>%s</p>',
            esc_html__( 'SEO', 'statute-seo' ),
            ( new ScoreChipRenderer() )->render( (int) $user->ID, 'user', true ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer returns pre-escaped HTML.
        );
    }
}
