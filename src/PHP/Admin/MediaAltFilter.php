<?php
/**
 * Media Library filter for images without alt text.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use StatuteSeo\ImageAlt\ImageAltService;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Adds an "Alt text" filter to the Media Library list view.
 *
 * "Missing alt text" lists the images without alt text, so they can be
 * selected for the AI alt text bulk action; the AI page links here.
 *
 * @since 1.0.0
 */
class MediaAltFilter {

    /**
     * Query argument of the filter.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const QUERY_ARG = 'statute_seo_alt';

    /**
     * Filter value for images without alt text.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const MISSING = 'missing';

    /**
     * Register the dropdown and the query change.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'restrict_manage_posts', array( $this, 'render_dropdown' ), 10, 2 );
        add_action( 'pre_get_posts', array( $this, 'filter_query' ) );
    }

    /**
     * Media Library list URL showing the images without alt text.
     *
     * @since 1.0.0
     *
     * @return string Admin URL.
     */
    public static function missing_url(): string {
        return add_query_arg(
            array(
                'mode'           => 'list',
                'post_mime_type' => 'image',
                self::QUERY_ARG  => self::MISSING,
            ),
            admin_url( 'upload.php' )
        );
    }

    /**
     * Render the dropdown above the Media Library list.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type of the list.
     * @param string $which     Table navigation position, top or bottom.
     *
     * @return void
     */
    public function render_dropdown( string $post_type, string $which = 'top' ): void {
        if ( 'attachment' !== $post_type || 'top' !== $which ) {
            return;
        }

        $selected = $this->requested() ? self::MISSING : '';
        printf(
            '<label for="%1$s" class="screen-reader-text">%2$s</label><select name="%1$s" id="%1$s"><option value="">%3$s</option><option value="%4$s"%5$s>%6$s</option></select>',
            esc_attr( self::QUERY_ARG ),
            esc_html__( 'Filter by alt text', 'statute-seo' ),
            esc_html__( 'All alt text', 'statute-seo' ),
            esc_attr( self::MISSING ),
            selected( $selected, self::MISSING, false ),
            esc_html__( 'Missing alt text', 'statute-seo' )
        );
    }

    /**
     * Limit the Media Library list to images without alt text when the filter is set.
     *
     * @since 1.0.0
     *
     * @param WP_Query $query Query being prepared.
     *
     * @return void
     */
    public function filter_query( WP_Query $query ): void {
        global $pagenow;

        if ( ! is_admin() || ! $query->is_main_query() || 'upload.php' !== $pagenow || ! $this->requested() ) {
            return;
        }

        $meta_query   = (array) $query->get( 'meta_query' );
        $meta_query[] = array(
            'relation' => 'OR',
            array(
                'key'     => ImageAltService::ALT_META_KEY,
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key'   => ImageAltService::ALT_META_KEY,
                'value' => '',
            ),
        );
        $query->set( 'meta_query', $meta_query );
        $query->set( 'post_mime_type', 'image' );
    }

    /**
     * Whether the request asks for images without alt text.
     *
     * @since 1.0.0
     *
     * @return bool True when the filter is set to missing.
     */
    private function requested(): bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
        return isset( $_GET[ self::QUERY_ARG ] ) && self::MISSING === sanitize_key( wp_unslash( $_GET[ self::QUERY_ARG ] ) );
    }
}
