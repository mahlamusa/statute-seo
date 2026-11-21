<?php
namespace StatuteSeo\Admin;

use StatuteSeo\Services\DrawerAccess;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Renders an "Edit SEO" trigger button on the classic post edit screen.
 *
 * The drawer Vue app (loaded site-wide on relevant screens via {@see \StatuteSeo\Admin})
 * listens for clicks on any element with `.statute-seo-trigger` + `data-id`/`data-type`
 * and opens for that object.
 *
 * @since 1.0.0
 */
class ClassicEditorTrigger {

    /**
     * Register hooks for the classic editor screen.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'edit_form_after_title', array( $this, 'render' ) );
    }

    /**
     * Render the trigger button under the post title field.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post being edited.
     *
     * @return void
     */
    public function render( WP_Post $post ): void {
        if ( ! DrawerAccess::can_open_post( (int) $post->ID ) ) {
            return;
        }

        printf(
            '<p class="statute-seo-classic-trigger-wrap"><button type="button" class="statute-seo-trigger button" data-id="%d" data-type="post">%s</button></p>',
            (int) $post->ID,
            esc_html__( 'Edit SEO', 'statute-seo' )
        );
    }
}
