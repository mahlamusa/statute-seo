<?php
/**
 * Statute Cloud connect return URL validator.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether the screen a user connected from is safe to return to.
 *
 * The Connect dialog sends the URL of the current admin screen, such as the
 * post editor or the Media Library, so the OAuth callback can bring the user
 * back there. The URL comes from the browser, so it is accepted only when it
 * is an admin screen on this site, and a post edit screen only when the
 * current user can edit that post.
 *
 * @since 1.0.0
 */
final class ConnectReturnUrl {

    /**
     * Query arguments of an earlier connect attempt, dropped from the URL.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const STALE_ARGS = array( 'cloud_connected', 'cloud_error' );

    /**
     * Return the URL when it is safe to send the user back to, else an empty string.
     *
     * @since 1.0.0
     *
     * @param string $url URL of the admin screen the user connected from.
     *
     * @return string The validated URL without stale connect arguments, or an empty string.
     */
    public function validate( string $url ): string {
        $url = wp_validate_redirect( esc_url_raw( $url ), '' );

        if ( '' === $url || 0 !== strpos( $url, admin_url() ) || false !== strpos( $url, '..' ) ) {
            return '';
        }

        if ( ! $this->can_edit_target_post( $url ) ) {
            return '';
        }

        return remove_query_arg( self::STALE_ARGS, $url );
    }

    /**
     * Check the edit_post capability when the URL is a post edit screen.
     *
     * @since 1.0.0
     *
     * @param string $url An admin URL on this site.
     *
     * @return bool False for a post edit screen the current user cannot edit, true otherwise.
     */
    private function can_edit_target_post( string $url ): bool {
        $path = (string) wp_parse_url( $url, PHP_URL_PATH );
        if ( 'post.php' !== basename( $path ) ) {
            return true;
        }

        $args = array();
        parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
        $post_id = isset( $args['post'] ) ? absint( $args['post'] ) : 0;

        return $post_id > 0 && current_user_can( 'edit_post', $post_id );
    }
}
