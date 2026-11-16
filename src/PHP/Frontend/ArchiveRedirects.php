<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Redirect disabled author and date archives to the homepage.
 *
 * @since 1.0.0
 */
class ArchiveRedirects {

    /**
     * Register WordPress hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks() {
        add_action( 'template_redirect', array( $this, 'maybe_redirect' ) );
    }

    /**
     * Redirect the request when it is a disabled archive.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function maybe_redirect() {
        $target = $this->get_redirect_target();

        if ( '' !== $target ) {
            wp_safe_redirect( $target, 301 );
            exit;
        }
    }

    /**
     * Get the URL a disabled archive redirects to.
     *
     * @since 1.0.0
     *
     * @return string Homepage URL for a disabled author or date archive, empty otherwise.
     */
    public function get_redirect_target() {
        if ( is_author() && Settings::get( 'titles', 'disable_author_archives', false ) ) {
            return home_url( '/' );
        }

        if ( is_date() && Settings::get( 'titles', 'disable_date_archives', false ) ) {
            return home_url( '/' );
        }

        return '';
    }
}
